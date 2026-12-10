<?php

declare(strict_types=1);

namespace Artman\Instagram;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Instagram integration for artman/social-publishing-bundle: a checkbox in the entity form,
 * OAuth connection of a professional account, publishing a post or a carousel.
 *
 *     # config/packages/instagram.yaml
 *     instagram:
 *         app_id: '%env(INSTAGRAM_APP_ID)%'
 *         app_secret: '%env(INSTAGRAM_APP_SECRET)%'
 */
final class InstagramBundle extends AbstractBundle
{
    protected string $extensionAlias = 'instagram';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('app_id')->defaultValue('')->info('Instagram app ID (Meta for Developers → Instagram API with Instagram Login)')->end()
                ->scalarNode('app_secret')->defaultValue('')->end()
                ->scalarNode('graph_version')->defaultValue('v24.0')->end()
            ->end();
    }

    /**
     * @param array{app_id: string, app_secret: string, graph_version: string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('instagram.app_id', $config['app_id'])
            ->set('instagram.app_secret', $config['app_secret'])
            ->set('instagram.graph_version', $config['graph_version']);

        $container->import('../config/services.php');
    }
}
