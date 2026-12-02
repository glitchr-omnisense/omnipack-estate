<?php

namespace Tests\Base\Estate\Ledger;

use Base\Estate\Entity\Building;
use Base\Estate\Entity\Organisation;
use Base\Estate\Entity\Unit;
use Base\Estate\Ledger\BuildingDimensionLabeler;
use Base\Ledger\Dimension\DimensionChoicesInterface;
use Base\Ledger\Entity\Book;
use PHPUnit\Framework\TestCase;
use Tests\Base\Estate\InMemoryPersistence;

/**
 * The bank review's "building" axis: the buildings of the organisation whose book it is, by name, and its homes
 * that are in no building on the "unit" axis; another organisation's never.
 */
final class BuildingDimensionLabelerTest extends TestCase
{
    public function testTheChoicesOfABook(): void
    {
        if (!interface_exists(DimensionChoicesInterface::class)) {
            self::markTestSkipped('An omnipack/ledger offering dimensions in the bank review is needed.');
        }
        $id = static function (object $entity, int $id): object {
            (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);

            return $entity;
        };
        $sci = $id((new Organisation('SCI Exemple'))->setBookId(7), 1);
        $other = $id((new Organisation('SCI Voisine'))->setBookId(8), 2);
        $lilas = $id(new Building($sci, 'Rue des Lilas'), 3);
        $quai = $id(new Building($sci, 'Quai'), 4);
        $records = [
            Organisation::class => [$sci, $other],
            Building::class => [$lilas, $quai, $id(new Building($other, 'Ailleurs'), 5)],
            Unit::class => [$id((new Unit($sci, 'Appartement 1'))->setBuilding($lilas), 11), $id(new Unit($sci, 'Maison'), 12), $id(new Unit($other, 'Studio'), 13)],
        ];
        $labeler = new BuildingDimensionLabeler(new InMemoryPersistence($records));
        $book = $id(new Book('SCI Exemple'), 7);

        self::assertSame(['building' => ['4' => 'Quai', '3' => 'Rue des Lilas'], 'unit' => ['12' => 'Maison']], $labeler->choices($book));
        self::assertSame([], $labeler->choices(new Book('Nouveau livre')), 'a book not saved yet');
        self::assertTrue($labeler->supports('building'));
        self::assertFalse($labeler->supports('unit'), 'the units are named by UnitDimensionLabeler');
        self::assertSame(['3' => 'Rue des Lilas'], $labeler->labels('building', ['3', 'x']));
    }
}
