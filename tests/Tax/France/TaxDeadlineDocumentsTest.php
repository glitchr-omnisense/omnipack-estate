<?php

namespace Tests\Base\Estate\Tax\France;

use Base\Company\Deadline\DeadlineDocumentsInterface;
use Base\Company\Entity\Deadline;
use Base\Estate\Entity\Organisation;
use Base\Estate\Tax\France\TaxDeadlineDocuments;
use Base\Admin\Router\AdminUrlGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatableInterface;
use Tests\Base\Estate\InMemoryPersistence;

/**
 * The 2072's deadline, due in May 2026 for the year 2025 (omnistate/france's key "france|fr.2072|2025-01-01/
 * 2025-12-31"), has two buttons: the 2025 worksheet of the organisation carrying its SIREN, and its associates'
 * section. Another deadline, an unknown SIREN or an organisation outside France: none.
 */
final class TaxDeadlineDocumentsTest extends TestCase
{
    public function testTheButtonsOfThe2072sDeadline(): void
    {
        if (!interface_exists(DeadlineDocumentsInterface::class) || !class_exists(AdminUrlGenerator::class)) {
            self::markTestSkipped('omnipack/company with its documents of a deadline is needed.');
        }
        $sci = (new Organisation('SCI Exemple'))->setSiren('123 456 789');
        (new \ReflectionProperty($sci, 'id'))->setValue($sci, 4);
        $belgian = (new Organisation('SPRL Exemple'))->setSiren('987654321')->setCountry('BE');
        $records = [Organisation::class => [$sci, $belgian]];
        $asked = [];
        $urls = $this->createStub(AdminUrlGenerator::class);
        foreach (['setController', 'setAction', 'setEntityId'] as $method) {
            $urls->method($method)->willReturnCallback(function ($value) use (&$asked, $urls) { $asked[] = $value; return $urls; });
        }
        $urls->method('set')->willReturnCallback(function ($name, $value) use (&$asked, $urls) { $asked[] = $name.'='.$value; return $urls; });
        $urls->method('generateUrl')->willReturn('/admin/organisations/4/tax-return?year=2025');
        $documents = new TaxDeadlineDocuments(new InMemoryPersistence($records), $urls);

        $deadline = (new Deadline('Déclaration 2072', new \DateTimeImmutable('2026-05-05'), '123456789'))->setObligationKey('france|fr.2072|2025-01-01/2025-12-31');
        self::assertTrue($documents->supports($deadline));
        self::assertSame(2025, TaxDeadlineDocuments::yearOf($deadline), 'the period\'s closing year: the income\'s, not the filing\'s');
        $buttons = $documents->documents($deadline);
        self::assertCount(2, $buttons);
        self::assertSame('/admin/organisations/4/tax-return?year=2025', $buttons[0]->url);
        self::assertSame('/admin/organisations/4/tax-return?year=2025#associates', $buttons[1]->url);
        self::assertInstanceOf(TranslatableInterface::class, $buttons[0]->label);
        self::assertSame('tax.fr.document', $buttons[0]->label->getMessage());
        self::assertContains('taxReturn', $asked);
        self::assertContains(4, $asked);
        self::assertContains('year=2025', $asked);

        self::assertSame(2026, TaxDeadlineDocuments::yearOf((clone $deadline)->setObligationKey('france|fr.2072|2026')), 'a period of a year: that year');
        self::assertFalse($documents->supports((clone $deadline)->setObligationKey('france|fr.2065|2025-01-01/2025-12-31')));
        self::assertFalse($documents->supports(new Deadline('Assemblée générale', new \DateTimeImmutable('2026-06-30'), '123456789')));
        self::assertSame([], $documents->documents((new Deadline('2072', new \DateTimeImmutable('2026-05-05'), '111111111'))->setObligationKey('france|fr.2072|2025-01-01/2025-12-31')), 'no organisation with that SIREN');
        self::assertSame([], $documents->documents((new Deadline('2072', new \DateTimeImmutable('2026-05-05'), '987654321'))->setObligationKey('france|fr.2072|2025-01-01/2025-12-31')), 'not in France');
    }
}
