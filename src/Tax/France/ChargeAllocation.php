<?php

namespace Base\Estate\Tax\France;

use Base\Estate\Model\Shares;

/**
 * An amount of the return that names no building - a line of the books without a building or unit dimension, a
 * loan of the whole company - shared out over the buildings pro rata of the rents each one received in the year
 * (the premises' number when none received any; equal parts when no building has premises either). Kept as such on
 * the worksheet, so the line can be given its building in the books instead.
 */
final class ChargeAllocation
{
    public const BY_RENTS = 'rents';
    public const BY_PREMISES = 'premises';
    public const EQUALLY = 'equally';

    /**
     * @param string             $line        the 2072's line it is carried on
     * @param int                $amount      in cents
     * @param array<string, int> $shares      column => cents, adding up to $amount exactly
     * @param string             $basis       BY_RENTS, BY_PREMISES or EQUALLY
     * @param string|null        $account     the account of the books, null for a loan's interest
     * @param int|null           $entryLineId the line of the books, to fix
     */
    public function __construct(
        public readonly string $line,
        public readonly int $amount,
        public readonly array $shares,
        public readonly string $basis,
        public readonly string $label,
        public readonly ?string $account = null,
        public readonly ?\DateTimeImmutable $date = null,
        public readonly ?int $entryLineId = null,
        public readonly ?int $entryId = null,
    ) {
    }

    /**
     * $amount shared out by weights (column => rents received, premises...) to the cent, the parts adding up to it:
     * the largest remainders get the cents left. No positive weight: equal parts.
     *
     * @param array<string, int> $weights
     *
     * @return array{0: array<string, int>, 1: string} the shares and the basis used (BY_RENTS... as given, or EQUALLY)
     */
    public static function split(int $amount, array $weights, string $basis = self::BY_RENTS): array
    {
        if ([] === $weights) {
            return [[], $basis];
        }
        $weights = array_map(static fn (int $weight) => max(0, $weight), $weights);
        $total = array_sum($weights);
        if (0 === $total) {
            $weights = array_fill_keys(array_keys($weights), 1);
            $total = \count($weights);
            $basis = self::EQUALLY;
        }
        $fractions = array_map(static fn (int $weight) => [$weight, $total], $weights);

        return [Shares::allocate($amount, $fractions), $basis];
    }
}
