<?php

namespace Base\Estate\Entity;

use Base\Mapping as ORM;

/**
 * An organisation's return of a year's rental income on a form ($form, the key of a Tax\TaxFormInterface such as
 * "<country>.<form>": the country is its prefix): what the books do not say -
 * the amounts typed over a computed box ($overrides: line => column => cents, a column being a building, "b<id>", or
 * a unit outside any building, "u<id>") - and, once closed, the associates' holdings on 31 December frozen
 * ($holdings), so a share sold afterwards does not change the statements already given. Reopened, the holdings
 * follow the associates again.
 */
#[ORM\Entity]
#[ORM\Table(name: 'estate_tax_return')]
#[ORM\UniqueConstraint(name: 'estate_tax_return_year', columns: ['organisation_id', 'form', 'year'])]
class TaxReturn
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organisation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organisation $organisation;

    /** The year of the income (not the year it is filed in). */
    #[ORM\Column]
    private int $year;

    /** The form's key (Tax\TaxFormInterface::key()). */
    #[ORM\Column(length: 32)]
    private string $form;

    /** @var array<string, array<string, int>> line => column => cents */
    #[ORM\Column(type: 'json')]
    private array $overrides = [];

    /** @var list<array<string, mixed>>|null the associates on 31 December, frozen at the close */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $holdings = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    public function __construct(Organisation $organisation, int $year, string $form)
    {
        $this->organisation = $organisation;
        $this->year = $year;
        $this->form = $form;
    }

    public function __toString(): string { return $this->form.' '.$this->year; }
    public function getId(): ?int { return $this->id; }
    public function getOrganisation(): Organisation { return $this->organisation; }
    public function getYear(): int { return $this->year; }
    public function getForm(): string { return $this->form; }

    /** The country of its form: the key's prefix ("fr"). */
    public function getCountry(): string { return strtoupper(strstr($this->form, '.', true) ?: $this->form); }

    /** @return array<string, array<string, int>> line => column => cents */
    public function getOverrides(): array { return $this->overrides; }

    /** @param array<string, array<string, int|null>> $overrides line => column => cents, a null or missing cell taken off */
    public function setOverrides(array $overrides): self
    {
        $kept = [];
        foreach ($overrides as $line => $columns) {
            foreach ((array) $columns as $column => $amount) {
                if (null !== $amount && '' !== $amount) {
                    $kept[(string) $line][(string) $column] = (int) $amount;
                }
            }
        }
        ksort($kept, \SORT_NATURAL);
        $this->overrides = $kept;

        return $this;
    }

    public function getOverride(string $line, string $column): ?int
    {
        return $this->overrides[$line][$column] ?? null;
    }

    /** @return list<array<string, mixed>>|null */
    public function getHoldings(): ?array { return $this->holdings; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function isClosed(): bool { return null !== $this->closedAt; }

    /**
     * Closed: the holdings given (RentalIncomeReturn::holdings()) are kept as they are on that day.
     *
     * @param list<array<string, mixed>> $holdings
     */
    public function close(array $holdings, ?\DateTimeImmutable $at = null): self
    {
        $this->holdings = $holdings;
        $this->closedAt = $at ?? new \DateTimeImmutable();

        return $this;
    }

    /** Open again: the holdings follow the associates' records. */
    public function reopen(): self
    {
        $this->holdings = null;
        $this->closedAt = null;

        return $this;
    }
}
