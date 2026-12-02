<?php

namespace Base\Estate\Tax\France;

use Base\Estate\Entity\Associate;

/**
 * One associate's part of the year's return (cadre IX of the 2072): the shares held on 31 December out of all
 * the shares then, and the lines A to E as their quote-part of the company's amounts - in cents ($amounts) and in
 * whole euros as the forms take them ($euros), each line's parts adding up exactly to the company's line. An
 * associate who came in or left during the year is flagged ($toCheck): no rule of the form shares their year out
 * by dates, so the accountant decides (the split computed is that of 31 December).
 */
final class AssociateShare
{
    /**
     * @param array<string, int> $amounts A..E in cents
     * @param array<string, int> $euros   A..E in euros
     */
    public function __construct(
        public readonly ?Associate $associate,
        public readonly int $associateId,
        public readonly string $name,
        public readonly int $shares,
        public readonly int $totalShares,
        public readonly array $amounts,
        public readonly array $euros,
        public readonly ?\DateTimeImmutable $enteredOn = null,
        public readonly ?\DateTimeImmutable $leftOn = null,
        public readonly bool $toCheck = false,
        public readonly ?string $address = null,
    ) {
    }

    /** Their quote-part, 0 to 1. */
    public function getRate(): float
    {
        return $this->totalShares > 0 ? $this->shares / $this->totalShares : 0.0;
    }
}
