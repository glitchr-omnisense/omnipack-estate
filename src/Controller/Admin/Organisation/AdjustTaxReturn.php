<?php

namespace Base\Estate\Controller\Admin\Organisation;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Estate\Controller\Admin\Crud\OrganisationCrudController;
use Base\Estate\Entity\TaxReturn as TaxReturnRecord;
use Base\Estate\Tax\TaxForms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The worksheet's form (TaxReturn), posted: `do=save` keeps the amounts typed over the boxes (overrides[box][column],
 * read by the form itself; an empty cell gives the box back to the computation), `do=close` freezes the associates'
 * holdings at the year's end (their statements stay as given), `do=reopen` opens it again. A closed return is not
 * changed: it is reopened first. The management's alone (ROLE_ADMIN); the gate checks the token.
 */
#[CrudAction('/{entityId}/tax-return/adjust', methods: ['POST'], crud: OrganisationCrudController::class)]
final class AdjustTaxReturn extends AbstractCrudAction
{
    public function __construct(private readonly TaxForms $forms)
    {
    }

    public function __invoke(string $entityId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        [$organisation, $form] = TaxReturn::organisationAndForm($entityId, $this->findEntity(...), $this->forms);
        $year = $request->request->getInt('year');
        if ($year < 1990 || $year > (int) (new \DateTimeImmutable('today'))->format('Y')) {
            throw $this->createNotFoundException();
        }
        $return = $this->repositories()->of(TaxReturnRecord::class)->findOneBy(['organisation' => $organisation, 'year' => $year, 'form' => $form->key()]);
        if (!$return instanceof TaxReturnRecord) {
            $return = new TaxReturnRecord($organisation, $year, $form->key());
            $this->unitOfWork()->persist($return);
        }

        $do = (string) $request->request->get('do', 'save');
        $message = ['year' => $year, 'document' => new TranslatableMessage($form->documentName(), [], 'estate')];
        if ('reopen' === $do) {
            $return->reopen();
            $flash = ['success', 'tax.flash.reopened'];
        } elseif ($return->isClosed()) {
            $flash = ['warning', 'tax.flash.closed_already'];
        } elseif ('close' === $do) {
            $return->close($form->holdings($organisation, $year));
            $flash = ['success', 'tax.flash.closed'];
        } else {
            $return->setOverrides($form->overrides($year, $request->request->all('overrides')));
            $flash = ['success', 'tax.flash.saved'];
        }
        $this->unitOfWork()->flush();
        $this->addFlash($flash[0], new TranslatableMessage($flash[1], $message, 'estate'));

        return $this->redirect($this->crudUrl('taxReturn', $organisation, ['year' => $year]));
    }
}
