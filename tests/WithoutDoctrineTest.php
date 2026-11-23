<?php

namespace Tests\Base\Estate;

use Base\Database\Repository\Repositories;
use Base\Estate\Entity\Buyer;
use Base\Estate\EstateBundle;
use Base\Testing\PackageKernel;
use Base\Testing\WithoutPackages;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * omnipack/estate 2.2 requires no Doctrine package: Doctrine's namespaces made absent from the process
 * (Base\Testing\WithoutPackages), the bundle on the core alone and omnibridge/eloquent on SQLite
 * (Base\Testing\PackageKernel). Its entities are discovered, omnibridge:schema:create makes their tables, a buyer
 * is written and read back through its repository.
 */
final class WithoutDoctrineTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheEstateRunsWithoutDoctrine(): void
    {
        if (!class_exists(PackageKernel::class) || !class_exists('Omnibridge\\Eloquent\\Omnibase\\EloquentPersistence') || !\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Needs omnisense/omnibase 7.2, omnibridge/eloquent and pdo_sqlite.');
        }
        ini_set('memory_limit', '1G');
        // Doctrine, and the suggested packages (omnipack/ledger, omnipack/drive, omnisense/omnisign, omnisense/omnitrade).
        WithoutPackages::install([...WithoutPackages::DOCTRINE, 'Base\\Ledger\\', 'Base\\Drive\\', 'Omnisign\\', 'Omnitrade\\']);
        self::assertFalse(class_exists(\Doctrine\ORM\EntityManager::class));

        $kernel = new PackageKernel([\Base\Admin\AdminBundle::class, ...(class_exists(\Omnistate\Bridge\Symfony\OmnistateBundle::class) ? [\Omnistate\Bridge\Symfony\OmnistateBundle::class] : []), EstateBundle::class], ['framework' => ['http_client' => true]], name: 'estate-without-doctrine');
        $kernel->clean();
        ob_start(); // omnibase's cache warmers say what they warm
        try {
            $kernel->createSchema();
        } finally {
            ob_end_clean();
        }
        $container = $kernel->getContainer();
        self::assertSame('eloquent', $container->getParameter('base.persistence'));

        $pdo = $container->get('omnibridge.eloquent.connection')->getPdo();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['estate_buyer', 'estate_offer', 'estate_document'] as $table) {
            self::assertContains($table, $tables, $table.' made by omnibridge:schema:create');
        }

        $unitOfWork = $container->get(\Base\Contract\UnitOfWork::class);
        $unitOfWork->persist(new Buyer('Without Doctrine'));
        $unitOfWork->flush();
        $unitOfWork->clear();
        self::assertSame('Without Doctrine', $container->get(Repositories::class)->of(Buyer::class)->findOneBy(['name' => 'Without Doctrine'])?->getName());

        self::assertSame([], array_values(array_filter(get_declared_classes(), static fn (string $class): bool => str_starts_with($class, 'Doctrine\\ORM\\') || str_starts_with($class, 'Symfony\\Bridge\\Doctrine\\'))));
        $kernel->shutdown();
        $kernel->clean();
    }
}
