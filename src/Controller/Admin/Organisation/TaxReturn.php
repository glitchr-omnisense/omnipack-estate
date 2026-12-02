<?php

namespace Base\Estate\Controller\Admin\Organisation;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Estate\Controller\Admin\Crud\OrganisationCrudController;
use Base\Estate\Entity\Organisation;
use Base\Estate\Service\Receipts;
use Base\Estate\Tax\TaxFormInterface;
use Base\Estate\Tax\TaxForms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;

/**
 * A company's rental income return of a year (?year=, last year by default) as a worksheet to copy into the online
 * form: the return its country has (Tax\TaxForms), its figures drawn by that form's own template - its boxes, its
 * buildings, the amounts read from the books linked to the general ledger, those to fix in the bank review, what
 * is not carried, the amounts typed over a box (AdjustTaxReturn), each associate's share and statement
 * (AssociateStatement). ?format=pdf: as a PDF (its printable page without dompdf). A company whose country has no
 * return: 404. The management's alone (ROLE_ADMIN), never an associate's or a tenant's.
 */
#[CrudAction('/{entityId}/tax-return', methods: ['GET'], crud: OrganisationCrudController::class)]
final class TaxReturn extends AbstractCrudAction
{
    public function __construct(
        private readonly TaxForms $forms,
        private readonly Receipts $receipts,
    ) {
    }

    public function __invoke(string $entityId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        [$organisation, $form] = $this->organisationAndForm($entityId, $this->findEntity(...), $this->forms);
        $current = (int) (new \DateTimeImmutable('today'))->format('Y');
        $year = $request->query->getInt('year', $current - 1);
        if ($year < 1990 || $year > $current) {
            throw $this->createNotFoundException();
        }
        $figures = $form->compute($organisation, $year);
        $parameters = [
            'figures' => $figures,
            'organisation' => $organisation,
            'year' => $year,
            'document' => $form->documentName(),
            // The general ledger's route when the site has it (the template links each amount read from the books).
            'ledger_route' => null !== $organisation->getBookId() && null !== $this->link('ledger_admin_general_ledger', ['book' => $organisation->getBookId()]) ? 'ledger_admin_general_ledger' : null,
            'review' => $this->link('ledger_front_review'),
            // An associate's statement: this address and &associate=<id>.
            'statement' => $this->crudUrl('associateStatement', $organisation, ['year' => $year]),
        ];

        if ('pdf' === $request->query->get('format')) {
            $html = $this->renderView($form->templates()['pdf'], $parameters);
            $pdf = $this->receipts->htmlToPdf($html);

            return null === $pdf
                ? new Response($html)
                : new Response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => sprintf('inline; filename="%s-%d-%s.pdf"', str_replace('.', '-', $form->key()), $year, $organisation->getSlug() ?: $organisation->getId())]);
        }

        return $this->renderCrud($form->templates()['worksheet'], $parameters + [
            'years' => array_combine($years = range($current, max($current - 5, 1990)), array_map(fn (int $y) => $this->crudUrl('taxReturn', $organisation, ['year' => $y]), $years)),
            'pdf' => $this->crudUrl('taxReturn', $organisation, ['year' => $year, 'format' => 'pdf']),
            'adjust' => $this->crudUrl('adjustTaxReturn', $organisation),
            'adjust_token' => CrudAction::tokenId('adjustTaxReturn'),
        ]);
    }

    /**
     * The company of the route and the return its country has; 404 for either missing.
     *
     * @param callable(string): object $find
     *
     * @return array{0: Organisation, 1: TaxFormInterface}
     */
    public static function organisationAndForm(string $entityId, callable $find, TaxForms $forms): array
    {
        $organisation = $find($entityId);
        $form = $organisation instanceof Organisation ? $forms->for($organisation) : null;
        if (null === $form) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('No tax return for this organisation.');
        }

        return [$organisation, $form];
    }

    /** A page of another package (the general ledger, the bank review), null when the site does not route it. */
    private function link(string $route, array $parameters = []): ?string
    {
        try {
            return $this->generateUrl($route, $parameters);
        } catch (RoutingException) {
            return null;
        }
    }
}
