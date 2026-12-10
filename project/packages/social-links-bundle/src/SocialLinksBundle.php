<?php

declare(strict_types=1);

namespace Artman\SocialLinks;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Ordered profile links of the site owner (Instagram, Behance, a personal site…) with brand icons.
 *
 * Templates: social_links() → list of SocialLinkView (visible only, in order), social_icon(link) → inline SVG.
 * Unrelated to publishing to social networks (artman/social-publishing-bundle): these are just links.
 */
final class SocialLinksBundle extends AbstractBundle
{
    protected string $extensionAlias = 'social_links';

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', ['orm' => ['mappings' => [
            'SocialLinksBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => __NAMESPACE__.'\Entity',
            ],
        ]]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');
    }
}
