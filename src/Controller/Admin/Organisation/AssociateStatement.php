<?php

namespace Base\Estate\Controller\Admin\Organisation;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Estate\Controller\Admin\Crud\OrganisationCrudController;
use Base\Estate\Entity\Organisation;
use Base\Estate\Service\Receipts;
use Base\Estate\Tax\France\RentalIncomeReturn;
use Base\Ledger\Entity\Book;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An associate's statement of a year's CERFA 2072 (?associate=<id>&year=), the attestation the company gives each
 * one of their share of its rental income and where to carry it on their own return, as a PDF (its printable page
 * without dompdf) - linked from the associates' section of the return's worksheet, omnipack/ledger's page of the
 * company's book. A company whose book does not file the 2072: 404. The management's alone (ROLE_ADMIN): it hands
 * it over. Loaded with omnipack/ledger only.
 */
#[CrudAction('/{entityId}/tax-return/statement', methods: ['GET'], crud: OrganisationCrudController::class)]
final class AssociateStatement extends AbstractCrudAction
{
    public function __construct(
        private readonly RentalIncomeReturn $form,
        private readonly Receipts $receipts,
    ) {
    }

    public function __invoke(string $entityId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $organisation = $this->findEntity($entityId);
        $book = $organisation instanceof Organisation && null !== $organisation->getBookId() ? $this->repositories()->of(Book::class)->find($organisation->getBookId()) : null;
        $year = $request->query->getInt('year');
        if (!$book instanceof Book || !$this->form->appliesTo($book) || $year < 1990 || $year > (int) (new \DateTimeImmutable('today'))->format('Y')) {
            throw $this->createNotFoundException();
        }
        $figures = $this->form->compute($organisation, $year);
        $share = $this->form->associateShare($figures, $request->query->getInt('associate'));
        if (null === $share) {
            throw $this->createNotFoundException();
        }

        $html = $this->renderView('@Estate/tax/fr/statement.html.twig', ['figures' => $figures, 'share' => $share, 'organisation' => $organisation, 'year' => $year]);
        $pdf = $this->receipts->htmlToPdf($html);
        if (null === $pdf) {
            return new Response($html);
        }

        return new Response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => sprintf('inline; filename="%s-%d-%d.pdf"', str_replace('.', '-', RentalIncomeReturn::KEY), $year, $request->query->getInt('associate'))]);
    }
}
