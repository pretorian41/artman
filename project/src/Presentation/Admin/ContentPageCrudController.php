<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Site\SiteSettingsService;
use Artman\ContentPages\Entity\Page;
use Artman\ContentPages\Form\PageType;
use Artman\ContentPages\Service\PageService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Admin "Site → About / Home": edit pages of artman/content-pages-bundle. Only the keys below are editable
 * here ("contacts" is edited together with the contact details in SiteContactsCrudController).
 *
 * @extends AbstractCrudController<Page>
 */
final class ContentPageCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly PageService $pages,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Page::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('content_page.singular')
            ->setEntityLabelInPlural('content_page.singular')
            ->setPageTitle(Crud::PAGE_EDIT, fn (Page $page): string => $this->translator->trans('content_page.'.$page->getKey().'.page_title', domain: 'admin'))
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
        $page = $this->getContext()?->getEntity()->getInstance();
        $options = $page instanceof Page ? (self::pages()[$page->getKey()] ?? []) : [];

        // The form type edits the Page itself (inherit_data), one tab per locale.
        yield Field::new('content', false)
            ->setFormType(PageType::class)
            ->setFormTypeOptions(['inherit_data' => true] + $options)
            ->onlyOnForms();
    }

    /**
     * Menu entry point: the page is created on first visit, so it has an id to edit.
     */
    #[AdminRoute('/open/{key}', name: 'open', options: ['methods' => ['GET'], 'requirements' => ['key' => '[a-z_-]+']])]
    public function open(string $key): Response
    {
        if (!\array_key_exists($key, self::pages())) {
            throw new NotFoundHttpException(\sprintf('Page "%s" is not editable here.', $key));
        }

        $page = $this->pages->ensure($key);

        return $this->redirectToRoute('admin_content_page_edit', ['entityId' => $page->getId()]);
    }

    /**
     * Page key => form options that differ from PageTranslationType::OPTIONS. The home page has no own title
     * (the artist's name is the hero title) and no lead.
     *
     * @return array<string, array<string, bool|TranslatableMessage>>
     */
    private static function pages(): array
    {
        return [
            SiteSettingsService::ABOUT_PAGE => ['title_help' => new TranslatableMessage('content_page.about.title_help', domain: 'admin')],
            SiteSettingsService::HOME_PAGE => ['with_title' => false, 'with_lead' => false],
        ];
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        // An edit URL of another page key (e.g. "contacts") is accepted too: it is the same bundle entity.
        $this->pages->save($entityInstance);
    }
}
