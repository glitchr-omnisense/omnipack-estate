<?php

namespace Base\Estate\Controller\Admin\Organisation;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Estate\Controller\Admin\Crud\OrganisationCrudController;
use Base\Estate\Service\Receipts;
use Base\Estate\Tax\TaxForms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An associate's statement of a year (?associate=<id>&year=), the attestation the company gives each one of their
 * share of its rental income and where to carry it on their own return - drawn by the form's own template, as a
 * PDF (its printable page without dompdf). The management's alone (ROLE_ADMIN): it hands it over.
 */
#[CrudAction('/{entityId}/tax-return/statement', methods: ['GET'], crud: OrganisationCrudController::class)]
final class AssociateStatement extends AbstractCrudAction
{
    public function __construct(
        private readonly TaxForms $forms,
        private readonly Receipts $receipts,
    ) {
    }

    public function __invoke(string $entityId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        [$organisation, $form] = TaxReturn::organisationAndForm($entityId, $this->findEntity(...), $this->forms);
        $year = $request->query->getInt('year');
        if ($year < 1990 || $year > (int) (new \DateTimeImmutable('today'))->format('Y')) {
            throw $this->createNotFoundException();
        }
        $figures = $form->compute($organisation, $year);
        $share = $form->associateShare($figures, $request->query->getInt('associate'));
        if (null === $share) {
            throw $this->createNotFoundException();
        }

        $html = $this->renderView($form->templates()['statement'], ['figures' => $figures, 'share' => $share, 'organisation' => $organisation, 'year' => $year, 'document' => $form->documentName()]);
        $pdf = $this->receipts->htmlToPdf($html);
        if (null === $pdf) {
            return new Response($html);
        }

        return new Response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => sprintf('inline; filename="%s-%d-%d.pdf"', str_replace('.', '-', $form->key()), $year, $request->query->getInt('associate'))]);
    }
}
