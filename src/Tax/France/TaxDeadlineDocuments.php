<?php

namespace Base\Estate\Tax\France;

use Base\Admin\Router\AdminRouteRegistry;
use Base\Company\Deadline\DeadlineDocument;
use Base\Company\Deadline\DeadlineDocumentsInterface;
use Base\Company\Entity\Deadline;
use Base\Database\Repository\Repositories;
use Base\Estate\Controller\Admin\Crud\OrganisationCrudController;
use Base\Estate\Entity\Organisation;
use Base\Admin\Router\AdminUrlGenerator;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The 2072's deadline (omnistate/france's obligation fr.2072, written by omnipack/company with the key
 * "france|fr.2072|<period>") gets two buttons on its page: « Cerfa 2072 », the worksheet, and « Relevés des
 * associés », the worksheet's associates' section where each one's statement is. The period of the key is the
 * fiscal year the return covers - "2025-01-01/2025-12-31" for the one due in May 2026 -, its closing year the year of
 * the income; the organisation is the one carrying the deadline's SIREN, in France. Loaded only with omnipack/company.
 */
class TaxDeadlineDocuments implements DeadlineDocumentsInterface
{
    private const OBLIGATION = 'fr.2072';

    public function __construct(
        private readonly Repositories $repositories,
        private readonly AdminUrlGenerator $urls,
        private readonly ?AdminRouteRegistry $routes = null,
    ) {
    }

    public function supports(Deadline $deadline): bool
    {
        return null !== $deadline->getSiren() && null !== self::yearOf($deadline);
    }

    public function documents(Deadline $deadline): array
    {
        $year = self::yearOf($deadline);
        $organisation = null === $year || null === $deadline->getSiren() ? null : $this->repositories->of(Organisation::class)->findOneBy(['siren' => $deadline->getSiren()]);
        if (!$organisation instanceof Organisation || 'FR' !== $organisation->getCountry()) {
            return [];
        }
        $url = $this->urls
            ->setController($this->routes?->getControllerForEntity(Organisation::class) ?? OrganisationCrudController::class)
            ->setAction('taxReturn')
            ->setEntityId($organisation->getId())
            ->set('year', $year)
            ->generateUrl();

        return [
            new DeadlineDocument(new TranslatableMessage('tax.fr.document', [], 'estate'), $url, 'fa-solid fa-file-invoice'),
            new DeadlineDocument(new TranslatableMessage('tax.fr.document_statements', [], 'estate'), $url.'#associates', 'fa-solid fa-user-group'),
        ];
    }

    /**
     * The year of the income a 2072 deadline is about: the closing year of the key's period ("<register>|fr.2072|
     * 2025-01-01/2025-12-31" is 2025), a period of one year or date its own year; the year before its due date when
     * the key says none. Null for another deadline.
     */
    public static function yearOf(Deadline $deadline): ?int
    {
        $parts = explode('|', (string) $deadline->getObligationKey());
        if (\count($parts) < 3 || self::OBLIGATION !== $parts[1]) {
            return null;
        }
        $period = trim($parts[2]);
        $end = str_contains($period, '/') ? substr($period, (int) strrpos($period, '/') + 1) : $period;
        if (preg_match('/^(\d{4})/', $end, $m)) {
            return (int) $m[1];
        }

        return (int) $deadline->getDueOn()->format('Y') - 1;
    }
}
