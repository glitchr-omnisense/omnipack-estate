<?php

namespace Tests\Base\Estate\Tax\France;

use Base\Estate\Entity\Organisation;
use Base\Estate\Tax\France\RentalIncomeReturn;
use Base\Estate\Tax\TaxForms;
use Base\Ledger\Service\Posting;

/**
 * The French return behind the neutral contract the pages use (TaxFormInterface, TaxForms): an organisation in
 * France files it, one elsewhere none; the amounts typed are read as euros and kept to the form's own boxes.
 */
final class TaxFormTest extends TaxTestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Posting::class)) {
            self::markTestSkipped('omnipack/ledger is needed.');
        }
        parent::setUp();
    }

    public function testTheFormOfAnOrganisationsCountry(): void
    {
        $french = $this->service();
        $forms = new TaxForms([$french]);

        self::assertSame('fr.2072', $french->key());
        self::assertSame('tax.fr.document', $french->documentName());
        self::assertSame('FR', $this->organisation->getCountry(), 'France unless said otherwise');
        self::assertSame($french, $forms->for($this->organisation));
        self::assertNull($forms->for((new Organisation('SPRL Exemple'))->setCountry('be')), 'no return for Belgium: no button, a 404');
        self::assertNull((new TaxForms([]))->for($this->organisation));
        self::assertStringStartsWith('@Estate/tax/fr/', $french->templates()['statement']);
    }

    public function testTheAmountsTyped(): void
    {
        $overrides = $this->service()->overrides(2025, [
            '9' => ['b1' => '1 234,56', 'b2' => '', 'u31' => '-50', 'x9' => '12'],
            '13' => ['b1' => "2\u{202F}000 €", 'b2' => '1234.5', 'u31' => 'abc'],
            '16' => ['b1' => '99'],
            'R1' => ['b1' => '5'],
        ]);

        self::assertSame(['9' => ['b1' => 123456, 'u31' => -5000], '13' => ['b1' => 200000, 'b2' => 123450]], $overrides, 'a formula line, an unknown box or column, an empty or unreadable cell left out');
    }

    public function testAnAssociatesShare(): void
    {
        $this->associate('Alice', 'Martin', 1);
        $service = $this->service();
        $figures = $service->compute($this->organisation, 2025);

        self::assertSame('Alice Martin', $service->associateShare($figures, $figures->associates[0]->associateId)?->name);
        self::assertNull($service->associateShare($figures, 999999));
    }
}
