<?php

namespace Base\Estate\Tax;

use Base\Estate\Entity\Organisation;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A country's return of an organisation's rental income for a year, as the back office's pages
 * (Controller\Admin\Organisation\TaxReturn, AdjustTaxReturn, AssociateStatement) show it: they know nothing of the
 * form itself - its key (TaxReturn::$form), the organisations it applies to, the name its document goes by, its
 * figures and the templates that draw them come from here. Each country is a namespace of its own beside this one
 * (Tax\France). Autoconfigured: a service implementing it is found by TaxForms.
 */
#[AutoconfigureTag(self::TAG)]
interface TaxFormInterface
{
    public const TAG = 'estate.tax_form';

    /** The form's key, what TaxReturn::$form holds ("<country>.<form>"). */
    public function key(): string;

    /** Whether the organisation files this return (its country, its kind). */
    public function appliesTo(Organisation $organisation): bool;

    /** The name its document goes by, a translation key of the `estate` domain. */
    public function documentName(): string;

    /** The year's figures, as the templates read them. */
    public function compute(Organisation $organisation, int $year): object;

    /**
     * The associates' holdings at the year's end, as TaxReturn::close() freezes them.
     *
     * @return list<array<string, mixed>>
     */
    public function holdings(Organisation $organisation, int $year): array;

    /**
     * The amounts typed over the boxes as the worksheet posts them, kept to the form's own boxes, in cents.
     *
     * @param array<mixed> $posted
     *
     * @return array<string, array<string, int>> box => column => cents
     */
    public function overrides(int $year, array $posted): array;

    /** One associate's part of the figures, null when they have none that year. */
    public function associateShare(object $figures, int $associateId): ?object;

    /** @return array{worksheet: string, pdf: string, statement: string} the templates drawing the figures */
    public function templates(): array;
}
