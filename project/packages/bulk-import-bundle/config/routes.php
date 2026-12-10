<?php

declare(strict_types=1);

use Artman\BulkImport\Rpc\JsonRpcController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// The JSON-RPC gateway; the application chooses the prefix when importing this file (e.g. /api → POST /api/rpc).
return static function (RoutingConfigurator $routes): void {
    $routes->add('bulk_import_rpc', '/rpc')
        ->controller(JsonRpcController::class)
        ->methods(['POST'])
        ->format('json');
};
