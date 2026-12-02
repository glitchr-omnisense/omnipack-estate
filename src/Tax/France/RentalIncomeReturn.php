<?php

namespace Base\Estate\Tax\France;

use Base\Database\Repository\Repositories;
use Base\Estate\Entity\Associate;
use Base\Estate\Entity\Building;
use Base\Estate\Entity\Loan;
use Base\Estate\Entity\Mandate;
use Base\Estate\Entity\Organisation;
use Base\Estate\Entity\Ownership;
use Base\Estate\Entity\Payment;
use Base\Estate\Entity\Unit;
use Base\Estate\Model\Shares;
use Base\Estate\Repository\PaymentRepository;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\EntryLine;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Repository\EntryLineRepository;
use Base\Ledger\Tax\TaxFormInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A year's 2072-S of an organisation (an SCI at income tax), worked out from what estate and the books know, on the
 * cash basis the form asks for:
 *
 * - line 1, the rents received: the payments of its homes' rent calls paid in the year, their rent part (each
 *   payment is the call's rent, charges and VAT in the call's proportions, the parts of a call's payments adding up
 *   exactly); the charges received are the tenants' recoverable charges - neither a receipt nor a deduction - and
 *   rents posted in the books straight against the bank (not through a rent call) are received too;
 * - the deductions: the lines of the books (omnipack/ledger, the organisation's book) of the year on the accounts
 *   Form2072 maps, by their `building` dimension - a `unit` dimension gives its unit's building, a unit outside any
 *   building being its own building -; a line naming no building is shared out pro rata of the rents received
 *   (ChargeAllocation) and listed, to be fixed in the books;
 * - line 7: 20 EUR per premises (the building's own count, or its units);
 * - line 17: the interest of the year the organisation's loans give (Loan), the books' 6611 when none gives any;
 * - the amounts typed over a box (TaxReturn::$overrides) stand in place of the computed ones, both kept;
 * - what the books hold that is not carried (accounts and amounts, with the reason), so the gap to the accounting
 *   result is explained; the fixed assets of the year (works capitalised: 2135, 231) are listed, never deducted;
 * - the homes that are not the organisation's - in a shared ownership (indivision) or managed for their owner - stay
 *   out, and so do the books' lines carrying their `ownership` or `owner` dimension;
 * - each associate's share of lines A-E, by the shares held on 31 December (frozen with the return once closed:
 *   TaxReturn::$snapshot's `holdings`).
 *
 * Without a book, the receipts, line 7, the loans and the typed amounts alone.
 *
 * A form of omnipack/ledger's tax returns (Base\Ledger\Tax\TaxFormInterface, key "fr.2072", obligation fr.2072):
 * the book of an organisation in France files it, on the ledger's pages of the book; its document is called
 * « CERFA 2072 », and the associates' section is linked on its own from the deadline (« Relevés des associés »).
 */
class RentalIncomeReturn implements TaxFormInterface
{
    public const KEY = 'fr.2072';

    /** Account classes of cash: a rent posted against them was received. */
    private const CASH = ['51', '53'];

    /** Axes of the books' lines that belong to someone else than the organisation. */
    private const NOT_OWNED_AXES = ['ownership', 'owner'];

    public function __construct(
        private readonly Repositories $repositories,
        private readonly PaymentRepository $payments,
        private readonly ?EntryLineRepository $entryLines = null,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return [self::KEY];
    }

    /** The book of an organisation in France (an SCI at income tax files it; the others are not told apart here). */
    public function appliesTo(Book $book): bool
    {
        return 'FR' === $this->organisationOf($book)?->getCountry();
    }

    /** The SIREN of the organisation whose book it is. */
    public function sirenOf(Book $book): ?string
    {
        return $this->organisationOf($book)?->getSiren();
    }

    /** The organisation whose book it is (Organisation::$bookId), null for a book of no organisation. */
    public function organisationOf(Book $book): ?Organisation
    {
        if (null === $book->getId()) {
            return null;
        }
        $organisation = $this->repositories->of(Organisation::class)->findOneBy(['bookId' => $book->getId()]);

        return $organisation instanceof Organisation ? $organisation : null;
    }

    public function documentName(): TranslatableInterface
    {
        return new TranslatableMessage('tax.fr.document', [], 'estate');
    }

    public function templates(): array
    {
        return ['worksheet' => '@Estate/tax/fr/worksheet.html.twig', 'pdf' => '@Estate/tax/fr/pdf.html.twig'];
    }

    public function sections(): array
    {
        return [['fragment' => 'associates', 'label' => new TranslatableMessage('tax.fr.document_statements', [], 'estate'), 'icon' => 'fa-solid fa-user-group']];
    }

    /** The associates' holdings on 31 December, frozen at the close and read back as long as it stays closed. */
    public function snapshot(TaxReturn $return): array
    {
        $organisation = $this->organisationOf($return->getBook()) ?? throw new \LogicException('The book is no organisation\'s.');

        return ['holdings' => $this->holdings($organisation, $return->getYear())];
    }

    public function associateShare(object $figures, int $associateId): ?AssociateShare
    {
        foreach ($figures instanceof RentalIncomeFigures ? $figures->associates : [] as $share) {
            if ($share->associateId === $associateId) {
                return $share;
            }
        }

        return null;
    }

    /**
     * The amounts typed, in cents: the form's input lines only, a column's key as the worksheet gives it ("b12",
     * "u7"), « 1 234,56 », « -50 » or « 1234.5 » read as euros; an empty cell left out.
     */
    public function overrides(TaxReturn $return, array $posted): array
    {
        $form = Form2072::forYear($return->getYear());
        $overrides = [];
        foreach ($posted as $line => $columns) {
            if (!\is_array($columns) || !$form->isInput((string) $line)) {
                continue;
            }
            foreach ($columns as $column => $value) {
                $cents = self::cents($value);
                if (null !== $cents && preg_match('/^[bu]\d+$/', (string) $column)) {
                    $overrides[(string) $line][(string) $column] = $cents;
                }
            }
        }

        return $overrides;
    }

    /** The organisation's 2072 of $year saved in its book (TaxReturn), null when nothing was typed nor closed yet. */
    public function returnOf(Organisation $organisation, int $year): ?TaxReturn
    {
        $book = null === $organisation->getBookId() ? null : $this->repositories->of(Book::class)->find($organisation->getBookId());
        if (!$book instanceof Book) {
            return null;
        }
        foreach ($this->repositories->of(TaxReturn::class)->findBy(['book' => $book, 'form' => self::KEY]) as $return) {
            if ($return instanceof TaxReturn && null === $return->getPart() && $return->isCalendarYear() && $return->getYear() === $year) {
                return $return;
            }
        }

        return null;
    }

    /**
     * The 2072 of a return of the ledger (its book's organisation, the year it closes in, its amounts typed and what
     * its close froze) - or of an organisation and a year, with the return saved for them if any.
     */
    public function compute(TaxReturn|Organisation $return, ?int $year = null): RentalIncomeFigures
    {
        if ($return instanceof TaxReturn) {
            $organisation = $this->organisationOf($return->getBook()) ?? throw new \LogicException('The book is no organisation\'s.');
            $year = $return->getYear();
        } else {
            $organisation = $return;
            $year ??= throw new \InvalidArgumentException('The year of the income is needed.');
            $return = $this->returnOf($organisation, $year);
        }
        $form = Form2072::forYear($year);
        $from = new \DateTimeImmutable(sprintf('%04d-01-01', $year));
        $to = new \DateTimeImmutable(sprintf('%04d-12-31', $year));
        $warnings = $form->isExact() ? [] : ['millesime'];

        // The buildings and the homes outside any building that are the organisation's, in the order entered: the form's columns.
        $excluded = $this->notOwned($organisation, $from, $to);
        $columns = [];
        $unitColumns = [];
        $units = $this->repositories->of(Unit::class)->findBy(['organisation' => $organisation]);
        $buildings = $this->repositories->of(Building::class)->findBy(['organisation' => $organisation]);
        usort($buildings, static fn (Building $a, Building $b) => [$a->getId(), $a->getName()] <=> [$b->getId(), $b->getName()]);
        foreach ($buildings as $building) {
            $all = array_values(array_filter($units, static fn (Unit $unit) => $unit->getBuilding() === $building || (null !== $building->getId() && $unit->getBuilding()?->getId() === $building->getId())));
            $owned = array_values(array_filter($all, static fn (Unit $unit) => !isset($excluded[spl_object_id($unit)])));
            if ([] !== $all && [] === $owned) {
                continue;
            }
            $key = 'b'.$building->getId();
            $columns[$key] = ['label' => $building->getName(), 'building' => $building, 'unit' => null, 'premises' => $building->getPremises() ?? \count($owned), 'address' => $building->getFullAddress(), 'rents' => 0];
            foreach ($owned as $unit) {
                $unitColumns[spl_object_id($unit)] = $key;
            }
        }
        foreach ($units as $unit) {
            if (null === $unit->getBuilding() && !isset($excluded[spl_object_id($unit)])) {
                $key = 'u'.$unit->getId();
                $columns[$key] = ['label' => $unit->getName(), 'building' => null, 'unit' => $unit, 'premises' => 1, 'address' => trim(implode(', ', array_filter([$unit->getAddress(), trim($unit->getPostcode().' '.$unit->getCity())]))), 'rents' => 0];
                $unitColumns[spl_object_id($unit)] = $key;
            }
        }
        $buildingIds = array_map(static fn (Building $building) => (string) $building->getId(), $buildings);
        $unitsById = [];
        foreach ($units as $unit) {
            $unitsById[(string) $unit->getId()] = $unit;
        }

        $computed = [];
        $details = [];
        $unallocated = [];
        $notCarried = [];
        $additions = [];
        $capitalised = [];
        $add = static function (string $line, string $column, int $amount) use (&$computed): void {
            $computed[$line][$column] = ($computed[$line][$column] ?? 0) + $amount;
        };

        // Line 1: the rents received, the rent part of each payment.
        $received = 0;
        $chargesReceived = 0;
        foreach ($this->payments->receivedBetween($organisation, $from, $to) as $payment) {
            $unit = $payment->getRentCall()->getLease()->getUnit();
            $column = $unitColumns[spl_object_id($unit)] ?? null;
            if (null === $column) {
                continue;
            }
            [$rent, $charges] = self::parts($payment);
            $add('1', $column, $rent);
            $columns[$column]['rents'] += $rent;
            $received += $rent;
            $chargesReceived += $charges;
            $details[] = ['line' => '1', 'column' => $column, 'account' => null, 'label' => 'payments', 'axis' => null, 'value' => null, 'amount' => $rent];
        }
        if (0 !== $received) {
            $additions[] = ['key' => 'rents_received', 'amount' => $received, 'effect' => $received];
        }

        // Line 17: the loans' interest of the year, when one gives it.
        $loans = array_values(array_filter($this->repositories->of(Loan::class)->findBy(['organisation' => $organisation]), static fn (Loan $loan) => null !== $loan->getInterest($year)));
        $interestSource = [] !== $loans ? 'loans' : null;
        $interest = 0;
        foreach ($loans as $loan) {
            $amount = (int) $loan->getInterest($year);
            $interest += $amount;
            $column = null !== $loan->getBuilding() && isset($columns['b'.$loan->getBuilding()->getId()]) ? 'b'.$loan->getBuilding()->getId() : null;
            if (null === $column) {
                $unallocated[] = ['line' => '17', 'amount' => $amount, 'label' => $loan->getLender(), 'account' => null, 'date' => null, 'lineId' => null, 'entryId' => null];
                continue;
            }
            $add('17', $column, $amount);
            $details[] = ['line' => '17', 'column' => $column, 'account' => null, 'label' => $loan->getLender(), 'axis' => null, 'value' => null, 'amount' => $amount];
        }
        if (0 !== $interest) {
            $additions[] = ['key' => 'loans_interest', 'amount' => $interest, 'effect' => -$interest];
        }

        // The books: each line of the year on an account of class 6 or 7 (the result), or 2 (fixed assets).
        $accountingResult = null;
        $book = null === $this->entryLines ? null : ($return?->getBook() ?? (null !== $organisation->getBookId() ? $this->repositories->of(Book::class)->find($organisation->getBookId()) : null));
        if ($book instanceof Book) {
            $accountingResult = 0;
            $notCarriedRows = [];
            $capitalRows = [];
            // A line left out: its amount (a receipt or a charge, as its class says) and its effect on the result
            // (taking it out changes the result by the opposite of what it did to it).
            $skip = static function (EntryLine $line, string $reason, int $amount, bool $income) use (&$notCarriedRows): void {
                $number = $line->getAccount()->getNumber();
                $notCarriedRows[$number."\0".$reason] ??= ['account' => $number, 'label' => $line->getAccount()->getLabel(), 'reason' => $reason, 'amount' => 0, 'effect' => 0];
                $notCarriedRows[$number."\0".$reason]['amount'] += $amount;
                $notCarriedRows[$number."\0".$reason]['effect'] += $income ? -$amount : $amount;
            };
            foreach (['6', '7', '2'] as $class) {
                foreach ($this->entryLines->forLedger($book, $from, $to, $class, [], true) as $line) {
                    $number = $line->getAccount()->getNumber();
                    $income = '7' === $class;
                    $amount = $income ? $line->getCredit() - $line->getDebit() : $line->getDebit() - $line->getCredit();
                    $treatment = $form->treatmentOf($number);
                    if ('2' === $class) {
                        if (Form2072::CAPITAL === $treatment['reason'] && 0 !== $amount) {
                            $capitalRows[$number] ??= ['account' => $number, 'label' => $line->getAccount()->getLabel(), 'amount' => 0];
                            $capitalRows[$number]['amount'] += $amount;
                        }
                        continue;
                    }
                    $accountingResult += $income ? $amount : -$amount;

                    $dimensions = $line->getDimensions();
                    if ([] !== array_intersect(self::NOT_OWNED_AXES, array_keys($dimensions))) {
                        $skip($line, 'not_owned', $amount, $income);
                        continue;
                    }
                    $place = $this->place($dimensions, $columns, $unitColumns, $unitsById, $buildingIds);
                    if ('not_owned' === $place) {
                        $skip($line, 'not_owned', $amount, $income);
                        continue;
                    }
                    $target = $treatment['line'];
                    if (null === $target) {
                        $skip($line, $treatment['reason'] ?? Form2072::UNMAPPED, $amount, $income);
                        continue;
                    }
                    // Rents: received ones only - those of the rent calls come from the payments.
                    if ('1' === $target && (str_starts_with($line->getEntry()->getSource(), 'estate:') || !self::touchesCash($line))) {
                        $skip($line, Form2072::RENTS, $amount, $income);
                        continue;
                    }
                    if ('17' === $target && 'loans' === $interestSource) {
                        $skip($line, 'loans', $amount, $income);
                        continue;
                    }
                    if ('17' === $target) {
                        $interestSource = 'ledger';
                    }
                    if (null === $place) {
                        $unallocated[] = ['line' => $target, 'amount' => $amount, 'label' => $line->getLabel() ?: $line->getEntry()->getLabel(), 'account' => $number, 'date' => $line->getEntry()->getDate(), 'lineId' => $line->getId(), 'entryId' => $line->getEntry()->getId()];
                        continue;
                    }
                    [$column, $axis, $value] = $place;
                    $add($target, $column, $amount);
                    if ('1' === $target) {
                        $columns[$column]['rents'] += $amount;
                    }
                    $details[] = ['line' => $target, 'column' => $column, 'account' => $number, 'label' => $line->getAccount()->getLabel(), 'axis' => $axis, 'value' => $value, 'amount' => $amount];
                }
            }
            $notCarried = array_values(array_filter($notCarriedRows, static fn (array $row) => 0 !== $row['amount'] || 0 !== $row['effect']));
            usort($notCarried, static fn (array $a, array $b) => [$a['account'], $a['reason']] <=> [$b['account'], $b['reason']]);
            ksort($capitalRows, \SORT_STRING);
            $capitalised = array_values($capitalRows);
        } else {
            $warnings[] = 'no_books';
        }

        // Line 7: 20 EUR per premises.
        $flat = 0;
        foreach ($columns as $key => $column) {
            if ($column['premises'] > 0) {
                $add('7', $key, Form2072::FLAT_PER_PREMISES * $column['premises']);
                $flat += Form2072::FLAT_PER_PREMISES * $column['premises'];
            }
        }
        if (0 !== $flat) {
            $additions[] = ['key' => 'flat', 'amount' => $flat, 'effect' => -$flat];
        }

        // What named no building: shared out pro rata of the rents received (the premises, else equally).
        $allocations = [];
        $rents = array_map(static fn (array $column) => $column['rents'], $columns);
        $premises = array_map(static fn (array $column) => $column['premises'], $columns);
        foreach ($unallocated as $row) {
            if ([] === $columns) {
                $notCarried[] = ['account' => (string) $row['account'], 'label' => $row['label'], 'reason' => 'no_building', 'amount' => $row['amount'], 'effect' => '1' === $row['line'] || '3' === $row['line'] ? -$row['amount'] : $row['amount']];
                continue;
            }
            [$shares, $basis] = array_sum($rents) > 0
                ? ChargeAllocation::split($row['amount'], $rents, ChargeAllocation::BY_RENTS)
                : ChargeAllocation::split($row['amount'], $premises, ChargeAllocation::BY_PREMISES);
            foreach ($shares as $column => $share) {
                $add($row['line'], $column, $share);
            }
            $allocations[] = new ChargeAllocation($row['line'], $row['amount'], $shares, $basis, $row['label'], $row['account'], $row['date'], $row['lineId'], $row['entryId']);
        }

        if ([] === $columns) {
            $warnings[] = 'no_buildings';
        }

        $figures = new RentalIncomeFigures(
            $organisation, $year, $form, $columns, $computed, $return?->getOverrides() ?? [], $details, $allocations,
            $notCarried, $additions, $capitalised, $accountingResult, [], $interestSource, $return, $chargesReceived, $warnings,
        );

        $holdings = $return?->isClosed() ? ($return->getSnapshot()['holdings'] ?? []) : $this->holdings($organisation, $year);

        return $figures->withAssociates($this->shares($figures, $holdings));
    }

    /**
     * The associates of the year and the shares each holds on 31 December - those who left during it with none -,
     * as the close freezes them (snapshot()).
     *
     * @return list<array{associate: int, name: string, shares: int, enteredOn: ?string, leftOn: ?string, address: ?string}>
     */
    public function holdings(Organisation $organisation, int $year): array
    {
        $first = sprintf('%04d-01-01', $year);
        $last = sprintf('%04d-12-31', $year);
        $holdings = [];
        $associates = $this->repositories->of(Associate::class)->findBy(['organisation' => $organisation]);
        usort($associates, static fn (Associate $a, Associate $b) => [$a->getLastName(), $a->getFirstName(), $a->getId()] <=> [$b->getLastName(), $b->getFirstName(), $b->getId()]);
        foreach ($associates as $associate) {
            $since = $associate->getSince()?->format('Y-m-d');
            $left = $associate->getLeftOn()?->format('Y-m-d');
            if ((null !== $since && $since > $last) || (null !== $left && $left < $first)) {
                continue;
            }
            $holdings[] = [
                'associate' => (int) $associate->getId(),
                'name' => $associate->getName(),
                'shares' => null !== $left && $left <= $last ? 0 : $associate->getShares(),
                'enteredOn' => $since,
                'leftOn' => $left,
                'address' => $associate->getFullAddress() ?: null,
            ];
        }

        return $holdings;
    }

    /**
     * Each associate's lines A-E: the company's, by their shares out of all those held on 31 December - in cents
     * from the amounts, in euros from the form's rounded total, the parts adding up exactly either way.
     *
     * @param list<array<string, mixed>> $holdings
     *
     * @return list<AssociateShare>
     */
    private function shares(RentalIncomeFigures $figures, array $holdings): array
    {
        $total = array_sum(array_map(static fn (array $h) => (int) $h['shares'], $holdings));
        $cents = $figures->form->associateTotals($figures->total());
        $euros = $figures->euros()['associates'];
        $fractions = [];
        foreach ($holdings as $i => $holding) {
            $fractions[$i] = [(int) $holding['shares'], max(1, $total)];
        }
        $split = static function (array $amounts) use ($fractions, $total): array {
            $parts = [];
            foreach (['A', 'B', 'C', 'D'] as $line) {
                $parts[$line] = 0 === $total ? array_fill_keys(array_keys($fractions), 0) : Shares::allocate($amounts[$line], $fractions);
            }

            return $parts;
        };
        $centParts = $split($cents);
        $euroParts = $split($euros);

        $first = sprintf('%04d-01-01', $figures->year);
        $last = sprintf('%04d-12-31', $figures->year);
        $associates = [];
        foreach ($this->repositories->of(Associate::class)->findBy(['organisation' => $figures->organisation]) as $associate) {
            $associates[(int) $associate->getId()] = $associate;
        }
        $shares = [];
        foreach ($holdings as $i => $holding) {
            $a = [];
            $e = [];
            foreach (['A', 'B', 'C', 'D'] as $line) {
                $a[$line] = $centParts[$line][$i];
                $e[$line] = $euroParts[$line][$i];
            }
            $a['E'] = $a['A'] - $a['B'] - $a['D'];
            $e['E'] = $e['A'] - $e['B'] - $e['D'];
            $entered = $holding['enteredOn'] ?? null;
            $left = $holding['leftOn'] ?? null;
            $shares[] = new AssociateShare(
                $associates[(int) $holding['associate']] ?? null, (int) $holding['associate'], (string) $holding['name'],
                (int) $holding['shares'], $total, $a, $e,
                null === $entered ? null : new \DateTimeImmutable($entered), null === $left ? null : new \DateTimeImmutable($left),
                (null !== $entered && $entered > $first && $entered <= $last) || (null !== $left && $left >= $first && $left <= $last),
                $holding['address'] ?? null,
            );
        }

        return $shares;
    }

    /**
     * The homes of the organisation that are not its own over the year: those of a shared ownership (indivision)
     * it manages, those managed for their owner under a mandate running in the year.
     *
     * @return array<int, true> spl_object_id of each unit
     */
    private function notOwned(Organisation $organisation, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $excluded = [];
        foreach ($this->repositories->of(Ownership::class)->findBy(['organisation' => $organisation]) as $ownership) {
            foreach ($ownership->getUnits() as $unit) {
                $excluded[spl_object_id($unit)] = true;
            }
        }
        foreach ($this->repositories->of(Mandate::class)->findBy(['organisation' => $organisation]) as $mandate) {
            if ($mandate->overlaps($from, $to)) {
                foreach ($mandate->getUnits() as $unit) {
                    $excluded[spl_object_id($unit)] = true;
                }
            }
        }

        return $excluded;
    }

    /**
     * Where a line of the books goes: [column, axis, value] by its building (or its unit's building), null when it
     * names none (or a building it does not know), 'not_owned' for a home or a building whose homes are not the
     * organisation's.
     *
     * @param array<string, string> $dimensions
     * @param list<string>          $buildingIds
     */
    private function place(array $dimensions, array $columns, array $unitColumns, array $unitsById, array $buildingIds): array|string|null
    {
        if (isset($dimensions['building'])) {
            $key = 'b'.$dimensions['building'];
            if (isset($columns[$key])) {
                return [$key, 'building', $dimensions['building']];
            }

            // One of its buildings whose homes are none of its own; another organisation's: unknown here.
            return \in_array((string) $dimensions['building'], $buildingIds, true) ? 'not_owned' : null;
        }
        if (isset($dimensions['unit'])) {
            $unit = $unitsById[$dimensions['unit']] ?? null;
            if (null === $unit) {
                return null;
            }

            return isset($unitColumns[spl_object_id($unit)]) ? [$unitColumns[spl_object_id($unit)], 'unit', $dimensions['unit']] : 'not_owned';
        }

        return null;
    }

    /** Whether the line's entry moves cash (a bank, the till): what it records was received or paid then. */
    private static function touchesCash(EntryLine $line): bool
    {
        foreach ($line->getEntry()->getLines() as $other) {
            foreach (self::CASH as $prefix) {
                if (str_starts_with($other->getAccount()->getNumber(), $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function cents(mixed $value): ?int
    {
        $value = preg_replace('/[\s\x{00A0}\x{202F}€]/u', '', \is_scalar($value) ? (string) $value : '') ?? '';
        if ('' === $value || !preg_match('/^(-?)(\d+(?:[.,]\d{3})*|\d*)(?:[.,](\d{1,2}))?$/', $value, $m) || ('' === $m[2] && !isset($m[3]))) {
            return null;
        }

        return ('-' === $m[1] ? -1 : 1) * ((int) str_replace([',', '.'], '', $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0'));
    }

    /**
     * A payment's rent and charges parts: the call's proportions applied to what its payments had reached before and
     * after it, so the parts of a call's payments add up exactly; the rest is the VAT.
     *
     * @return array{0: int, 1: int}
     */
    private static function parts(Payment $payment): array
    {
        $call = $payment->getRentCall();
        $total = $call->getTotal();
        if ($total <= 0) {
            return [$payment->getAmount(), 0];
        }
        $before = 0;
        foreach ($call->getPayments() as $other) {
            if ($other === $payment) {
                break;
            }
            $before += $other->getAmount();
        }
        $after = $before + $payment->getAmount();
        $rent = static fn (int $paid): int => intdiv($paid * $call->getRent(), $total);
        $net = static fn (int $paid): int => intdiv($paid * ($call->getRent() + $call->getCharges()), $total);

        return [$rent($after) - $rent($before), ($net($after) - $rent($after)) - ($net($before) - $rent($before))];
    }
}
