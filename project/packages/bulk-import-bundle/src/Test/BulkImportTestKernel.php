<?php

declare(strict_types=1);

namespace Artman\BulkImport\Test;

use Artman\BulkImport\BulkImportBundle;
use Artman\BulkImport\Repository\WorkImportRepositoryInterface;
use Artman\BulkImport\Target\ImportTargetInterface;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A minimal application for kernel tests of the bundle: no database (in-memory repository), a fake target,
 * the import transport in memory, the gateway at POST /api/rpc with token "test-token".
 */
final class BulkImportTestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string TOKEN = 'test-token';

    public function __construct(
        private readonly string $collectionDir,
    ) {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new BulkImportBundle();
    }

    /** A temporary directory: in debug Symfony writes config/reference.php into the project directory. */
    public function getProjectDir(): string
    {
        return sys_get_temp_dir().'/artman-bulk-import-tests/'.md5((string) new \ReflectionClass(Kernel::class)->getFileName().$this->collectionDir);
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/cache';
    }

    public function getLogDir(): string
    {
        return $this->getProjectDir().'/log';
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'test' => true,
            'secret' => 'test',
            'http_method_override' => false,
            'messenger' => ['transports' => ['import' => 'in-memory://']],
            'translator' => ['default_path' => '%kernel.project_dir%/translations'],
            'validation' => true,
        ]);
        $container->loadFromExtension('doctrine', [
            'dbal' => ['url' => 'pgsql://test:test@127.0.0.1:5432/test', 'server_version' => '17'],
            'orm' => ['mappings' => [
                'TestDraft' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__, 'prefix' => __NAMESPACE__],
            ]],
        ]);
        $container->loadFromExtension('bulk_import', [
            'draft_class' => TestDraft::class,
            'directory' => $this->collectionDir,
            'rpc_token' => self::TOKEN,
            'transport' => 'import',
        ]);

        // Quiet test output (the default logger writes to stderr).
        $container->register('logger', NullLogger::class);
        $container->register(InMemoryWorkImportRepository::class)->setPublic(true);
        $container->setAlias(WorkImportRepositoryInterface::class, InMemoryWorkImportRepository::class)->setPublic(true);
        $container->register(FakeImportTarget::class)->setPublic(true);
        $container->setAlias(ImportTargetInterface::class, FakeImportTarget::class)->setPublic(true);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@BulkImportBundle/config/routes.php')->prefix('/api');
    }
}
