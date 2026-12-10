<?php

declare(strict_types=1);

namespace Artman\Pinterest;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Pinterest integration for artman/social-publishing-bundle: a checkbox in the entity form,
 * OAuth connection, a Pin per selected photo, updating Pins after the entity changes.
 *
 *     # config/packages/pinterest.yaml
 *     pinterest:
 *         app_id: '%env(PINTEREST_APP_ID)%'
 *         app_secret: '%env(PINTEREST_APP_SECRET)%'
 *         api_base: '%env(PINTEREST_API_BASE)%'   # sandbox for Trial access
 */
final class PinterestBundle extends AbstractBundle
{
    protected string $extensionAlias = 'pinterest';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('app_id')->defaultValue('')->end()
                ->scalarNode('app_secret')->defaultValue('')->end()
                ->scalarNode('api_base')
                    ->info('https://api.pinterest.com/v5; with Trial access — https://api-sandbox.pinterest.com/v5')
                    ->defaultValue('https://api.pinterest.com/v5')
                ->end()
            ->end();
    }

    /**
     * @param array{app_id: string, app_secret: string, api_base: string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('pinterest.app_id', $config['app_id'])
            ->set('pinterest.app_secret', $config['app_secret'])
            ->set('pinterest.api_base', $config['api_base']);

        $container->import('../config/services.php');
    }
}
