<?php

namespace Base\Estate\Tax\France;

use Base\Estate\Entity\Building;
use Base\Estate\Entity\Organisation;
use Base\Estate\Entity\TaxReturn;
use Base\Estate\Entity\Unit;

/**
 * A year's 2072 as RentalIncomeReturn::compute() works it out, every amount in cents:
 *
 * - $columns: the buildings ("b<id>", a unit outside any building being its own: "u<id>") with their label,
 *   address, premises and the rents they received;
 * - $computed: line => column => cents, the input lines as the books, the payments and the loans give them (the
 *   amounts that named no building already shared out: $allocations), $overrides the amounts typed over them - both
 *   kept, amount() giving the one that stands and the formula lines worked out from it;
 * - $details: where each computed amount comes from (an account and the dimension it was read on - a link to the
 *   general ledger -, or the payments);
 * - $notCarried: what the books hold that the return does not carry, and $additions what it carries that the books do
 *   not hold (the rents received rather than called, line 7's flat amount, the loans' interest), each with its
 *   effect on the result: the accounting result plus every effect is the computed line 23;
 * - $capitalised: the fixed assets' movements of the year (works capitalised), never deducted by themselves;
 * - $associates: each associate's lines A-E.
 *
 * In euros only when presented (euros()): each input cell rounded as the form takes it, the formulas and the total
 * worked out from the rounded cells, as the online form does.
 */
final class RentalIncomeFigures
{
    /**
     * @param array<string, array{label: string, building: ?Building, unit: ?Unit, premises: int, address: string, rents: int}> $columns
     * @param array<string, array<string, int>>                                                                               $computed
     * @param array<string, array<string, int>>                                                                               $overrides
     * @param list<array{line: string, column: string, account: ?string, label: string, axis: ?string, value: ?string, amount: int}> $details
     * @param list<ChargeAllocation>                                                                                          $allocations
     * @param list<array{account: string, label: string, reason: string, amount: int, effect: int}>                         $notCarried
     * @param list<array{key: string, amount: int, effect: int}>                                                             $additions
     * @param list<array{account: string, label: string, amount: int}>                                                       $capitalised
     * @param list<AssociateShare>                                                                                            $associates
     * @param list<string>                                                                                                    $warnings   translation keys (tax.fr.warning.<key>)
     */
    public function __construct(
        public readonly Organisation $organisation,
        public readonly int $year,
        public readonly Form2072 $form,
        public readonly array $columns,
        public readonly array $computed,
        public readonly array $overrides = [],
        public readonly array $details = [],
        public readonly array $allocations = [],
        public readonly array $notCarried = [],
        public readonly array $additions = [],
        public readonly array $capitalised = [],
        public readonly ?int $accountingResult = null,
        public readonly array $associates = [],
        public readonly ?string $interestSource = null,
        public readonly ?TaxReturn $return = null,
        public readonly int $chargesReceived = 0,
        public readonly array $warnings = [],
    ) {
    }

    /** The same figures with each associate's share. */
    public function withAssociates(array $associates): self
    {
        $values = get_object_vars($this);
        $values['associates'] = $associates;

        return new self(...$values);
    }

    /** The amount the books, payments and loans give a cell (0 for a formula line: see amount()). */
    public function computedAmount(string $line, string $column): int
    {
        return $this->computed[$line][$column] ?? 0;
    }

    public function isOverridden(string $line, string $column): bool
    {
        return isset($this->overrides[$line][$column]) && $this->form->isInput($line);
    }

    /** The amount that stands in a cell: the one typed over it if any, the computed one otherwise; formulas worked out. */
    public function amount(string $line, string $column): int
    {
        return $this->column($column)[$line] ?? 0;
    }

    /** @return array<string, int> line => cents, one column complete */
    public function column(string $column, bool $withOverrides = true): array
    {
        $inputs = [];
        foreach ($this->form->lines() as $line => $definition) {
            if ('formula' !== $definition['kind']) {
                $inputs[$line] = $withOverrides && $this->isOverridden($line, $column) ? $this->overrides[$line][$column] : $this->computedAmount($line, $column);
            }
        }

        return $this->form->evaluate($inputs);
    }

    /** @return array<string, int> line => cents, every building */
    public function total(bool $withOverrides = true): array
    {
        $total = array_fill_keys(array_keys($this->form->lines()), 0);
        foreach (array_keys($this->columns) as $column) {
            foreach ($this->column($column, $withOverrides) as $line => $amount) {
                $total[$line] += $amount;
            }
        }

        return $total;
    }

    /** @return array<string, int> R1..R5, in cents */
    public function boxes(): array
    {
        return $this->form->boxes($this->total());
    }

    /**
     * The worksheet as the form takes it, in whole euros: each input cell rounded, the formulas and the total
     * column worked out from them, page 1's boxes and cadre IX's company lines from that total.
     *
     * @return array{columns: array<string, array<string, int>>, total: array<string, int>, boxes: array<string, int>, associates: array<string, int>}
     */
    public function euros(): array
    {
        $columns = [];
        $total = array_fill_keys(array_keys($this->form->lines()), 0);
        foreach (array_keys($this->columns) as $column) {
            $cents = $this->column($column);
            $inputs = [];
            foreach ($this->form->lines() as $line => $definition) {
                if ('formula' !== $definition['kind']) {
                    $inputs[$line] = self::toEuros($cents[$line]);
                }
            }
            $columns[$column] = $this->form->evaluate($inputs);
            foreach ($columns[$column] as $line => $euros) {
                $total[$line] += $euros;
            }
        }

        return ['columns' => $columns, 'total' => $total, 'boxes' => $this->form->boxes($total), 'associates' => $this->form->associateTotals($total)];
    }

    /** Line 23 of every building as computed, before any amount typed: the accounting result plus every effect. */
    public function computedResult(): int
    {
        return $this->total(false)['23'];
    }

    /**
     * Where each amount comes from, per line and column: an account and the dimension it was read on (the general
     * ledger filtered on them), the payments, a loan - their amounts added up.
     *
     * @return array<string, array<string, list<array{label: string, account: ?string, axis: ?string, value: ?string, amount: int}>>>
     */
    public function sources(): array
    {
        $sources = [];
        foreach ($this->details as $detail) {
            $key = ($detail['account'] ?? $detail['label']).'|'.$detail['axis'].'|'.$detail['value'];
            $sources[$detail['line']][$detail['column']][$key] ??= ['label' => $detail['account'] ?? $detail['label'], 'account' => $detail['account'], 'axis' => $detail['axis'], 'value' => $detail['value'], 'amount' => 0];
            $sources[$detail['line']][$detail['column']][$key]['amount'] += $detail['amount'];
        }

        return array_map(static fn (array $columns) => array_map('array_values', $columns), $sources);
    }

    /** The column a building or a unit outside any building is, null when it is none of the return's. */
    public function columnOf(Building|Unit $place): ?string
    {
        $key = ($place instanceof Building ? 'b' : 'u').$place->getId();

        return isset($this->columns[$key]) ? $key : null;
    }

    /** Whether the form used is the year's own (false: the latest published one stands in for it). */
    public function isFormExact(): bool
    {
        return $this->form->isExact();
    }

    public function isClosed(): bool
    {
        return (bool) $this->return?->isClosed();
    }

    /** Cents to whole euros, half away from zero, as the forms take them. */
    public static function toEuros(int $cents): int
    {
        return (int) round($cents / 100, 0, \PHP_ROUND_HALF_UP);
    }
}
