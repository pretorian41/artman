<?php

declare(strict_types=1);

namespace Artman\ContentPages;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Editable content pages: title, lead, rich text body and SEO per locale, addressed by key.
 *
 *     # config/packages/content_pages.yaml
 *     content_pages:
 *         locales: [uk, en]          # form tabs; the first is the default
 *         fallback_locale: uk        # title/lead/body shown when a locale has none (SEO texts never fall back)
 *
 * Templates: page('about') → PageView; forms: PageType / RichTextType with @ContentPages/form/theme.html.twig;
 * the TipTap editor is the Stimulus controller at @artman/content-pages/controllers/rich_text_controller.js.
 */
final class ContentPagesBundle extends AbstractBundle
{
    protected string $extensionAlias = 'content_pages';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('locales')
                    ->info('Locales a page is edited in; the first is the default')
                    ->scalarPrototype()->end()
                    ->requiresAtLeastOneElement()
                    ->isRequired()
                ->end()
                ->scalarNode('fallback_locale')
                    ->info('Locale whose title/lead/body fill the gaps of another locale; null — no fallback')
                    ->defaultNull()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', ['orm' => ['mappings' => [
            'ContentPagesBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => __NAMESPACE__.'\Entity',
            ],
        ]]]);

        if ($builder->hasExtension('twig')) {
            $builder->prependExtensionConfig('twig', ['form_themes' => ['@ContentPages/form/theme.html.twig']]);
        }

        // The editor controller is served by AssetMapper under a stable logical path.
        if ($builder->hasExtension('framework') && interface_exists(\Symfony\Component\AssetMapper\AssetMapperInterface::class)) {
            $builder->prependExtensionConfig('framework', ['asset_mapper' => ['paths' => [
                \dirname(__DIR__).'/assets' => '@artman/content-pages',
            ]]]);
        }
    }

    /**
     * @param array{locales: list<string>, fallback_locale: ?string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('content_pages.locales', $config['locales'])
            ->set('content_pages.fallback_locale', $config['fallback_locale']);

        $container->import('../config/services.php');
    }
}
