<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Artman\BulkImport\Rpc\JsonRpcController;
use Artman\BulkImport\Service\ImportDirectory;
use Artman\BulkImport\Service\WorkImportService;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->load('Artman\\BulkImport\\', '../src/')
        ->exclude([
            '../src/BulkImportBundle.php',
            '../src/Text.php',
            '../src/Entity/',
            '../src/Enum/',
            '../src/Date/{DetectedDate,WorkDatePrecision,WorkDateSource}.php',
            '../src/Message/ImportWork.php',
            '../src/Rpc/RpcError.php',
            '../src/Service/{InvalidImportRequestException,WorkImportRequest}.php',
            '../src/Target/',
            '../src/Test/',
        ]);

    $services->set(ImportDirectory::class)->arg('$root', param('bulk_import.directory'));
    $services->set(WorkImportService::class)->arg('$transport', param('bulk_import.transport'));
    $services->set(JsonRpcController::class)
        ->arg('$token', param('bulk_import.rpc_token'))
        ->tag('controller.service_arguments')
        ->public();
};
