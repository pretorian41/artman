<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Site\SiteSettingsService;
use App\Domain\Site\Entity\SiteSettings;
use Artman\ContentPages\Entity\Page;
use Artman\ContentPages\Form\PageType;
use Artman\ContentPages\Service\PageService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin "Site → Contacts": contact details (SiteSettings) and the texts of the contacts page (content page "contacts")
 * in one form. The page is not an EasyAdmin entity here: it is edited as an unmapped field and saved with the settings.
 *
 * @extends AbstractCrudController<SiteSettings>
 */
final class SiteContactsCrudController extends AbstractCrudController
{
    private ?Page $page = null;

    public function __construct(
        private readonly SiteSettingsService $settings,
        private readonly PageService $pages,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return SiteSettings::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('site_contacts.singular')
            ->setEntityLabelInPlural('site_contacts.singular')
            ->setPageTitle(Crud::PAGE_EDIT, 'site_contacts.page_title')
            ->addFormTheme('@ContentPages/form/theme.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE, Action::INDEX, Action::DETAIL)
            ->remove(Crud::PAGE_EDIT, Action::SAVE_AND_RETURN);
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addFieldset('site_contacts.fieldset.details')->setHelp('site_contacts.details_help');
        yield EmailField::new('contactEmail', 'settings.contact_email')->setColumns(6);
        yield TextField::new('contactPhone', 'settings.contact_phone')->setColumns(6);
        yield TextField::new('location', 'settings.location')->setColumns(6);
        yield TextField::new('locationEn', 'settings.location_en')->setColumns(6);

        yield FormField::addFieldset('site_contacts.fieldset.page')->setHelp('site_contacts.page_help');
        yield Field::new('contactsPage', false)
            ->setFormType(PageType::class)
            ->setFormTypeOptions(['mapped' => false, 'data' => $this->page()])
            ->onlyOnForms();
    }

    #[AdminRoute('/current', name: 'current', options: ['methods' => ['GET']])]
    public function current(): Response
    {
        return $this->redirectToRoute('admin_site_contacts_edit', ['entityId' => $this->settings->forEditing()->getId()]);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->settings->save($entityInstance);
        // The form has written the submitted texts into the same Page object.
        $this->pages->save($this->page());
    }

    private function page(): Page
    {
        return $this->page ??= $this->pages->edit(SiteSettingsService::CONTACTS_PAGE);
    }
}
