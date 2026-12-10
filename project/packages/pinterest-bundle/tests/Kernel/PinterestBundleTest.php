<?php

declare(strict_types=1);

namespace Artman\Pinterest\Tests\Kernel;

use Artman\Pinterest\PinterestBundle;
use Artman\Pinterest\PinterestIntegration;
use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Form\SocialChannelsType;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Security\TokenCipherInterface;
use Artman\SocialPublishing\Test\FakeHttpApi;
use Artman\SocialPublishing\Test\InMemory\InMemoryAccountRepository;
use Artman\SocialPublishing\Test\IntegrationTestKernel;
use Artman\SocialPublishing\Test\Subject\TestSubject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Bundle plugged into the kernel: integration in the registry, checkbox and form fields, boards from the account API.
 */
final class PinterestBundleTest extends TestCase
{
    private const string BOARDS_URL = '/v5/boards';

    private IntegrationTestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new IntegrationTestKernel([new PinterestBundle()], ['pinterest' => ['app_id' => 'app-id', 'app_secret' => 'app-secret']]);
        $this->kernel->boot();
    }

    public function testIntegrationIsRegistered(): void
    {
        $registry = $this->service(IntegrationRegistry::class);
        self::assertInstanceOf(PinterestIntegration::class, $registry->get('pinterest'));
        self::assertTrue($registry->get('pinterest')->oauth()->isConfigured());
    }

    public function testFormListsBoardsOfConnectedAccount(): void
    {
        $cipher = $this->service(TokenCipherInterface::class);
        $account = new SocialAccount('pinterest', 'artist', 'artist');
        $account->storeTokens($cipher->encrypt('PIN-TOKEN'), null);
        $this->service(InMemoryAccountRepository::class)->save($account);

        $http = $this->kernel->getContainer()->get('test.http_client');
        self::assertInstanceOf(MockHttpClient::class, $http);
        new FakeHttpApi($http)->on('GET', self::BOARDS_URL, ['items' => [['id' => '555', 'name' => 'Живопис']]]);

        $forms = $this->kernel->getContainer()->get('test.form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $forms);
        $options = $forms->create(SocialChannelsType::class, null, ['subject' => new TestSubject()])->get('pinterest')->get('options');

        foreach (['board', 'images', 'title', 'description'] as $field) {
            self::assertTrue($options->has($field), $field);
        }
        $choices = $options->get('board')->getConfig()->getOption('choices');
        self::assertSame(['555::Живопис'], $choices);
    }

    public function testSavedBoardStaysSelectableWhenAccountIsNotConnected(): void
    {
        $forms = $this->kernel->getContainer()->get('test.form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $forms);

        $form = $forms->create(SocialChannelsType::class, null, ['subject' => new TestSubject()]);
        $options = $form->get('pinterest')->get('options');
        $options->setData(['board' => '777::Старa дошка']);

        self::assertSame(['777::Старa дошка'], $options->get('board')->getConfig()->getOption('choices'));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = $this->kernel->getContainer()->get('test.service_container')->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
