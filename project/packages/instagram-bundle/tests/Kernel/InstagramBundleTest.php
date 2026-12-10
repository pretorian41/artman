<?php

declare(strict_types=1);

namespace Artman\Instagram\Tests\Kernel;

use Artman\Instagram\InstagramBundle;
use Artman\Instagram\InstagramIntegration;
use Artman\SocialPublishing\Form\SocialChannelsType;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Test\IntegrationTestKernel;
use Artman\SocialPublishing\Test\Subject\TestSubject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Bundle plugged into the kernel: the integration in the registry, its checkbox and form fields, translations.
 */
final class InstagramBundleTest extends TestCase
{
    private const string REDIRECT_URI = 'https://site.test/cb';

    private IntegrationTestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new IntegrationTestKernel([new InstagramBundle()], ['instagram' => ['app_id' => 'app-id', 'app_secret' => 'app-secret']]);
        $this->kernel->boot();
    }

    public function testIntegrationIsRegisteredWithConfiguredOAuth(): void
    {
        $registry = $this->kernel->getContainer()->get('test.service_container')->get(IntegrationRegistry::class);
        self::assertInstanceOf(IntegrationRegistry::class, $registry);

        $integration = $registry->get('instagram');
        self::assertInstanceOf(InstagramIntegration::class, $integration);
        self::assertTrue($integration->oauth()->isConfigured());
        self::assertStringContainsString('client_id=app-id', $integration->oauth()->authorizationUrl('s', self::REDIRECT_URI));
    }

    public function testAddsCheckboxAndFieldsToChannelsForm(): void
    {
        $forms = $this->kernel->getContainer()->get('test.form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $forms);

        $channel = $forms->create(SocialChannelsType::class, null, ['subject' => new TestSubject()])->get('instagram');

        self::assertTrue($channel->has('enabled'));
        foreach (['images', 'cover', 'caption', 'hashtags'] as $field) {
            self::assertTrue($channel->get('options')->has($field), $field);
        }
    }

    public function testShipsTranslations(): void
    {
        $translator = $this->kernel->getContainer()->get('test.service_container')->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        self::assertSame('Хештеги', $translator->trans('form.hashtags', [], 'instagram', 'uk'));
        self::assertSame('Hashtags', $translator->trans('form.hashtags', [], 'instagram', 'en'));
    }
}
