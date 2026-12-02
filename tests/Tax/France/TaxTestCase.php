<?php

namespace Tests\Base\Estate\Tax\France;

use Base\Estate\Entity\Associate;
use Base\Estate\Entity\Building;
use Base\Estate\Entity\Lease;
use Base\Estate\Entity\Mandate;
use Base\Estate\Entity\Mandator;
use Base\Estate\Entity\Organisation;
use Base\Estate\Entity\Ownership;
use Base\Estate\Entity\Payment;
use Base\Estate\Entity\RentCall;
use Base\Estate\Entity\Unit;
use Base\Estate\Enum\PaymentMethod;
use Base\Estate\Repository\PaymentRepository;
use Base\Estate\Tax\France\RentalIncomeReturn;
use Base\Ledger\Entity\Account;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\Entry;
use Base\Ledger\Entity\EntryLine;
use Base\Ledger\Entity\Journal;
use Base\Ledger\Repository\EntryLineRepository;
use PHPUnit\Framework\TestCase;
use Tests\Base\Estate\InMemoryPersistence;

/**
 * An SCI, SCI Exemple, its books (book 1) and its homes in 2025, in memory:
 *
 * - building 1, Rue des Lilas: flats 11 and 12 (3 premises declared: a cellar let apart);
 * - building 2, Quai: flat 21, and flat 22 held in a shared ownership the SCI manages (not its own);
 * - building 3: flat 33 alone, managed for its owner (not the SCI's: the building is left out);
 * - house 31, in no building: its own column.
 *
 * Rents received in 2025: building 1 2 200 € (December 2024's paid in January, January's, and February's in two
 * payments), building 2 500 €, house 31 400 € (December's paid in 2026 does not count).
 */
abstract class TaxTestCase extends TestCase
{
    /** @var array<class-string, list<object>> */
    protected array $records = [];
    /** @var list<Payment> */
    protected array $payments = [];
    /** @var list<EntryLine> */
    protected array $lines = [];
    protected int $ids = 1000;
    protected Organisation $organisation;
    protected Book $book;
    /** @var array<int, Unit> */
    protected array $units = [];
    /** @var array<int, Building> */
    protected array $buildings = [];

    protected function setUp(): void
    {
        $this->organisation = self::withId((new Organisation('SCI Exemple'))->setBookId(1)->setSiren('123456789')->setLegalForm('SCI')->setAddress('1 place de l\'Exemple')->setPostcode('67000')->setCity('Strasbourg'), 1);
        $this->book = new Book('SCI Exemple', '123456789');
        self::withId($this->book, 1);

        foreach ([1 => 'Rue des Lilas', 2 => 'Quai', 3 => 'Grand-Rue'] as $id => $name) {
            $this->buildings[$id] = self::withId((new Building($this->organisation, $name))->setAddress($id.' '.$name)->setPostcode('67000')->setCity('Strasbourg'), $id);
        }
        $this->buildings[1]->setPremises(3)->setNature('IR');
        foreach ([11 => 1, 12 => 1, 21 => 2, 22 => 2, 33 => 3, 31 => null] as $id => $building) {
            $unit = self::withId(new Unit($this->organisation, 31 === $id ? 'Maison' : 'Appartement '.$id, 'unit-'.$id), $id);
            $unit->setBuilding(null === $building ? null : $this->buildings[$building]);
            $this->units[$id] = $unit;
        }
        $this->units[31]->setAddress('5 chemin Vert')->setPostcode('67100')->setCity('Strasbourg');
        $ownership = (new Ownership($this->organisation, 'Indivision Quai'))->addUnit($this->units[22]);
        $mandate = (new Mandate($this->organisation, new Mandator('Propriétaire'), new \DateTimeImmutable('2024-01-01')))->addUnit($this->units[33]);

        $this->records = [
            Organisation::class => [$this->organisation],
            Building::class => array_values($this->buildings),
            Unit::class => array_values($this->units),
            Ownership::class => [$ownership],
            Mandate::class => [$mandate],
        ];

        $this->rent(11, '2024-12', 80000, 5000, ['2025-01-02' => 85000]);
        $this->rent(11, '2025-01', 80000, 5000, ['2025-01-05' => 85000]);
        $this->rent(12, '2025-02', 60000, 3000, ['2025-02-05' => 30000, '2025-03-01' => 33000]);
        $this->rent(21, '2025-03', 50000, 0, ['2025-03-03' => 50000]);
        $this->rent(31, '2025-11', 40000, 0, ['2025-11-05' => 40000]);
        $this->rent(31, '2025-12', 40000, 0, ['2026-01-04' => 40000]);
        $this->rent(22, '2025-04', 30000, 0, ['2025-04-05' => 30000]);
        $this->rent(33, '2025-04', 70000, 0, ['2025-04-06' => 70000]);
    }

    protected static function withId(object $entity, int $id): object
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);

        return $entity;
    }

    /** @param array<string, int> $payments paidOn => amount */
    protected function rent(int $unit, string $month, int $rent, int $charges, array $payments): RentCall
    {
        $lease = $this->units[$unit]->getLeases()->first() ?: null;
        if (null === $lease) {
            $lease = new Lease($this->units[$unit], 'B-'.$unit, new \DateTimeImmutable('2024-01-01'));
            $this->units[$unit]->getLeases()->add($lease);
        }
        $call = (new RentCall($lease, new \DateTimeImmutable($month.'-01')))->setRent($rent)->setCharges($charges);
        foreach ($payments as $on => $amount) {
            $payment = self::withId(new Payment($call, $amount, PaymentMethod::TRANSFER, new \DateTimeImmutable($on)), ++$this->ids);
            $call->addPayment($payment);
            $this->payments[] = $payment;
        }

        return $call;
    }

    /**
     * An entry of the books on $date: its lines [account, debit, credit, dimensions], from $source.
     *
     * @param list<array{0: string, 1: int, 2: int, 3?: array<string, string>}> $lines
     */
    protected function entry(string $date, string $label, array $lines, string $source = 'manual'): Entry
    {
        $entry = self::withId(new Entry($this->book, new Journal($this->book, 'OD', 'Opérations diverses'), new \DateTimeImmutable($date), $label, $source), ++$this->ids);
        foreach ($lines as $line) {
            $this->lines[] = self::withId(new EntryLine($entry, new Account($this->book, $line[0], 'Compte '.$line[0]), $line[1], $line[2], null, $label, null, null, $line[3] ?? []), ++$this->ids);
        }

        return $entry;
    }

    protected function persistence(): InMemoryPersistence
    {
        return new InMemoryPersistence(
            $this->records,
            function (object $entity): void {
                if (property_exists($entity, 'id') && null === $entity->getId()) {
                    self::withId($entity, ++$this->ids);
                }
            },
            find: fn (string $class, mixed $id) => Book::class === $class && 1 === (int) $id ? $this->book : null,
        );
    }

    protected function service(bool $books = true): RentalIncomeReturn
    {
        $payments = $this->createStub(PaymentRepository::class);
        $payments->method('receivedBetween')->willReturnCallback(fn (Organisation $o, \DateTimeImmutable $from, \DateTimeImmutable $to) => array_values(array_filter(
            $this->payments,
            fn (Payment $p) => $p->getRentCall()->getLease()->getUnit()->getOrganisation() === $o && $p->getPaidOn() >= $from && $p->getPaidOn() <= $to,
        )));
        $lines = null;
        if ($books) {
            $lines = $this->createStub(EntryLineRepository::class);
            $lines->method('forLedger')->willReturnCallback(fn (Book $book, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null, ?string $prefix = null) => array_values(array_filter(
                $this->lines,
                fn (EntryLine $l) => $l->getEntry()->getBook() === $book && $l->getEntry()->getDate() >= $from && $l->getEntry()->getDate() <= $to && str_starts_with($l->getAccount()->getNumber(), (string) $prefix),
            )));
        }

        return new RentalIncomeReturn($this->persistence(), $payments, $lines);
    }

    protected function associate(string $first, string $last, int $shares, ?string $since = null, ?string $leftOn = null): Associate
    {
        $associate = self::withId((new Associate($this->organisation, $first, $last, strtolower($first).'@example.org'))->setShares($shares), ++$this->ids);
        $associate->setSince(null === $since ? null : new \DateTimeImmutable($since))->setLeftOn(null === $leftOn ? null : new \DateTimeImmutable($leftOn));
        $this->records[Associate::class][] = $associate;

        return $associate;
    }
}
