<?php

namespace Tests\Base\Estate\Tax\France;

use Base\Estate\Entity\Organisation;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\TaxFormInterface;
use Base\Ledger\Tax\TaxForms;

/**
 * The French return as a form of omnipack/ledger's tax returns (Base\Ledger\Tax\TaxFormInterface): the book of an
 * organisation in France files it, one elsewhere or of no organisation none; it answers the obligation fr.2072 and
 * knows its book's company by its SIREN; the amounts typed are read as euros and kept to the form's own boxes; its
 * close freezes the associates' holdings.
 */
final class TaxFormTest extends TaxTestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(TaxFormInterface::class)) {
            self::markTestSkipped('omnipack/ledger with its tax returns is needed.');
        }
        parent::setUp();
    }

    public function testTheFormOfABooksOwner(): void
    {
        $belgian = self::withId((new Organisation('SPRL Exemple'))->setCountry('be')->setBookId(2)->setSiren('987654321'), 2);
        $this->records[Organisation::class][] = $belgian;
        $french = $this->service();
        $forms = new TaxForms([$french]);

        self::assertSame('fr.2072', $french->key());
        self::assertSame(['fr.2072'], $french->obligations());
        self::assertSame('tax.fr.document', $french->documentName()->getMessage());
        self::assertSame('FR', $this->organisation->getCountry(), 'France unless said otherwise');
        self::assertSame([$french], $forms->forBook($this->book));
        self::assertSame($french, $forms->byKey('fr.2072'));
        self::assertSame([$french], $forms->forObligation('fr.2072'));
        self::assertSame($this->organisation, $french->organisationOf($this->book));
        self::assertSame('123456789', $french->sirenOf($this->book), 'the book carries no SIREN: its organisation\'s');
        self::assertSame([], $forms->forBook(self::withId(new Book('SPRL Exemple'), 2)), 'no return for Belgium: no button, a 404');
        self::assertSame([], $forms->forBook(self::withId(new Book('Autre'), 3)), 'a book of no organisation');
        self::assertSame([], $forms->forBook(new Book('Nouveau')));
        self::assertSame('associates', $french->sections()[0]['fragment']);
        self::assertSame('tax.fr.document_statements', $french->sections()[0]['label']->getMessage());
        self::assertStringStartsWith('@Estate/tax/fr/', $french->templates()['worksheet']);
    }

    public function testTheAmountsTyped(): void
    {
        $overrides = $this->service()->overrides(TaxReturn::ofYear($this->book, 'fr.2072', 2025), [
            '9' => ['b1' => '1 234,56', 'b2' => '', 'u31' => '-50', 'x9' => '12'],
            '13' => ['b1' => "2\u{202F}000 €", 'b2' => '1234.5', 'u31' => 'abc'],
            '16' => ['b1' => '99'],
            'R1' => ['b1' => '5'],
        ]);

        self::assertSame(['9' => ['b1' => 123456, 'u31' => -5000], '13' => ['b1' => 200000, 'b2' => 123450]], $overrides, 'a formula line, an unknown box or column, an empty or unreadable cell left out');
    }

    public function testAReturnOfTheLedgerComputed(): void
    {
        $this->associate('Alice', 'Martin', 1);
        $service = $this->service();
        $return = TaxReturn::ofYear($this->book, 'fr.2072', 2025)->setOverrides(['9' => ['b1' => 1000]]);
        $figures = $service->compute($return);

        self::assertSame(2025, $figures->year);
        self::assertSame($this->organisation, $figures->organisation);
        self::assertSame(1000, $figures->amount('9', 'b1'), 'the amounts typed of the return given, saved or not');
        self::assertEquals($service->compute($this->organisation, 2025)->total(false), $figures->total(false));
        self::assertSame(['holdings'], array_keys($service->snapshot($return)));
        self::assertSame('Alice Martin', $service->associateShare($figures, $figures->associates[0]->associateId)?->name);
        self::assertNull($service->associateShare($figures, 999999));
    }
}
