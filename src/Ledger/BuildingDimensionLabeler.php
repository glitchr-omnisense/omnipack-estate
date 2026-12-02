<?php

namespace Base\Estate\Ledger;

use Base\Database\Repository\Repositories;
use Base\Estate\Entity\Building;
use Base\Estate\Entity\Organisation;
use Base\Estate\Entity\Unit;
use Base\Ledger\Dimension\DimensionChoicesInterface;
use Base\Ledger\Entity\Book;

/**
 * The ledger's "building" axis: a building's name for its id, and what the bank review offers to choose when a
 * line is categorized, split or made a rule - the buildings of the organisation whose book it is. A home that is
 * in no building is its own building for the rental income return (Tax\France\RentalIncomeReturn): it is offered on the "unit" axis
 * (the one estate already posts its rents with, named by UnitDimensionLabeler), so a charge of a lone house is
 * given to the house itself rather than to a building it is not in. An organisation with no such home is offered
 * the buildings alone.
 *
 * Loaded with an omnipack/ledger whose bank review offers dimensions (DimensionChoicesInterface).
 */
class BuildingDimensionLabeler implements DimensionChoicesInterface
{
    public const AXIS = 'building';

    public function __construct(private readonly Repositories $repositories)
    {
    }

    public function supports(string $axis): bool
    {
        return self::AXIS === $axis;
    }

    public function labels(string $axis, array $values): array
    {
        $ids = array_values(array_filter(array_map('intval', $values)));
        if ([] === $ids) {
            return [];
        }
        $labels = [];
        foreach ($this->repositories->of(Building::class)->findBy(['id' => $ids]) as $building) {
            $labels[(string) $building->getId()] = $building->getName();
        }

        return $labels;
    }

    public function choices(Book $book): array
    {
        if (null === $book->getId()) {
            return [];
        }
        $buildings = [];
        $units = [];
        foreach ($this->repositories->of(Organisation::class)->findBy(['bookId' => $book->getId()]) as $organisation) {
            foreach ($this->repositories->of(Building::class)->findBy(['organisation' => $organisation]) as $building) {
                $buildings[(string) $building->getId()] = $building->getName();
            }
            foreach ($this->repositories->of(Unit::class)->findBy(['organisation' => $organisation, 'building' => null]) as $unit) {
                $units[(string) $unit->getId()] = $unit->getName();
            }
        }
        asort($buildings, \SORT_NATURAL | \SORT_FLAG_CASE);
        asort($units, \SORT_NATURAL | \SORT_FLAG_CASE);

        return array_filter([self::AXIS => $buildings, UnitDimensionLabeler::AXIS => $units]);
    }
}
