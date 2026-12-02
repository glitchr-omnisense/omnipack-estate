<?php

namespace Base\Estate\Controller\Admin\Crud;

use Base\Estate\Entity\Loan;
use Base\Field\AssociationField;
use Base\Field\DateField;
use Base\Field\TextareaField;
use Base\Field\TextField;

/** The company's loans: lender, start, amount, the building financed, the interest paid each year (the tax return's loan interest). */
class LoanCrudController extends AbstractEstateCrudController
{
    public static function getEntityFqcn(): string { return Loan::class; }
    public static function getPreferredIcon(): ?string { return 'fa-solid fa-hand-holding-dollar'; }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('organisation', 'Société')->setColumns(4);
        yield TextField::new('lender', 'Prêteur')->setColumns(4);
        yield AssociationField::new('building', 'Immeuble financé')->setRequired(false)->setColumns(4)->setHelp('Vide : l\'emprunt de toute la société, réparti entre ses immeubles.');
        yield DateField::new('startedOn', 'Débloqué le')->setColumns(3);
        yield $this->euros('amount', 'Montant emprunté')->setColumns(3);
        yield TextField::new('account', 'Compte comptable')->setRequired(false)->setColumns(3)->hideOnIndex();
        yield TextareaField::new('interestsText', 'Intérêts payés par année')->setRequired(false)->setColumns(12)
            ->setHelp('Une ligne par année, d\'après le relevé annuel de la banque : « 2025 = 1 234,56 ». Sans intérêts pour une année, la déclaration reprend le compte d\'intérêts de la comptabilité.');
    }
}
