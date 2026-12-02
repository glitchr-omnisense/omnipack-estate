<?php

namespace Tests\Base\Estate\Tax\France;

use Base\Estate\Entity\TaxReturn;
use Base\Estate\Tax\France\RentalIncomeReturn;
use Base\Ledger\Service\Posting;

/**
 * Each associate's lines A-E by the shares held on 31 December: those who came in or left during the year flagged
 * for the accountant, the parts adding up to the company's lines exactly, the holdings frozen when the return is
 * closed and following the associates again once it is reopened.
 */
final class AssociateSharesTest extends TaxTestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Posting::class)) {
            self::markTestSkipped('omnipack/ledger is needed.');
        }
        parent::setUp();
        $this->entry('2025-03-10', 'Assurance', [['616', 30001, 0, ['building' => '1']], ['512', 0, 30001]], 'bank:1');
    }

    public function testTheSharesOnThe31stOfDecember(): void
    {
        $alice = $this->associate('Alice', 'Martin', 50, '2015-06-01');
        $this->associate('Bruno', 'Petit', 30, '2025-06-01');
        $this->associate('Chloé', 'Durand', 20, '2015-06-01', '2025-03-01');
        $this->associate('Denis', 'Roux', 10, '2015-06-01', '2024-05-01');
        $alice->setAddress('3 rue de la Paix')->setPostcode('67000')->setCity('Strasbourg');

        $figures = $this->service()->compute($this->organisation, 2025);
        $shares = $figures->associates;

        self::assertSame(['Chloé Durand', 'Alice Martin', 'Bruno Petit'], array_map(fn ($s) => $s->name, $shares), 'Denis left in 2024: not in 2025\'s');
        self::assertSame([0, 50, 30], array_map(fn ($s) => $s->shares, $shares), 'Chloé left during the year: none on 31 December');
        self::assertSame([true, false, true], array_map(fn ($s) => $s->toCheck, $shares), 'came in or left during the year: to check');
        self::assertSame(80, $shares[1]->totalShares);
        self::assertSame('3 rue de la Paix, 67000 Strasbourg', $shares[1]->address);

        $company = $figures->form->associateTotals($figures->total());
        $euros = $figures->euros()['associates'];
        foreach (['A', 'B', 'C', 'D', 'E'] as $line) {
            self::assertSame($company[$line], array_sum(array_map(fn ($s) => $s->amounts[$line], $shares)), 'cents, line '.$line);
            self::assertSame($euros[$line], array_sum(array_map(fn ($s) => $s->euros[$line], $shares)), 'euros, line '.$line);
        }
        self::assertSame($shares[1]->amounts['A'] - $shares[1]->amounts['B'] - $shares[1]->amounts['D'], $shares[1]->amounts['E']);
        self::assertSame(0, $shares[0]->amounts['A']);
    }

    public function testTheHoldingsFrozenWhenClosed(): void
    {
        $alice = $this->associate('Alice', 'Martin', 50);
        $this->associate('Bruno', 'Petit', 50);
        $service = $this->service();
        $return = new TaxReturn($this->organisation, 2025, RentalIncomeReturn::KEY);
        $this->records[TaxReturn::class] = [$return];

        $return->close($service->holdings($this->organisation, 2025), new \DateTimeImmutable('2026-04-20 10:00'));
        self::assertTrue($return->isClosed());
        self::assertSame([['associate' => $alice->getId(), 'name' => 'Alice Martin', 'shares' => 50, 'enteredOn' => null, 'leftOn' => null, 'address' => null]], array_slice($return->getHoldings(), 0, 1));

        // Alice sells 40 of her shares to Bruno in 2026: 2025's return keeps its holdings.
        $alice->setShares(10);
        $closed = $service->compute($this->organisation, 2025);
        self::assertSame([50, 50], array_map(fn ($s) => $s->shares, $closed->associates));
        self::assertTrue($closed->isClosed());

        $return->reopen();
        self::assertNull($return->getHoldings());
        self::assertSame([10, 50], array_map(fn ($s) => $s->shares, $service->compute($this->organisation, 2025)->associates));
    }
}
