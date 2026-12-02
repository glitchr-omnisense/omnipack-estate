<?php

namespace Tests\Base\Estate\Tax\France;

use Base\Estate\Service\Receipts;
use Base\Estate\Repository\RentCallRepository;
use Base\Estate\Twig\EstateExtension;
use Base\Ledger\Service\Posting;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The French return's printable pages, in French: the Cerfa 2072's worksheet (page 1's boxes, the buildings,
 * cadre VII, the associates) and an associate's statement (their lines A-E and the 2044's lines), then as PDF bytes
 * when dompdf is there.
 */
final class TaxReturnPdfTest extends TaxTestCase
{
    public function testTheWorksheetAndAStatement(): void
    {
        if (!class_exists(Posting::class) || !class_exists(Environment::class) || !class_exists(\Twig\Extra\Intl\IntlExtension::class) || !class_exists(TranslationExtension::class) || !class_exists(Translator::class)) {
            self::markTestSkipped('omnipack/ledger, Twig with its intl extension and the translator are needed.');
        }
        $this->entry('2025-03-10', 'Assurance', [['616', 30000, 0, ['building' => '1']], ['512', 0, 30000]], 'bank:1');
        $this->entry('2025-10-15', 'Taxe foncière', [['63512', 6200, 0], ['512', 0, 6200]], 'bank:2');
        $this->entry('2025-12-31', 'Divers', [['627', 1500, 0], ['681', 5000, 0], ['2135', 20000, 0], ['512', 0, 26500]], 'bank:3');
        $this->entry('2025-01-01', 'Loyer', [['411', 85000, 0], ['706', 0, 80000, ['unit' => '11']], ['708', 0, 5000, ['unit' => '11']]], 'estate:rent:X');
        $this->associate('Alice', 'Martin', 60)->setAddress('3 rue de la Paix')->setPostcode('67000')->setCity('Strasbourg');
        $this->associate('Bruno', 'Petit', 40, '2025-06-01');
        $figures = $this->service()->compute($this->organisation, 2025);

        \Locale::setDefault('fr');
        $translator = new Translator('fr');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', \dirname(__DIR__, 3).'/translations/estate+intl-icu.fr.yaml', 'fr', 'estate+intl-icu');
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3).'/templates', 'Estate');
        // The back office's frame, its blocks only.
        $frame = new \Twig\Loader\ArrayLoader(['@Admin/layout.html.twig' => '{% block page_title %}{% endblock %}|{% block content_header %}{% endblock %}|{% block content %}{% endblock %}']);
        $twig = new Environment(new \Twig\Loader\ChainLoader([$frame, $loader]), ['strict_variables' => true]);
        $twig->addFunction(new \Twig\TwigFunction('path', fn (string $route, array $parameters = []) => '/'.$route.'?'.http_build_query($parameters)));
        $twig->addFunction(new \Twig\TwigFunction('csrf_token', fn (string $id) => 'token-'.$id));
        $twig->addExtension(new \Twig\Extra\Intl\IntlExtension());
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new \Twig\Extension\AttributeExtension(EstateExtension::class));
        $extension = (new \ReflectionClass(EstateExtension::class))->newInstanceWithoutConstructor();
        $twig->addRuntimeLoader(new \Twig\RuntimeLoader\FactoryRuntimeLoader([EstateExtension::class => fn () => $extension]));
        $text = static fn (string $html): string => preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', preg_replace('#<style.*?</style>#s', '', $html)))));

        $html = $twig->render('@Estate/tax/fr/pdf.html.twig', ['figures' => $figures, 'organisation' => $this->organisation, 'year' => 2025, 'document' => 'tax.fr.document']);
        $sheet = $text($html);
        self::assertStringContainsString('Cerfa 2072 - revenus 2025', $sheet);
        self::assertStringContainsString('millésime 2026', $sheet);
        self::assertMatchesRegularExpression('/R1 Revenus bruts 3 100 €/u', $sheet);
        self::assertStringContainsString('Primes d\'assurance', $sheet);
        self::assertStringContainsString('IV-3 Maison 5 chemin Vert, 67100 Strasbourg', $sheet);
        self::assertStringContainsString('(!) Entré ou sorti en cours d\'année', $sheet);

        // The back office's worksheet: each amount of the books linked to the general ledger on its account and building.
        $page = $text($twig->render('@Estate/tax/fr/worksheet.html.twig', ['figures' => $figures, 'organisation' => $this->organisation, 'year' => 2025, 'document' => 'tax.fr.document',
            'ledger_route' => 'ledger_admin_general_ledger', 'review' => '/comptabilite', 'statement' => '/admin/organisations/1/tax-return/statement?year=2025',
            'years' => [2026 => '/y2026', 2025 => '/y2025'], 'pdf' => '/pdf', 'adjust' => '/adjust', 'adjust_token' => 'admin-action-adjustTaxReturn']));
        self::assertStringContainsString('Enregistrer les montants saisis', $page);
        self::assertDoesNotMatchRegularExpression('/\btax\.[a-z]/', $page.$sheet, 'every word translated');
        self::assertStringContainsString('Écart avec le résultat comptable', $page);
        $raw = $twig->render('@Estate/tax/fr/worksheet.html.twig', ['figures' => $figures, 'organisation' => $this->organisation, 'year' => 2025, 'document' => 'tax.fr.document',
            'ledger_route' => 'ledger_admin_general_ledger', 'review' => '/comptabilite', 'statement' => '/s?year=2025',
            'years' => [2025 => '/y2025'], 'pdf' => '/pdf', 'adjust' => '/adjust', 'adjust_token' => 'admin-action-adjustTaxReturn']);
        self::assertStringContainsString('/ledger_admin_general_ledger?book=1&amp;account=616&amp;from=2025-01-01&amp;to=2025-12-31&amp;dimension%5Bbuilding%5D=1', $raw);
        self::assertStringContainsString('name="overrides[9][b1]"', $raw);
        self::assertStringContainsString('/s?year=2025&amp;associate=', $raw);
        self::assertStringContainsString('value="token-admin-action-adjustTaxReturn"', $raw);

        $alice = $figures->associates[0];
        $statement = $text($twig->render('@Estate/tax/fr/statement.html.twig', ['figures' => $figures, 'share' => $alice, 'organisation' => $this->organisation, 'year' => 2025, 'document' => 'tax.fr.document']));
        self::assertStringContainsString('Relevé de l\'associé - revenus fonciers 2025', $statement);
        self::assertStringContainsString('60 parts sur 100 au 31 décembre 2025 (60,00 %)', $statement);
        self::assertMatchesRegularExpression('/A\. Quote-part des revenus bruts 1 860 € ligne 111/u', $statement);
        self::assertStringContainsString('ligne 112 bis', $statement);
        self::assertStringContainsString('Frais couverts par le forfait', $page);
        self::assertStringContainsString('au prorata des loyers encaissés', $page);
        self::assertStringContainsString('Immobilisations de l', $page);
        self::assertStringContainsString('4BA', $statement);
        self::assertStringContainsString('SIREN 123456789', $statement);
        self::assertStringNotContainsString('à confirmer avec l\'expert-comptable', $statement, 'Alice was there all year');

        $receipts = new Receipts($this->createStub(RentCallRepository::class), $twig);
        $pdf = $receipts->htmlToPdf($html);
        if (null === $pdf) {
            self::markTestIncomplete('dompdf is not installed: the printable page is served instead.');
        }
        self::assertStringStartsWith('%PDF-', $pdf);
    }
}
