<?php

declare(strict_types=1);

namespace Artman\BulkImport;

use Artman\BulkImport\Target\ImportedDraftInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Bulk photo import into drafts through a JSON-RPC 2.0 gateway and a queue.
 *
 *     # config/packages/bulk_import.yaml
 *     bulk_import:
 *         draft_class: App\Entity\Project          # implements ImportedDraftInterface
 *         directory: '%env(resolve:IMPORT_DIR)%'   # the photo collection (read-only)
 *         rpc_token: '%env(IMPORT_RPC_TOKEN)%'     # Bearer token; empty — the gateway is closed
 *         transport: import                        # Messenger transport of the import worker
 *
 *     # config/routes/bulk_import.yaml
 *     bulk_import:
 *         resource: '@BulkImportBundle/config/routes.php'
 *         prefix: /api                             # → POST /api/rpc
 *
 * The application implements ImportTargetInterface (how a draft with photos is created).
 */
final class BulkImportBundle extends AbstractBundle
{
    protected string $extensionAlias = 'bulk_import';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('draft_class')
                    ->info('Doctrine entity implementing '.ImportedDraftInterface::class)
                    ->isRequired()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('directory')
                    ->info('Directory with the photo collection; requests refer to files relative to it')
                    ->isRequired()
                ->end()
                ->scalarNode('rpc_token')
                    ->info('Bearer token of the JSON-RPC gateway (openssl rand -hex 32); empty closes the gateway')
                    ->defaultValue('')
                ->end()
                ->scalarNode('transport')
                    ->info('Messenger transport of ImportWork; null — route it with framework.messenger.routing')
                    ->defaultNull()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $draftClass = null;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $draftClass = $config['draft_class'] ?? $draftClass;
        }

        $doctrine = [
            'mappings' => [
                'BulkImportBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Entity',
                    'prefix' => __NAMESPACE__.'\Entity',
                ],
            ],
        ];
        if (\is_string($draftClass)) {
            $doctrine['resolve_target_entities'] = [ImportedDraftInterface::class => $draftClass];
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => $doctrine]);
    }

    /**
     * @param array{draft_class: string, directory: string, rpc_token: string, transport: ?string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('bulk_import.directory', $config['directory'])
            ->set('bulk_import.rpc_token', $config['rpc_token'])
            ->set('bulk_import.transport', $config['transport']);

        $container->import('../config/services.php');
    }
}
