<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Catalog\Entity\Project;
use App\Domain\User\Entity\AdminUser;
use App\Tests\Support\FixturesTrait;
use Artman\BulkImport\Date\WorkDatePrecision;
use Artman\BulkImport\Date\WorkDateSource;
use Artman\BulkImport\Entity\WorkImport;
use Artman\TranslatableText\TranslatableText;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Admin views of the bulk import: drafts grouped by work year, the import log, the work date in the project form.
 */
final class DraftsAdminTest extends WebTestCase
{
    use FixturesTrait;

    private const string DRAFTS_URL = '/admin/project/drafts/by-year';
    private const string DRAFTS_YEAR_URL = '/admin/project/drafts/by-year?year=%d';
    private const string IMPORTS_URL = '/admin/work-import';
    private const string PROJECT_EDIT_URL = '/admin/project/%s/edit';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::loadOrm(['User/admin.yaml', 'Catalog/catalog.yaml']);
        $admin = self::getFixturesEntityManager()->getRepository(AdminUser::class)->findOneBy(['email' => 'admin@test.local']);
        \assert(null !== $admin);
        $this->client->loginUser($admin);
    }

    public function testDraftsAreGroupedByWorkYear(): void
    {
        $this->draft('Літо 2019', '2019-07-01', WorkDatePrecision::Month);
        $this->draft('Осінь 2019', '2019-10-12', WorkDatePrecision::Day);
        $this->draft('Етюд 2015', '2015-01-01', WorkDatePrecision::Year);

        $crawler = $this->client->request('GET', self::DRAFTS_URL);

        self::assertResponseIsSuccessful();
        $years = $crawler->filter('.ya-year')->each(static fn ($a): string => trim((string) preg_replace('/\s+/', ' ', $a->text())));
        self::assertSame(['2019 2', '2015 1', 'Без дати 2'], $years, 'newest year first, then the fixture drafts without a date');
        self::assertSame(['Осінь 2019', 'Літо 2019'], $crawler->filter('.ya-draft-title')->each(static fn ($t): string => $t->text()));
        self::assertSelectorTextContains('.ya-draft', '12.10.2019');
        self::assertSelectorTextContains('.ya-drafts', '07.2019', 'month precision is shown as month');

        $crawler = $this->client->request('GET', \sprintf(self::DRAFTS_YEAR_URL, 0));
        $withoutPhotos = $crawler->filter('.ya-draft')->reduce(static fn ($draft): bool => str_contains($draft->text(), 'Чернетка без фото'));
        self::assertCount(1, $withoutPhotos);
        self::assertCount(0, $withoutPhotos->filter('form'), 'a draft without photos cannot be published');
    }

    public function testWorkDateEditedByHandBecomesExact(): void
    {
        $project = $this->draft('Етюд', '2015-01-01', WorkDatePrecision::Year);

        $this->client->request('GET', \sprintf(self::PROJECT_EDIT_URL, $project->getId()));
        self::assertSelectorExists('input[name="Project[workDate]"]');
        $this->client->submitForm('Зберегти', ['Project[workDate]' => '2015-03-08']);
        self::assertResponseRedirects();

        self::getFixturesEntityManager()->clear();
        $project = self::getFixturesEntityManager()->find(Project::class, $project->getId());
        self::assertSame('2015-03-08', $project?->getWorkDate()?->format('Y-m-d'));
        self::assertSame(WorkDateSource::Manual, $project->getWorkDateSource());
        self::assertSame(WorkDatePrecision::Day, $project->getWorkDatePrecision());
    }

    public function testImportLogShowsStatusAndErrors(): void
    {
        $em = self::getFixturesEntityManager();
        $failed = new WorkImport(['2019/broken.jpg', '2019/b.jpg'], 'Зламана');
        $em->persist($failed);
        $em->flush();
        $em->getConnection()->executeStatement("UPDATE work_import SET status = 'PROCESSING' WHERE id = ?", [$failed->getId()->toRfc4122()]);
        $em->refresh($failed);
        $failed->fail(new TranslatableText('import.file_missing', ['path' => '2019/broken.jpg']));
        $em->flush();

        $this->client->request('GET', self::IMPORTS_URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Помилка');
        self::assertSelectorTextContains('body', '2019/broken.jpg');
        self::assertSelectorTextContains('body', '+1');
    }

    private function draft(string $title, string $date, WorkDatePrecision $precision): Project
    {
        $project = new Project($title);
        $project->setSlug('test-'.substr(md5($title), 0, 8));
        $project->assignWorkDate(new \DateTimeImmutable($date), $precision, WorkDateSource::Path);
        self::getFixturesEntityManager()->persist($project);
        self::getFixturesEntityManager()->flush();

        return $project;
    }
}
