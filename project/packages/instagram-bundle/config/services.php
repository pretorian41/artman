<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Artman\Instagram\Form\InstagramOptionsType;
use Artman\Instagram\InstagramConfig;
use Artman\Instagram\InstagramIntegration;
use Artman\Instagram\InstagramOAuthProvider;
use Artman\Instagram\InstagramPublisher;
use Artman\Instagram\MetaApiErrorParser;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Integration\SocialIntegrationInterface;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->private();

    $services->set('instagram.config', InstagramConfig::class)
        ->args([param('instagram.app_id'), param('instagram.app_secret'), param('instagram.graph_version')]);

    $services->set('instagram.api_client', ApiClient::class)
        ->args([service('social_publishing.http_client'), 'Instagram', inline_service(MetaApiErrorParser::class)]);

    $services->set('instagram.oauth', InstagramOAuthProvider::class)
        ->args([service('instagram.config'), service('instagram.api_client')]);

    $services->set('instagram.publisher', InstagramPublisher::class)
        ->args([service('instagram.config'), service('instagram.api_client'), service('clock')]);

    $services->set(InstagramIntegration::class)
        ->args([service('instagram.oauth'), service('instagram.publisher')])
        ->tag(SocialIntegrationInterface::TAG);

    $services->set(InstagramOptionsType::class)->tag('form.type');
};
