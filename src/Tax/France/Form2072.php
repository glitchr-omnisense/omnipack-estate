<?php

namespace Base\Estate\Tax\France;

/**
 * The French return 2072-S-SD of a property company not liable to corporate tax (SCI à l'IR), as pure data: the
 * lines of its cadre VII (one column per building, lines 1 to 23 with their formulas), the boxes R1-R5 of its first
 * page, the lines A-E of its cadre IX (each associate's share) with where the associate carries them (2044 lines
 * 111 to 114, then the 2042 boxes 4BA-4BD), the codes of its cadre IV - and which accounts of the books feed each
 * line: the longest prefix of an account that the mapping knows decides (6152 is under 615, 7083 is not under 708).
 *
 * A millésime is the form published in the spring of year N+1 for the income of year N: the 2026 one is for 2025.
 * The latest one known stands for a year whose own is not published yet (isExact() false: the worksheet says so).
 * The labels are translation keys of the `estate` domain (tax.fr.line.<n>, tax.fr.box.<R>, tax.fr.associate.<A>...).
 */
final class Form2072
{
    /** The form's code. */
    public const FORM = '2072-S-SD';

    /** Line 7: the flat amount of the management costs not deducted for their real amount, per premises (cents). */
    public const FLAT_PER_PREMISES = 2000;

    /** What an account not carried onto a line is (the "not carried" list's reasons, tax.fr.reason.<key>). */
    public const RENTS = 'rents';
    public const RECOVERED_CHARGES = 'recovered_charges';
    public const RECOVERABLE = 'recoverable';
    public const FLAT = 'flat';
    public const FINANCIAL = 'financial';
    public const EXCEPTIONAL = 'exceptional';
    public const CAPITAL = 'capital';
    public const DEPRECIATION = 'depreciation';
    public const ASSOCIATES_INTEREST = 'associates_interest';
    public const NOT_DEDUCTIBLE = 'not_deductible';
    public const UNMAPPED = 'unmapped';

    /**
     * Per millésime: the lines of cadre VII in their order - number => [kind, formula] (kind input: an amount of the
     * books or typed; flat: line 7, 20 € per premises; formula: line => sign; detail: a "dont" line, part of another,
     * never added) - and the accounts: prefix => line number, or a reason it is not carried.
     */
    private const MILLESIMES = [
        2026 => [
            'lines' => [
                '1' => ['input'], '2' => ['input'], '3' => ['input'], '4' => ['input'],
                '5' => ['formula', ['1' => 1, '2' => 1, '3' => 1, '4' => 1]],
                '6' => ['input'], '7' => ['flat'], '8' => ['input'], '9' => ['input'], '9bis' => ['detail', '9'],
                '10' => ['input'], '11' => ['input'], '12' => ['input'], '13' => ['input'], '14' => ['input'], '15' => ['input'],
                '16' => ['formula', ['6' => 1, '7' => 1, '8' => 1, '9' => 1, '10' => 1, '11' => 1, '12' => 1, '13' => 1, '14' => -1, '15' => 1]],
                '17' => ['input'],
                '18' => ['formula', ['5' => 1, '16' => -1, '17' => -1]],
                '19' => ['input'], '20' => ['input'],
                '21' => ['formula', ['18' => 1, '19' => 1, '20' => -1]],
                '22' => ['input'],
                '23' => ['formula', ['21' => 1, '22' => 1]],
            ],
            'accounts' => [
                // Receipts: the rents received come from the payments (cash basis), the books' 706/7083 being called rents.
                '706' => '1', '7083' => '1',
                '708' => self::RECOVERED_CHARGES,
                '7088' => '3', '758' => '3', '791' => '3',
                '76' => self::FINANCIAL, '77' => self::EXCEPTIONAL, '78' => self::DEPRECIATION,
                // Deductions.
                '611' => '6', '6226' => '6', '6227' => '6', '641' => '6', '645' => '6',
                '6064' => self::FLAT, '6231' => self::FLAT, '625' => self::FLAT, '626' => self::FLAT, '627' => self::FLAT, '6354' => self::FLAT,
                '616' => '8',
                '615' => '9', '6063' => '9',
                '6061' => self::RECOVERABLE,
                '635' => '12', '63512' => '12',
                '614' => '13',
                '6611' => '17',
                '6615' => self::ASSOCIATES_INTEREST,
                '654' => self::NOT_DEDUCTIBLE, '658' => self::NOT_DEDUCTIBLE, '695' => self::NOT_DEDUCTIBLE,
                '67' => self::EXCEPTIONAL, '68' => self::DEPRECIATION,
                // Fixed assets: works capitalised, acquisitions - not deducted, enterable on line 9 by hand.
                '21' => self::CAPITAL, '23' => self::CAPITAL,
            ],
        ],
    ];

    /** Page 1, cadre I: box => lines of cadre VII (all buildings) and their signs. */
    private const BOXES = [
        'R1' => ['5' => 1, '19' => 1, '20' => -1, '22' => 1],
        'R2' => ['9' => 1],
        'R3' => ['16' => 1],
        'R4' => ['17' => 1],
        'R5' => ['23' => 1],
    ];

    /**
     * Cadre IX, the associate's share: line => [lines of cadre VII or other lines of IX and their signs, the 2044's
     * line it is carried to, the 2044's case].
     */
    private const ASSOCIATE_LINES = [
        'A' => [['5' => 1, '19' => 1, '20' => -1, '22' => 1], '111', 'A'],
        'B' => [['16' => 1], '112', 'B'],
        'C' => [['9bis' => 1], '112 bis', 'J'],
        'D' => [['17' => 1], '113', 'C'],
        'E' => [['A' => 1, 'B' => -1, 'D' => -1], '114', 'D'],
    ];

    /** The 2042's boxes of real-regime property income (section 4), where the associate's 2044 ends. */
    public const BOXES_2042 = ['4BA', '4BB', '4BC', '4BD'];

    /** Cadre IV, nature of the building (column A). */
    public const NATURES = ['U', 'R', 'IR', 'AP', 'M', 'P', 'AU'];

    /** Cadre IV, specific deduction codes (there is no code 1). */
    public const DEDUCTION_CODES = ['2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13'];

    private function __construct(public readonly int $millesime, public readonly int $year)
    {
    }

    /** The form for the income of $year: its own millésime ($year + 1) when known, the latest known otherwise. */
    public static function forYear(int $year): self
    {
        $wanted = $year + 1;
        $known = array_keys(self::MILLESIMES);
        $millesime = \in_array($wanted, $known, true) ? $wanted : max(array_filter($known, static fn (int $m) => $m <= $wanted) ?: [min($known)]);

        return new self($millesime, $year);
    }

    /** @return list<int> the millésimes this class knows */
    public static function millesimes(): array
    {
        return array_keys(self::MILLESIMES);
    }

    /** Whether the year's own millésime is the one used (false: the latest known stands in for it). */
    public function isExact(): bool
    {
        return $this->millesime === $this->year + 1;
    }

    /** @return array<string, array{kind: string, formula: array<string, int>, of: ?string, key: string}> number => line, in the form's order */
    public function lines(): array
    {
        $lines = [];
        foreach (self::MILLESIMES[$this->millesime]['lines'] as $number => $line) {
            $number = (string) $number;
            $lines[$number] = [
                'kind' => $line[0],
                'formula' => 'formula' === $line[0] ? $line[1] : [],
                'of' => 'detail' === $line[0] ? $line[1] : null,
                'key' => 'tax.fr.line.'.$number,
            ];
        }

        return $lines;
    }

    /** Whether a line holds an amount of its own (from the books, the flat amount or typed), not a formula. */
    public function isInput(string $line): bool
    {
        $kind = $this->lines()[$line]['kind'] ?? null;

        return null !== $kind && 'formula' !== $kind;
    }

    /** @return array<string, string> prefix => line or reason, the millésime's mapping */
    public function accounts(): array
    {
        $accounts = [];
        foreach (self::MILLESIMES[$this->millesime]['accounts'] as $prefix => $target) {
            $accounts[(string) $prefix] = (string) $target;
        }

        return $accounts;
    }

    /** @return list<string> the account prefixes feeding $line */
    public function prefixesOf(string $line): array
    {
        return array_map('strval', array_keys(array_filter($this->accounts(), static fn (string $target) => $target === $line)));
    }

    /**
     * What an account is to the form: the line it feeds, or why it is not carried - the longest prefix the mapping
     * knows decides; an account of class 6 or 7 it does not know is UNMAPPED, any other null (a balance sheet account).
     *
     * @return array{line: ?string, reason: ?string, prefix: ?string}
     */
    public function treatmentOf(string $account): array
    {
        $account = preg_replace('/\D/', '', $account) ?? '';
        $best = null;
        foreach ($this->accounts() as $prefix => $target) {
            if (str_starts_with($account, $prefix) && (null === $best || \strlen($prefix) > \strlen($best))) {
                $best = $prefix;
            }
        }
        if (null === $best) {
            return ['line' => null, 'reason' => str_starts_with($account, '6') || str_starts_with($account, '7') ? self::UNMAPPED : null, 'prefix' => null];
        }
        $target = $this->accounts()[$best];

        return isset($this->lines()[$target]) ? ['line' => $target, 'reason' => null, 'prefix' => $best] : ['line' => null, 'reason' => $target, 'prefix' => $best];
    }

    /** The line an account feeds, null when it is not carried. */
    public function lineFor(string $account): ?string
    {
        return $this->treatmentOf($account)['line'];
    }

    /**
     * One building's column completed: its input lines as given (0 when absent), each formula line computed, in the
     * form's order.
     *
     * @param array<string, int> $inputs line => amount
     *
     * @return array<string, int> line => amount
     */
    public function evaluate(array $inputs): array
    {
        $column = [];
        foreach ($this->lines() as $number => $line) {
            $column[$number] = 'formula' === $line['kind']
                ? self::apply($line['formula'], $column)
                : (int) ($inputs[$number] ?? 0);
        }

        return $column;
    }

    /**
     * Page 1's boxes from the total column.
     *
     * @param array<string, int> $total line => amount, every building
     *
     * @return array<string, int> R1..R5
     */
    public function boxes(array $total): array
    {
        return array_map(static fn (array $formula) => self::apply($formula, $total), self::BOXES);
    }

    /** @return array<string, string> box => the translation key of its label */
    public function boxKeys(): array
    {
        return array_combine(array_keys(self::BOXES), array_map(static fn (string $box) => 'tax.fr.box.'.$box, array_keys(self::BOXES)));
    }

    /**
     * Cadre IX's lines A-E: the company's amounts each associate's share is taken of (A-D from the total column), E
     * then A - B - D.
     *
     * @param array<string, int> $total line => amount, every building
     *
     * @return array<string, int> A..E
     */
    public function associateTotals(array $total): array
    {
        $values = [];
        foreach (self::ASSOCIATE_LINES as $line => [$formula]) {
            $values[$line] = self::apply($formula, $total + $values);
        }

        return $values;
    }

    /**
     * Where an associate carries each line: the 2044's line and case.
     *
     * @return array<string, array{key: string, line2044: string, case2044: string}> A..E
     */
    public function associateLines(): array
    {
        $lines = [];
        foreach (self::ASSOCIATE_LINES as $line => [, $line2044, $case]) {
            $lines[$line] = ['key' => 'tax.fr.associate.'.$line, 'line2044' => $line2044, 'case2044' => $case];
        }

        return $lines;
    }

    /** @param array<string, int> $formula line => sign */
    private static function apply(array $formula, array $values): int
    {
        $sum = 0;
        foreach ($formula as $line => $sign) {
            $sum += $sign * (int) ($values[(string) $line] ?? 0);
        }

        return $sum;
    }
}
