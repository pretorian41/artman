<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Site\SiteSettingsService;
use App\Domain\Catalog\Repository\ProjectImageRepositoryInterface;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly ProjectRepositoryInterface $projects,
        private readonly ProjectImageRepositoryInterface $images,
        private readonly PublicationRepositoryInterface $publications,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'projects_by_status' => $this->projects->countByStatus(),
            'unprocessed_images' => $this->images->countUnprocessed(),
            'publications_by_status' => $this->publications->countByStatus(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            // Brand name, not translated (EasyAdmin does not pass it through the translator anyway).
            ->setTitle('Yana Art')
            ->setTranslationDomain('admin')
            ->setLocales(['uk', 'en']) // language names come from Intl, each in its own language
            ->renderContentMaximized();
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addAssetMapperEntry('admin');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('menu.dashboard', 'fa fa-gauge');

        yield MenuItem::section('menu.content');
        yield MenuItem::linkTo(ProjectCrudController::class, 'menu.projects', 'fa fa-palette');
        yield MenuItem::linkToRoute('menu.drafts', 'fa fa-calendar-days', 'admin_project_drafts');
        yield MenuItem::linkTo(WorkImportCrudController::class, 'menu.imports', 'fa fa-file-import');
        yield MenuItem::linkTo(ProjectImageCrudController::class, 'menu.images', 'fa fa-images');
        yield MenuItem::linkTo(CategoryCrudController::class, 'menu.categories', 'fa fa-folder');
        yield MenuItem::linkTo(TagCrudController::class, 'menu.tags', 'fa fa-tags');

        yield MenuItem::section('menu.social');
        yield MenuItem::linkTo(PublicationCrudController::class, 'menu.publications', 'fa fa-paper-plane');
        yield MenuItem::linkToRoute('menu.accounts', 'fa fa-share-nodes', 'admin_social_account_overview');

        // "Site": personal data and page texts, each on its own page.
        yield MenuItem::section('menu.site');
        yield MenuItem::linkToRoute('menu.profile', 'fa fa-id-card', 'admin_site_settings_current');
        yield MenuItem::linkToRoute('menu.home_page', 'fa fa-house', 'admin_content_page_open', ['key' => SiteSettingsService::HOME_PAGE]);
        yield MenuItem::linkToRoute('menu.about_page', 'fa fa-user-pen', 'admin_content_page_open', ['key' => SiteSettingsService::ABOUT_PAGE]);
        yield MenuItem::linkToRoute('menu.contacts_page', 'fa fa-address-book', 'admin_site_contacts_current');
        yield MenuItem::linkTo(SocialLinkCrudController::class, 'menu.social_links', 'fa fa-link');

        yield MenuItem::section();
        yield MenuItem::linkToUrl('menu.open_site', 'fa fa-arrow-up-right-from-square', '/')->setLinkTarget('_blank');
    }
}
