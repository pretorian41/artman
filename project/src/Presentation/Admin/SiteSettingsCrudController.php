<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Site\SiteSettingsService;
use App\Domain\Site\Entity\SiteSettings;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\Response;

/**
 * The single site settings record. The menu item leads to the "current" action → edit form.
 *
 * @extends AbstractCrudController<SiteSettings>
 */
final class SiteSettingsCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly SiteSettingsService $settings,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return SiteSettings::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('settings.singular')
            ->setEntityLabelInPlural('settings.plural')
            ->setPageTitle(Crud::PAGE_EDIT, 'settings.page_title');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->remove(Crud::PAGE_EDIT, Action::SAVE_AND_RETURN);
    }

    /**
     * "Profile": who the site is about. Contacts and the long texts have their own pages in the "Site" menu
     * (SiteContactsCrudController, ContentPageCrudController).
     */
    public function configureFields(string $pageName): iterable
    {
        yield FormField::addFieldset('settings.fieldset.artist');
        yield TextField::new('artistName', 'settings.artist_name');
        yield TextField::new('tagline', 'settings.tagline')->setHelp('settings.tagline_help');

        yield FormField::addFieldset('common.tab_english')->setHelp('settings.english_help');
        yield TextField::new('artistNameEn', 'settings.artist_name_en')->hideOnIndex()->setHelp('settings.artist_name_en_help');
        yield TextField::new('taglineEn', 'settings.tagline_en')->hideOnIndex();
        yield TextareaField::new('defaultSeoDescriptionEn', 'settings.default_seo_description_en')->hideOnIndex()->setNumOfRows(3);

        yield FormField::addFieldset('settings.fieldset.seo');
        yield TextareaField::new('defaultSeoDescription', 'settings.default_seo_description')->hideOnIndex()->setNumOfRows(3)
            ->setHelp('settings.default_seo_description_help');
    }

    #[AdminRoute('/current', name: 'current', options: ['methods' => ['GET']])]
    public function current(): Response
    {
        return $this->redirectToRoute('admin_site_settings_edit', ['entityId' => $this->settings->forEditing()->getId()]);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->settings->save($entityInstance);
    }
}
