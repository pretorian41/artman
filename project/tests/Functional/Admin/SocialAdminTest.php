<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Catalog\Entity\Project;
use App\Domain\User\Entity\AdminUser;
use App\Tests\Support\FixturesTrait;
use App\Tests\Support\SocialTestTrait;
use App\Tests\Support\Urls;
use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Entity\SocialChannel;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Text;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

final class SocialAdminTest extends WebTestCase
{
    use FixturesTrait;
    use SocialTestTrait;

    private const string ACCOUNTS_URL = '/admin/social-account/overview';
    private const string ACCOUNT_CONNECT_URL = '/admin/social-account/%s/connect';
    private const string ACCOUNT_DISCONNECT_URL = '/admin/social-account/%s/disconnect';
    private const string ACCOUNT_CALLBACK_URL = '/admin/social-account/%s/callback';
    private const string PUBLICATIONS_URL = '/admin/publication';
    private const string PUBLICATION_DETAIL_URL = '/admin/publication/%s';
    private const string PUBLICATION_CANCEL_URL = '/admin/publication/%s/cancel';
    private const string PUBLICATION_RETRY_URL = '/admin/publication/%s/retry';
    private const string PROJECT_EDIT_URL = '/admin/project/%s/edit';

    // External Pinterest API: authorization page and endpoints matched by the fake HTTP API.
    private const string PINTEREST_AUTHORIZE_URL = 'https://www.pinterest.com/oauth/?';
    private const string PINTEREST_TOKEN_ENDPOINT = '/oauth/token';
    private const string PINTEREST_USER_ACCOUNT_ENDPOINT = '/user_account';
    private const string PINTEREST_BOARDS_ENDPOINT = '/boards';

    private KernelBrowser $client;
    private Project $project;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One container for the whole test: FakeHttpApi configures the MockHttpClient of this very container.
        $this->client->disableReboot();
        $fixtures = self::loadOrm(['User/admin.yaml', 'Catalog/public.yaml']);
        $project = $fixtures['p_featured'];
        \assert($project instanceof Project);
        $this->project = $project;

        $admin = self::getFixturesEntityManager()->getRepository(AdminUser::class)->findOneBy(['email' => 'admin@test.local']);
        \assert(null !== $admin);
        $this->client->loginUser($admin);
    }

    public function testAccountsPageHasCardPerInstalledIntegration(): void
    {
        self::connectAccount('instagram');

        $this->client->request('GET', self::ACCOUNTS_URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.ya-social-accounts', '@artist');
        self::assertSelectorTextContains('.ya-social-accounts', \sprintf(self::ACCOUNT_CALLBACK_URL, 'pinterest'));
        self::assertSelectorExists(\sprintf('form[action$="%s"]', \sprintf(self::ACCOUNT_DISCONNECT_URL, 'instagram')));
        self::assertSelectorExists(\sprintf('form[action$="%s"]', \sprintf(self::ACCOUNT_CONNECT_URL, 'pinterest')));
    }

    public function testOAuthFlowConnectsAccount(): void
    {
        $crawler = $this->client->request('GET', self::ACCOUNTS_URL);
        $this->client->submit($crawler->filter(\sprintf('form[action$="%s"]', \sprintf(self::ACCOUNT_CONNECT_URL, 'pinterest')))->form());

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::PINTEREST_AUTHORIZE_URL, $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertSame('test-pin-app', $query['client_id']);
        self::assertIsString($query['redirect_uri']);
        self::assertStringEndsWith(\sprintf(self::ACCOUNT_CALLBACK_URL, 'pinterest'), $query['redirect_uri']);

        self::fakeSocialApi()
            ->on('POST', self::PINTEREST_TOKEN_ENDPOINT, ['access_token' => 'A', 'refresh_token' => 'R', 'expires_in' => 2_592_000])
            ->on('GET', self::PINTEREST_USER_ACCOUNT_ENDPOINT, ['username' => 'yana_pins']);

        $this->client->request('GET', \sprintf(self::ACCOUNT_CALLBACK_URL, 'pinterest'), ['code' => 'CODE', 'state' => $query['state']]);

        self::assertResponseRedirects(self::ACCOUNTS_URL);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', '@yana_pins');
    }

    public function testCallbackWithForeignStateIsRejected(): void
    {
        $this->client->request('GET', \sprintf(self::ACCOUNT_CALLBACK_URL, 'instagram'), ['code' => 'CODE', 'state' => 'forged']);

        self::assertResponseRedirects(self::ACCOUNTS_URL);
        self::assertSame([], self::getFixturesEntityManager()->getRepository(SocialAccount::class)->findAll());
    }

    public function testUnknownIntegrationIsNotFound(): void
    {
        $this->client->request('GET', \sprintf(self::ACCOUNT_CALLBACK_URL, 'tiktok'), ['code' => 'CODE', 'state' => 'x']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testDisconnect(): void
    {
        self::connectAccount('instagram');
        $crawler = $this->client->request('GET', self::ACCOUNTS_URL);

        $this->client->submit($crawler->filter(\sprintf('form[action$="%s"]', \sprintf(self::ACCOUNT_DISCONNECT_URL, 'instagram')))->form());

        self::assertResponseRedirects(self::ACCOUNTS_URL);
        self::assertSame([], self::getFixturesEntityManager()->getRepository(SocialAccount::class)->findAll());
    }

    public function testProjectFormHasCheckboxPerIntegration(): void
    {
        self::connectAccount('instagram');

        $this->client->request('GET', $this->editUrl());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[type="checkbox"][name="Project[socialChannels][instagram][enabled]"]');
        self::assertSelectorExists('input[type="checkbox"][name="Project[socialChannels][pinterest][enabled]"]');
        self::assertSelectorExists('textarea[name="Project[socialChannels][instagram][options][caption]"][placeholder^="Рекомендована"]');
        self::assertSelectorTextContains('[data-social-channel="instagram"]', '@artist');
        self::assertSelectorTextContains('[data-social-channel="pinterest"]', 'Акаунт не підключено');
    }

    public function testCheckingInstagramSchedulesPublicationOnSave(): void
    {
        self::connectAccount('instagram');
        self::resetQueues();

        $this->client->request('GET', $this->editUrl());
        $this->client->submitForm('Зберегти', [
            'Project[socialChannels][instagram][enabled]' => '1',
            'Project[socialChannels][instagram][options][hashtags]' => 'акрил, живопис',
            'Project[socialChannels][scheduledAt]' => '2030-01-15T10:30',
        ]);

        self::assertResponseRedirects();
        $publication = self::getFixturesEntityManager()->getRepository(Publication::class)->findOneBy([]);
        self::assertNotNull($publication);
        self::assertSame('instagram', $publication->getPlatform());
        self::assertSame(PublicationStatus::Scheduled, $publication->getStatus());
        self::assertCount(2, $publication->getImageIds(), 'Nothing selected: all suitable photos');
        self::assertSame("Рекомендована\n\n#акрил #живопис", $publication->getPayload()['caption']);
        // datetime-local is interpreted in Kyiv time.
        self::assertSame('2030-01-15T08:30:00+00:00', $publication->getScheduledAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame([], self::queued('instagram'), 'Scheduled publication waits for the scheduler');

        $channel = self::getFixturesEntityManager()->getRepository(SocialChannel::class)->findOneBy(['platform' => 'instagram']);
        self::assertNotNull($channel);
        self::assertTrue($channel->isEnabled());

        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'нових публікацій — 1');

        // The form shows the state: the checkbox is ticked, the publication is in the channel table.
        $this->client->request('GET', $this->editUrl());
        self::assertSelectorExists('input[name="Project[socialChannels][instagram][enabled]"][checked]');
        self::assertSelectorTextContains('[data-social-channel="instagram"] .social-publications', 'Заплановано');
    }

    public function testPlatformRuleViolationIsShownNextToChannelAndNothingIsSaved(): void
    {
        self::connectAccount('pinterest');
        self::fakeSocialApi()->on('GET', self::PINTEREST_BOARDS_ENDPOINT, ['items' => [['id' => '555', 'name' => 'Живопис']]]);

        $this->client->request('GET', $this->editUrl());
        self::assertSelectorExists('select[name="Project[socialChannels][pinterest][options][board]"] option[value="555::Живопис"]');

        $this->client->submitForm('Зберегти', [
            'Project[title]' => 'Змінена назва',
            'Project[socialChannels][pinterest][enabled]' => '1',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-social-channel="pinterest"] .alert-danger', 'Оберіть дошку Pinterest');
        self::assertSame([], self::getFixturesEntityManager()->getRepository(Publication::class)->findAll());
        self::getFixturesEntityManager()->clear();
        self::assertSame('Рекомендована', self::getFixturesEntityManager()->find(Project::class, $this->project->getId())?->getTitle(), 'The work is not saved either');
    }

    public function testEnablingWithoutConnectedAccountIsRejected(): void
    {
        $crawler = $this->client->request('GET', $this->editUrl());
        $checkbox = $crawler->filter('input[name="Project[socialChannels][instagram][enabled]"]');
        self::assertSame('disabled', $checkbox->attr('disabled'), 'Without an account the checkbox is disabled');

        // The request can be forged, so the server checks it.
        $node = $checkbox->getNode(0);
        \assert($node instanceof \DOMElement);
        $node->removeAttribute('disabled');
        $form = $crawler->selectButton('Зберегти')->form();
        $field = $form['Project[socialChannels][instagram][enabled]'];
        \assert($field instanceof ChoiceFormField);
        $field->tick();
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-social-channel="instagram"] .alert-danger', 'Акаунт Instagram не підключено');
    }

    public function testRetryAndCancelFromPublicationsList(): void
    {
        self::connectAccount('pinterest');
        $em = self::getFixturesEntityManager();
        $project = $em->find(Project::class, $this->project->getId());
        \assert(null !== $project);
        [$first, $second] = array_map(static fn ($i): string => $i->getId()->toRfc4122(), $project->getImages());

        $failed = new Publication($project, 'pinterest', new PublicationDraft($first, [$first], ['title' => 'T']));
        $failed->startProcessing();
        $failed->failAttempt(Text::social('api.response', ['platform' => 'Pinterest', 'message' => 'Invalid board']), retryable: false);
        $scheduled = new Publication($project, 'pinterest', new PublicationDraft($second, [$second], ['title' => 'T2']), new \DateTimeImmutable('+1 day'));
        $em->persist($failed);
        $em->persist($scheduled);
        $em->flush();

        $crawler = $this->client->request('GET', self::PUBLICATIONS_URL);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Pinterest API: Invalid board');

        $this->client->submit($crawler->filter(\sprintf('form[action*="%s"]', \sprintf(self::PUBLICATION_CANCEL_URL, $scheduled->getId())))->form());
        // Last: the in-memory transport is reset at the start of every subsequent request.
        $this->client->submit($crawler->filter(\sprintf('form[action*="%s"]', \sprintf(self::PUBLICATION_RETRY_URL, $failed->getId())))->form());

        $em->clear();
        self::assertSame(PublicationStatus::Pending, $em->find(Publication::class, $failed->getId())?->getStatus());
        self::assertSame(PublicationStatus::Cancelled, $em->find(Publication::class, $scheduled->getId())?->getStatus());
        self::assertCount(1, self::queued('pinterest'));
    }

    public function testPublicationDetailShowsContent(): void
    {
        $em = self::getFixturesEntityManager();
        $project = $em->find(Project::class, $this->project->getId());
        \assert(null !== $project);
        $id = $project->getImages()[0]->getId()->toRfc4122();
        $publication = new Publication($project, 'instagram', new PublicationDraft('', [$id], ['caption' => 'Підпис поста']));
        $em->persist($publication);
        $em->flush();

        $this->client->request('GET', \sprintf(self::PUBLICATION_DETAIL_URL, $publication->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Підпис поста');
        self::assertSelectorTextContains('body', 'Instagram');
    }

    public function testDashboardShowsPublicationStats(): void
    {
        $this->client->request('GET', Urls::ADMIN_DASHBOARD_URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Публікації в соцмережах');
    }

    private function editUrl(): string
    {
        return \sprintf(self::PROJECT_EDIT_URL, $this->project->getId());
    }
}
