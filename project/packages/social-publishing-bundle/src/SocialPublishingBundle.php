<?php

declare(strict_types=1);

namespace Artman\SocialPublishing;

use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Social media publishing core: channels, publications, queue, retries, duplicate protection,
 * OAuth accounts. Specific platforms are separate bundles implementing SocialIntegrationInterface.
 *
 *     # config/packages/social_publishing.yaml
 *     social_publishing:
 *         subject_class: App\Entity\Project        # implements PublishableSubjectInterface
 *         token_key: '%env(SOCIAL_TOKEN_KEY)%'     # openssl rand -base64 32
 *         transport_pattern: 'social_%s'           # queue per platform: social_instagram, social_pinterest
 *         timezone: Europe/Kyiv                    # zone of the publication date field (default: PHP default)
 */
final class SocialPublishingBundle extends AbstractBundle
{
    protected string $extensionAlias = 'social_publishing';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('subject_class')
                    ->info('Doctrine entity implementing '.PublishableSubjectInterface::class)
                    ->isRequired()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('token_key')
                    ->info('Base64-encoded 32-byte key for encrypting OAuth tokens (openssl rand -base64 32)')
                    ->isRequired()
                ->end()
                ->scalarNode('transport_pattern')
                    ->info('sprintf pattern of the Messenger transport per integration, e.g. "social_%s". Null: route PublishPublication with framework.messenger.routing')
                    ->defaultNull()
                ->end()
                ->scalarNode('timezone')
                    ->info('Time zone in which users enter and see publication dates (e.g. "Europe/Kyiv"). Null: PHP default (date.timezone)')
                    ->defaultNull()
                ->end()
                ->scalarNode('http_client')
                    ->info('HTTP client service used by integrations (tests replace it with MockHttpClient)')
                    ->defaultValue('http_client')
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $subjectClass = null;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $subjectClass = $config['subject_class'] ?? $subjectClass;
        }

        $doctrine = [
            'mappings' => [
                'SocialPublishingBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Entity',
                    'prefix' => __NAMESPACE__.'\Entity',
                ],
            ],
        ];
        if (\is_string($subjectClass)) {
            $doctrine['resolve_target_entities'] = [PublishableSubjectInterface::class => $subjectClass];
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => $doctrine]);
    }

    /**
     * @param array{subject_class: string, token_key: string, transport_pattern: ?string, timezone: ?string, http_client: string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('social_publishing.token_key', $config['token_key'])
            ->set('social_publishing.transport_pattern', $config['transport_pattern'])
            ->set('social_publishing.timezone', $config['timezone'] ?? date_default_timezone_get());

        $container->import('../config/services.php');

        $container->services()->alias('social_publishing.http_client', $config['http_client']);
    }
}
