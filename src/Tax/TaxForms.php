<?php

namespace Base\Estate\Tax;

use Base\Estate\Entity\Organisation;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** The returns the site knows (TaxFormInterface), and the one an organisation files - none for a country without one. */
class TaxForms
{
    /** @param iterable<TaxFormInterface> $forms */
    public function __construct(#[AutowireIterator(TaxFormInterface::TAG)] private readonly iterable $forms = [])
    {
    }

    public function for(Organisation $organisation): ?TaxFormInterface
    {
        foreach ($this->forms as $form) {
            if ($form->appliesTo($organisation)) {
                return $form;
            }
        }

        return null;
    }
}
