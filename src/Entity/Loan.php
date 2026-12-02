<?php

namespace Base\Estate\Entity;

use Base\Mapping as ORM;

/**
 * A loan the organisation took for its buildings (to buy, repair, improve them): its lender, when it started, how
 * much, the building it financed (none: the whole company's, shared out over the buildings), and the interest paid
 * each year as the lender's yearly statement gives it ($interests: year => cents) - what the tax return deducts as
 * the year's loan interest (the books' interest account standing in for it when no loan gives any).
 */
#[ORM\Entity]
#[ORM\Table(name: 'estate_loan')]
class Loan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organisation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organisation $organisation;

    #[ORM\ManyToOne(targetEntity: Building::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Building $building = null;

    #[ORM\Column(length: 160)]
    private string $lender = '';

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $startedOn;

    /** The amount borrowed, in cents. */
    #[ORM\Column]
    private int $amount = 0;

    /** Its account in the books, when it has one. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $account = null;

    /** @var array<string, int> year => interest paid that year, in cents */
    #[ORM\Column(type: 'json')]
    private array $interests = [];

    public function __construct(Organisation $organisation, string $lender = '', ?\DateTimeImmutable $startedOn = null)
    {
        $this->organisation = $organisation;
        $this->lender = $lender;
        $this->startedOn = $startedOn ?? new \DateTimeImmutable('today');
    }

    public function __toString(): string { return trim($this->lender.' '.$this->startedOn->format('m/Y')); }
    public function getId(): ?int { return $this->id; }
    public function getOrganisation(): Organisation { return $this->organisation; }
    public function setOrganisation(Organisation $organisation): self { $this->organisation = $organisation; return $this; }
    public function getBuilding(): ?Building { return $this->building; }
    public function setBuilding(?Building $building): self { $this->building = $building; return $this; }
    public function getLender(): string { return $this->lender; }
    public function setLender(string $lender): self { $this->lender = trim($lender); return $this; }
    public function getStartedOn(): \DateTimeImmutable { return $this->startedOn; }
    public function setStartedOn(\DateTimeImmutable $startedOn): self { $this->startedOn = $startedOn; return $this; }
    public function getAmount(): int { return $this->amount; }
    public function setAmount(?int $amount): self { $this->amount = max(0, (int) $amount); return $this; }
    public function getAccount(): ?string { return $this->account; }
    public function setAccount(?string $account): self { $account = preg_replace('/\s+/', '', (string) $account); $this->account = '' === $account ? null : $account; return $this; }

    /** @return array<string, int> year => cents, the years in order */
    public function getInterests(): array { return $this->interests; }

    /** The interest paid in $year, null when none was entered for it. */
    public function getInterest(int $year): ?int
    {
        return $this->interests[(string) $year] ?? null;
    }

    public function setInterest(int $year, ?int $cents): self
    {
        if (null === $cents) {
            unset($this->interests[(string) $year]);
        } else {
            $this->interests[(string) $year] = max(0, $cents);
        }
        ksort($this->interests);

        return $this;
    }

    /** @param array<string|int, int|null> $interests year => cents */
    public function setInterests(array $interests): self
    {
        $this->interests = [];
        foreach ($interests as $year => $cents) {
            if (preg_match('/^\d{4}$/', (string) $year)) {
                $this->setInterest((int) $year, null === $cents ? null : (int) $cents);
            }
        }

        return $this;
    }

    /** The interests as the back office edits them: one line per year, "2025 = 1 234,56". */
    public function getInterestsText(): string
    {
        return implode("\n", array_map(static fn (string $year, int $cents) => $year.' = '.number_format($cents / 100, 2, ',', ' '), array_keys($this->interests), $this->interests));
    }

    /** "2025 = 1 234,56" or "2025: 1234.56", one line per year; a line that is not one is left out. */
    public function setInterestsText(?string $text): self
    {
        $interests = [];
        foreach (preg_split('/\R/', (string) $text) ?: [] as $line) {
            if (preg_match('/^\s*(\d{4})\s*[=:;]\s*(-?[\d\s\x{00A0}\x{202F}.,]+?)\s*(?:€|EUR)?\s*$/u', $line, $m)) {
                $amount = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $m[2]) ?? '';
                // The last comma or dot is the decimal mark when two digits at most follow it.
                if (preg_match('/^(.*)[.,](\d{1,2})$/', $amount, $d)) {
                    $amount = str_replace([',', '.'], '', $d[1]).'.'.$d[2];
                } else {
                    $amount = str_replace([',', '.'], '', $amount);
                }
                $interests[$m[1]] = (int) round(100 * (float) $amount);
            }
        }

        return $this->setInterests($interests);
    }
}
