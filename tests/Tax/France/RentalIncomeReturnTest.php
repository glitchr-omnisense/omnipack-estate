<?php

namespace Tests\Base\Estate\Tax\France;

use Base\Estate\Entity\Loan;
use Base\Estate\Entity\TaxReturn;
use Base\Estate\Tax\France\RentalIncomeReturn;
use Base\Estate\Tax\France\ChargeAllocation;
use Base\Estate\Tax\France\Form2072;
use Base\Ledger\Service\Posting;

/**
 * The 2072 of SCI Exemple for 2025 (TaxTestCase): the rents received rather than called, the books' charges by
 * building - a unit's line on its building, one naming none shared out pro rata of the rents to the cent -, line 7,
 * the loans or 6611, the amounts typed over a box, what is not carried and why, the associates' shares.
 */
final class RentalIncomeReturnTest extends TaxTestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Posting::class)) {
            self::markTestSkipped('omnipack/ledger is needed.');
        }
        parent::setUp();

        $this->entry('2025-03-10', 'Assurance PNO', [['616', 30000, 0, ['building' => '1']], ['512', 0, 30000]], 'bank:1');
        $this->entry('2025-04-10', 'Plombier', [['615', 12000, 0, ['unit' => '21']], ['512', 0, 12000]], 'bank:2');
        $this->entry('2025-10-15', 'Taxe foncière', [['63512', 62000, 0], ['512', 0, 62000]], 'bank:3');
        $this->entry('2025-06-01', 'Expert-comptable', [['6226', 10001, 0], ['512', 0, 10001]], 'bank:4');
        $this->entry('2025-12-31', 'Intérêts', [['6611', 9000, 0, ['building' => '1']], ['512', 0, 9000]], 'bank:5');
        $this->entry('2025-12-31', 'Frais bancaires', [['627', 1500, 0], ['512', 0, 1500]], 'bank:6');
        $this->entry('2025-12-31', 'Dotation', [['681', 50000, 0], ['2813', 0, 50000]]);
        $this->entry('2025-05-20', 'Cuisine posée', [['2135', 200000, 0, ['unit' => '11']], ['512', 0, 200000]], 'bank:7');
        $this->entry('2025-01-01', 'Loyer 01/2025', [['411', 85000, 0], ['706', 0, 80000, ['unit' => '11']], ['708', 0, 5000, ['unit' => '11']]], 'estate:rent:AVIS-2025-01-B-11');
        $this->entry('2025-07-01', 'Loyer garage', [['512', 15000, 0], ['706', 0, 15000, ['unit' => '31']]], 'bank:8');
        $this->entry('2025-08-01', 'Charges indivision', [['614', 7000, 0, ['ownership' => '5']], ['512', 0, 7000]], 'bank:9');
        $this->entry('2025-08-02', 'Réparation indivision', [['615', 4000, 0, ['unit' => '22']], ['512', 0, 4000]], 'bank:10');
        $this->entry('2024-12-20', 'Assurance 2024', [['616', 99900, 0, ['building' => '1']], ['512', 0, 99900]], 'bank:11');
    }

    public function testTheMappingOfTheBooksAndTheFormulas(): void
    {
        $form = Form2072::forYear(2025);
        self::assertSame(2026, $form->millesime);
        self::assertTrue($form->isExact());
        self::assertSame('9', $form->lineFor('6152'), 'the longest prefix: 6152 is under 615');
        self::assertSame('1', $form->lineFor('7083'), '7083 (rents of parkings) is not under 708');
        self::assertSame(Form2072::RECOVERED_CHARGES, $form->treatmentOf('708')['reason']);
        self::assertSame('12', $form->lineFor('63512'));
        self::assertSame(Form2072::FLAT, $form->treatmentOf('6354')['reason'], 'under 635, but its own prefix');
        self::assertSame(Form2072::FLAT, $form->treatmentOf('627')['reason']);
        self::assertSame(Form2072::CAPITAL, $form->treatmentOf('2135')['reason']);
        self::assertSame(Form2072::UNMAPPED, $form->treatmentOf('6288')['reason']);
        self::assertNull($form->treatmentOf('512')['reason'], 'a balance sheet account is none of the form\'s');
        self::assertSame(['615', '6063'], $form->prefixesOf('9'));

        $column = $form->evaluate(['1' => 1000, '3' => 50, '6' => 100, '7' => 20, '9' => 300, '9bis' => 200, '13' => 40, '14' => 10, '17' => 150, '19' => 5, '20' => 7, '22' => -30]);
        self::assertSame(1050, $column['5']);
        self::assertSame(100 + 20 + 300 + 40 - 10, $column['16'], '9 bis is part of 9, not added; 14 subtracted');
        self::assertSame(1050 - 450 - 150, $column['18']);
        self::assertSame(450 + 5 - 7, $column['21']);
        self::assertSame(448 - 30, $column['23']);
        self::assertSame(['R1' => 1050 + 5 - 7 - 30, 'R2' => 300, 'R3' => 450, 'R4' => 150, 'R5' => 418], $form->boxes($column));
        self::assertSame(['A' => 1018, 'B' => 450, 'C' => 200, 'D' => 150, 'E' => 418], $form->associateTotals($column));
        self::assertSame('112 bis', $form->associateLines()['C']['line2044']);

        // A year whose form is not published yet: the latest one, said so.
        $next = Form2072::forYear(2026);
        self::assertSame(2026, $next->millesime);
        self::assertFalse($next->isExact());
    }

    public function testTheRentsReceivedOnTheCashBasis(): void
    {
        $figures = $this->service()->compute($this->organisation, 2025);

        self::assertSame(['b1', 'b2', 'u31'], array_keys($figures->columns), 'building 3 is managed for its owner: out; house 31 its own column');
        // December 2024's rent paid in January, January's, February's in two payments; the charges are not receipts.
        self::assertSame(80000 + 80000 + 60000, $figures->computedAmount('1', 'b1'));
        self::assertSame(50000, $figures->computedAmount('1', 'b2'), 'flat 22, in a shared ownership, stays out');
        self::assertSame(40000 + 15000, $figures->computedAmount('1', 'u31'), 'December\'s paid in 2026 does not count; a rent posted against the bank does');
        self::assertSame(5000 + 5000 + 3000, $figures->chargesReceived);
        self::assertSame(220000 + 50000 + 55000, $figures->total()['1']);
    }

    public function testTheChargesByBuildingAndThoseSharedOutToTheCent(): void
    {
        $figures = $this->service()->compute($this->organisation, 2025);

        self::assertSame(30000, $figures->computedAmount('8', 'b1'), 'the building\'s dimension');
        self::assertSame(12000, $figures->computedAmount('9', 'b2'), 'a unit\'s dimension gives its building');
        self::assertSame(9000, $figures->computedAmount('17', 'b1'), 'no loan record: 6611');
        self::assertSame('ledger', $figures->interestSource);

        // No building: shared out pro rata of the rents received, 220 000 : 50 000 : 55 000, the cents left to the largest remainders.
        self::assertCount(2, $figures->allocations);
        [$tax, $fees] = $figures->allocations[0]->line === '12' ? $figures->allocations : array_reverse($figures->allocations);
        self::assertSame(ChargeAllocation::BY_RENTS, $tax->basis);
        self::assertSame(['b1' => 41969, 'b2' => 9539, 'u31' => 10492], $tax->shares);
        self::assertSame(['b1' => 6770, 'b2' => 1539, 'u31' => 1692], $fees->shares);
        self::assertSame(62000, array_sum($tax->shares));
        self::assertSame(10001, $figures->total()['6']);
        self::assertSame('6226', $fees->account);
        self::assertNotNull($fees->entryLineId);

        // Line 7: 20 € per premises - building 1 declares 3, building 2 counts its own flat alone, the house one.
        self::assertSame(6000, $figures->computedAmount('7', 'b1'));
        self::assertSame(2000, $figures->computedAmount('7', 'b2'));
        self::assertSame(2000, $figures->computedAmount('7', 'u31'));
        self::assertSame(0, $figures->total()['3']);

        // What the books hold and the return does not.
        $reasons = [];
        foreach ($figures->notCarried as $row) {
            $reasons[$row['account'].' '.$row['reason']] = $row['amount'];
        }
        self::assertSame([
            '614 not_owned' => 7000, '615 not_owned' => 4000, '627 flat' => 1500, '681 depreciation' => 50000,
            '706 rents' => 80000, '708 recovered_charges' => 5000,
        ], $reasons);
        self::assertSame([['account' => '2135', 'label' => 'Compte 2135', 'amount' => 200000]], $figures->capitalised);

        // The gap explained: the accounting result plus every effect is the computed line 23.
        $effects = array_sum(array_column($figures->notCarried, 'effect')) + array_sum(array_column($figures->additions, 'effect'));
        self::assertSame($figures->computedResult(), $figures->accountingResult + $effects);
        self::assertSame(325000 - 10001 - 10000 - 30000 - 12000 - 62000 - 9000, $figures->computedResult());
    }

    public function testTheLoansReplaceThe6611(): void
    {
        $this->records[Loan::class] = [
            (new Loan($this->organisation, 'Banque A', new \DateTimeImmutable('2020-01-15')))->setBuilding($this->buildings[1])->setAmount(20000000)->setInterest(2025, 7000)->setInterest(2024, 8000),
            (new Loan($this->organisation, 'Banque B'))->setInterestsText("2025 = 30,00\n2023 = 1 234,56\nnot a line"),
        ];
        self::assertSame(['2023' => 123456, '2025' => 3000], $this->records[Loan::class][1]->getInterests());
        $figures = $this->service()->compute($this->organisation, 2025);

        self::assertSame('loans', $figures->interestSource);
        self::assertSame(7000 + 2031, $figures->computedAmount('17', 'b1'), 'Banque A on building 1, Banque B shared out');
        self::assertSame(10000, $figures->total()['17']);
        self::assertContains(['account' => '6611', 'label' => 'Compte 6611', 'reason' => 'loans', 'amount' => 9000, 'effect' => 9000], $figures->notCarried);
        $effects = array_sum(array_column($figures->notCarried, 'effect')) + array_sum(array_column($figures->additions, 'effect'));
        self::assertSame($figures->computedResult(), $figures->accountingResult + $effects);

        // No interest entered for 2026 and no 6611 then: neither.
        self::assertNull($this->service()->compute($this->organisation, 2026)->interestSource);
    }

    public function testTheAmountsTypedOverABox(): void
    {
        $return = (new TaxReturn($this->organisation, 2025, RentalIncomeReturn::KEY))->setOverrides(['9' => ['b1' => 500000, 'b2' => null], '16' => ['b1' => 1]]);
        $this->records[TaxReturn::class] = [$return];
        $figures = $this->service()->compute($this->organisation, 2025);

        self::assertSame(0, $figures->computedAmount('9', 'b1'), 'the computed amount kept');
        self::assertSame(500000, $figures->amount('9', 'b1'));
        self::assertTrue($figures->isOverridden('9', 'b1'));
        self::assertFalse($figures->isOverridden('9', 'b2'));
        self::assertFalse($figures->isOverridden('16', 'b1'), 'a formula line is never typed over');
        self::assertSame($figures->column('b1', false)['16'] + 500000, $figures->amount('16', 'b1'));
        self::assertSame($figures->computedResult() - 500000, $figures->total()['23']);
    }

    public function testTheFormsAmountsInEuros(): void
    {
        $figures = $this->service()->compute($this->organisation, 2025);
        $euros = $figures->euros();

        self::assertSame(420, $euros['columns']['b1']['12'], '419,69 €');
        self::assertSame(95, $euros['columns']['b2']['12'], '95,39 €');
        self::assertSame(105, $euros['columns']['u31']['12'], '104,92 €');
        self::assertSame(620, $euros['total']['12'], 'the total of the rounded cells, as the online form adds them');
        self::assertSame(array_sum(array_column($euros['columns'], '23')), $euros['total']['23']);
        self::assertSame($euros['total']['23'], $euros['boxes']['R5']);
        self::assertSame($euros['boxes']['R1'] - $euros['boxes']['R3'] - $euros['boxes']['R4'], $euros['boxes']['R5']);
    }

    public function testWithoutTheBooks(): void
    {
        $figures = $this->service(false)->compute($this->organisation, 2025);

        self::assertNull($figures->accountingResult);
        self::assertContains('no_books', $figures->warnings);
        self::assertSame(310000, $figures->total()['1'], 'the payments alone');
        self::assertSame(10000, $figures->total()['7']);
    }
}
