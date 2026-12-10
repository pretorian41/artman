<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Enum\ProjectStatus;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use App\Domain\User\Entity\AdminUser;
use App\Presentation\Admin\DashboardController;
use App\Presentation\Admin\ProjectCrudController;
use App\Tests\Support\FixturesTrait;
use App\Tests\Support\MediaStorageTrait;
use App\Tests\Support\Urls;
use EasyCorp\Bundle\EasyAdminBundle\Test\AbstractCrudTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * @extends AbstractCrudTestCase<ProjectCrudController>
 */
final class ProjectAdminTest extends AbstractCrudTestCase
{
    use FixturesTrait;
    use MediaStorageTrait;

    private const string PROJECT_PUBLISH_URL = '/admin/project/%s/publish';
    private const string PROJECT_DRAFT_URL = '/admin/project/%s/draft';
    private const string PROJECT_GALLERY_URL = '/admin/project/%s/gallery';
    private const string PROJECT_GALLERY_REORDER_URL = '/admin/project/%s/gallery/reorder';
    private const string PROJECT_IMAGE_ITEM_URL = '/admin/project-image/%s/gallery-item';
    private const array JSON = ['HTTP_ACCEPT' => 'application/json'];

    /** @var array<string, object> */
    private array $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = self::loadOrm(['User/admin.yaml', 'Catalog/catalog.yaml']);

        $admin = self::getFixturesEntityManager()->getRepository(AdminUser::class)->findOneBy(['email' => 'admin@test.local']);
        \assert(null !== $admin);
        $this->client->loginUser($admin);
    }

    protected function tearDown(): void
    {
        $this->purgeTestMedia();
        parent::tearDown();
    }

    protected function getControllerFqcn(): string
    {
        return ProjectCrudController::class;
    }

    protected function getDashboardFqcn(): string
    {
        return DashboardController::class;
    }

    public function testDashboardShowsStatistics(): void
    {
        $this->client->request('GET', Urls::ADMIN_DASHBOARD_URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.ya-stats', 'Чернетки');
    }

    public function testIndexListsProjectsWithCustomActions(): void
    {
        $this->client->request('GET', $this->generateIndexUrl());

        self::assertResponseIsSuccessful();
        $this->assertIndexPageEntityCount(2);
        $this->assertIndexEntityActionExists('gallery', (string) $this->project('project_with_images')->getId());
        $this->assertIndexEntityActionExists('publish', (string) $this->project('project_with_images')->getId());
    }

    public function testCreateProjectWithTagsAndGeneratedSlug(): void
    {
        $this->client->request('GET', $this->generateNewFormUrl());
        $this->client->submitForm('Створити', [
            'Project[title]' => 'Нова робота',
            'Project[tags]' => 'Акрил, Нова техніка',
        ]);

        self::assertResponseRedirects();
        $project = self::getFixturesEntityManager()->getRepository(Project::class)->findOneBy(['title' => 'Нова робота']);
        self::assertNotNull($project);
        self::assertSame('nova-robota', $project->getSlug());
        self::assertSame(['Акрил', 'Нова техніка'], array_map('strval', $project->getTags()));
    }

    public function testAdminLanguageCanBeSwitchedAndIsRemembered(): void
    {
        $this->client->request('GET', Urls::ADMIN_DASHBOARD_URL.'?_locale=en');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('.ya-stats', 'Drafts');
        self::assertSelectorTextContains('#main-menu', 'Works');

        // Without the parameter, the locale comes from the session.
        $crawler = $this->client->request('GET', $this->generateIndexUrl());
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('h1', 'Works');
        self::assertSelectorTextContains('table.datagrid', 'Draft');

        $draft = $this->project('project_draft');
        $this->client->request('POST', $crawler->filter(\sprintf('form[action*="%s"]', \sprintf(self::PROJECT_PUBLISH_URL, $draft->getId())))->attr('action') ?? '');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'A work cannot be published without at least one photo.');

        $this->client->request('GET', Urls::ADMIN_DASHBOARD_URL.'?_locale=uk');
        self::assertSelectorExists('html[lang="uk"]');
        self::assertSelectorTextContains('#main-menu', 'Роботи');
    }

    public function testFlashMessagesEscapeUserInput(): void
    {
        $project = $this->project('project_draft');
        $manager = $this->openGallery($project);

        // Plain (non-AJAX) upload: redirect back to the edit page with flash messages.
        $this->client->request('POST', $this->data($manager, 'upload-url'), ['_token' => $this->data($manager, 'upload-token')], [
            'files' => [new UploadedFile($this->testImages()->file('jpg', 'not an image'), '<img src=x onerror=alert(1)>.jpg', 'image/jpeg', null, true)],
        ]);
        self::assertResponseRedirects($this->generateEditFormUrl((string) $project->getId()));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', '<img src=x onerror=alert(1)>.jpg');
        self::assertSelectorNotExists('.alert-danger img');
    }

    public function testPublishActionRequiresImagesAndValidToken(): void
    {
        $draft = $this->project('project_draft');
        $publishable = $this->project('project_with_images');

        $crawler = $this->client->request('GET', $this->generateIndexUrl());
        $url = static fn (Project $p): string => $crawler->filter(\sprintf('form[action*="%s"]', \sprintf(self::PROJECT_PUBLISH_URL, $p->getId())))->attr('action') ?? '';

        $this->client->request('POST', $url($draft));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'без жодної фотографії');

        $this->client->request('POST', $url($publishable));
        self::assertResponseRedirects();
        self::assertSame(ProjectStatus::Published, $this->reload($publishable)->getStatus());

        $this->client->request('POST', \sprintf(self::PROJECT_DRAFT_URL, $publishable->getId()).'?token=forged');
        self::assertResponseStatusCodeSame(403);
    }

    public function testGalleryLivesInTheEditPage(): void
    {
        $project = $this->project('project_with_images');

        // The old gallery URL leads to the edit page, where the "Photos" tab holds the manager.
        $this->client->request('GET', \sprintf(self::PROJECT_GALLERY_URL, $project->getId()));
        self::assertResponseRedirects($this->generateEditFormUrl((string) $project->getId()));

        $manager = $this->openGallery($project);
        self::assertSelectorTextContains('.nav-tabs', 'Фото');
        self::assertCount(\count($this->reload($project)->getImages()), $manager->filter('.ya-gallery-item'));
        // Inside the edit <form>: no nested forms and no named inputs that would be submitted with it.
        self::assertCount(0, $manager->filter('form'));
        self::assertCount(0, $manager->filter('[name]'));
    }

    public function testGalleryUploadAndReorder(): void
    {
        $project = $this->project('project_draft');
        $manager = $this->openGallery($project);
        $uploadUrl = $this->data($manager, 'upload-url');
        $uploadToken = $this->data($manager, 'upload-token');

        $this->client->request('POST', $uploadUrl, ['_token' => 'forged'], [], self::JSON);
        self::assertResponseStatusCodeSame(403);

        // AJAX upload (the gallery manager sends one file per request): rendered items + per-file errors.
        $this->client->request('POST', $uploadUrl, ['_token' => $uploadToken], [
            'files' => [
                new UploadedFile($this->testImages()->jpeg(), 'one.jpg', 'image/jpeg', null, true),
                new UploadedFile($this->testImages()->png(64, 64, 'red'), 'two.png', 'image/png', null, true),
                new UploadedFile($this->testImages()->file('jpg', 'not an image'), 'evil.jpg', 'image/jpeg', null, true),
            ],
        ], self::JSON);
        self::assertResponseIsSuccessful();
        $payload = $this->json();
        self::assertCount(2, $payload['items']);
        self::assertStringContainsString('class="ya-gallery-item"', $payload['items'][0]);
        self::assertStringContainsString('one.jpg', $payload['items'][0]);
        self::assertCount(1, $payload['errors']);
        self::assertStringContainsString('evil.jpg', $payload['errors'][0]);

        // Only invalid files: 422.
        $this->client->request('POST', $uploadUrl, ['_token' => $uploadToken], [
            'files' => [new UploadedFile($this->testImages()->file('jpg', 'not an image'), 'evil.jpg', 'image/jpeg', null, true)],
        ], self::JSON);
        self::assertResponseStatusCodeSame(422);

        $manager = $this->openGallery($project);
        self::assertCount(2, $manager->filter('.ya-gallery-item'));

        $ids = $manager->filter('.ya-gallery-item')->each(static fn ($node): string => (string) $node->attr('data-id'));
        $token = $this->data($manager, 'reorder-token');
        $reorderUrl = \sprintf(self::PROJECT_GALLERY_REORDER_URL, $project->getId());

        $this->client->request('POST', $reorderUrl, server: ['HTTP_X_CSRF_TOKEN' => 'forged', 'CONTENT_TYPE' => 'application/json'], content: json_encode(['ids' => array_reverse($ids)], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $reorderUrl, server: ['HTTP_X_CSRF_TOKEN' => $token, 'CONTENT_TYPE' => 'application/json'], content: json_encode(['ids' => [$ids[0]]], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', $reorderUrl, server: ['HTTP_X_CSRF_TOKEN' => $token, 'CONTENT_TYPE' => 'application/json'], content: json_encode(['ids' => array_reverse($ids)], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        $images = $this->reload($project)->getImages();
        self::assertSame(['two.png', 'one.jpg'], array_map(static fn ($i): string => $i->getOriginalFilename(), $images));
    }

    public function testGalleryAltTextItemRefreshAndDelete(): void
    {
        $project = $this->project('project_with_images');
        $items = $this->openGallery($project)->filter('.ya-gallery-item');
        $item = $items->first();
        $token = (string) $item->attr('data-token');
        $count = $items->count();

        $this->client->request('POST', (string) $item->attr('data-alt-url'), ['_token' => $token, 'altText' => 'Опис', 'altTextEn' => 'Description'], [], self::JSON);
        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'ok'], $this->json());

        // The item fragment the manager polls for fresh uploads.
        $crawler = $this->client->request('GET', \sprintf(self::PROJECT_IMAGE_ITEM_URL, $item->attr('data-id')));
        self::assertResponseIsSuccessful();
        self::assertSame('Опис', $crawler->filter('[data-alt="altText"]')->attr('value'));
        self::assertSame('Description', $crawler->filter('[data-alt="altTextEn"]')->attr('value'));

        $this->client->request('POST', (string) $item->attr('data-delete-url'), ['_token' => 'forged'], [], self::JSON);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', (string) $item->attr('data-delete-url'), ['_token' => $token], [], self::JSON);
        self::assertResponseIsSuccessful();
        self::assertCount($count - 1, $this->reload($project)->getImages());
    }

    /**
     * Opens the edit page and returns the gallery manager ("Photos" tab).
     */
    private function openGallery(Project $project): Crawler
    {
        $crawler = $this->client->request('GET', $this->generateEditFormUrl((string) $project->getId()));
        self::assertResponseIsSuccessful();

        return $crawler->filter('[data-controller="gallery-manager"]');
    }

    private function data(Crawler $manager, string $name): string
    {
        return (string) $manager->attr('data-gallery-manager-'.$name.'-value');
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 8, \JSON_THROW_ON_ERROR);
        \assert(\is_array($payload));

        return $payload;
    }

    private function project(string $key): Project
    {
        $project = $this->fixtures[$key];
        \assert($project instanceof Project);

        return $project;
    }

    private function reload(Project $project): Project
    {
        self::getFixturesEntityManager()->clear();
        $reloaded = self::getContainer()->get(ProjectRepositoryInterface::class)->findById($project->getId());
        \assert(null !== $reloaded);

        return $reloaded;
    }
}
