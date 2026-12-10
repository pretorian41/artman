<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Catalog\ProjectService;
use App\Application\Media\InvalidImageException;
use App\Application\Media\ProjectImageUploader;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Enum\ProjectStatus;
use App\Domain\Catalog\Enum\ProjectVisibility;
use App\Domain\Catalog\Exception\CatalogException;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use App\Presentation\Admin\Form\ProjectGalleryType;
use App\Presentation\Admin\Form\TagsInputType;
use Artman\SocialPublishing\Form\SocialChannelsType;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Service\ChannelSelection;
use Artman\SocialPublishing\Service\SyncReport;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * @extends AbstractCrudController<Project>
 */
final class ProjectCrudController extends AbstractCrudController
{
    use AdminFlashTrait;
    use JsonRequestTrait;

    /** Field of the "Social networks" tab (not mapped to the entity). */
    private const string SOCIAL_FIELD = 'socialChannels';

    private const int DRAFTS_PER_PAGE = 48;

    /** Selection in the "Social networks" tab from the last submitted form. */
    private ?ChannelSelection $socialSelection = null;

    public function __construct(
        private readonly ProjectService $projects,
        private readonly ProjectImageUploader $uploader,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly IntegrationRegistry $integrations,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Project::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('project.singular')
            ->setEntityLabelInPlural('project.plural')
            ->setDefaultSort(['updatedAt' => 'DESC'])
            ->setSearchFields(['title', 'slug', 'description'])
            ->setPaginatorPageSize(30)
            ->addFormTheme('@SocialPublishing/form/theme.html.twig')
            ->addFormTheme('admin/form/project_gallery_theme.html.twig');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('status')
            ->add('visibility')
            ->add('category')
            ->add('workDate')
            ->add('isFeatured');
    }

    public function configureFields(string $pageName): iterable
    {
        $project = $this->getContext()?->getEntity()->getInstance();
        $editing = Crud::PAGE_EDIT === $pageName && $project instanceof Project;

        yield Field::new('coverImage', 'project.cover')
            ->onlyOnIndex()
            ->setSortable(false)
            ->setTemplatePath('admin/field/project_cover.html.twig');

        yield FormField::addTab('project.tab.main', 'fa fa-palette');
        yield TextField::new('title', 'project.title');
        yield TextField::new('slug', 'common.slug')
            ->hideOnIndex()
            ->setRequired(false)
            ->setHelp('project.slug_help');
        yield AssociationField::new('category', 'project.category');
        // A Doctrine association, but edited as a comma-separated string (TagsInputType).
        yield AssociationField::new('tags', 'project.tags')
            ->setFormType(TagsInputType::class)
            ->setHelp('project.tags_help')
            ->formatValue(static fn (mixed $value, Project $project): string => implode(', ', array_map('strval', $project->getTags())))
            ->setSortable(false)
            ->hideOnIndex();
        yield TextareaField::new('description', 'project.description')->hideOnIndex()->setNumOfRows(8);

        yield ChoiceField::new('status', 'project.status')
            ->hideOnForm()
            ->setChoices(['project.status_value.draft' => ProjectStatus::Draft, 'project.status_value.published' => ProjectStatus::Published, 'project.status_value.archived' => ProjectStatus::Archived])
            ->renderAsBadges(static fn (mixed $value): string => match ($value instanceof ProjectStatus ? $value : ProjectStatus::tryFrom((string) $value)) {
                ProjectStatus::Published => 'success',
                ProjectStatus::Draft => 'warning',
                default => 'secondary',
            });
        yield ChoiceField::new('visibility', 'project.visibility')
            ->setChoices([
                'project.visibility_value.public' => ProjectVisibility::Public,
                'project.visibility_value.private' => ProjectVisibility::Private,
                'project.visibility_value.social_only' => ProjectVisibility::SocialOnly,
            ])
            ->setHelp('project.visibility_help');
        yield BooleanField::new('isFeatured', 'project.is_featured')->renderAsSwitch(false);
        // Date the work was made (recognized on import or set by hand); groups drafts by year.
        yield DateField::new('workDate', 'project.work_date')
            ->setHelp('project.work_date_help')
            ->setTemplatePath('admin/field/work_date.html.twig');
        // Catalogue caption on the work page: technique and physical size (empty for digital works).
        yield TextField::new('medium', 'project.medium')->hideOnIndex()->setHelp('project.medium_help');
        foreach (['heightCm' => 'project.height_cm', 'widthCm' => 'project.width_cm', 'depthCm' => 'project.depth_cm'] as $property => $label) {
            yield NumberField::new($property, $label)
                ->hideOnIndex()
                ->setNumDecimals(1)
                ->setStoredAsString()
                ->setColumns(4);
        }

        // Photos are managed right on the edit page (uploaded/reordered/deleted immediately, over AJAX).
        // A new project has no id yet: the "Create and continue editing" button leads here.
        if ($editing) {
            yield FormField::addTab('project.tab.photos', 'fa fa-images');
            yield Field::new('gallery', false)
                ->setFormType(ProjectGalleryType::class)
                ->setFormTypeOptions(['project' => $project])
                ->onlyWhenUpdating();
        }

        yield FormField::addTab('common.tab_english', 'fa fa-language');
        yield TextField::new('titleEn', 'project.title_en')->hideOnIndex()->setRequired(false)
            ->setHelp('common.en_fallback_help');
        yield TextareaField::new('descriptionEn', 'project.description_en')->hideOnIndex()->setNumOfRows(8);
        yield TextField::new('mediumEn', 'project.medium_en')->hideOnIndex()->setHelp('project.medium_en_help');
        yield TextField::new('seoTitleEn', 'project.seo_title_en')->hideOnIndex();
        yield TextareaField::new('seoDescriptionEn', 'project.seo_description_en')->hideOnIndex()->setNumOfRows(3);

        yield FormField::addTab('project.tab.seo', 'fa fa-magnifying-glass');
        yield TextField::new('seoTitle', 'project.seo_title')->hideOnIndex()->setHelp('project.seo_title_help');
        yield TextareaField::new('seoDescription', 'project.seo_description')->hideOnIndex()->setNumOfRows(3)->setHelp('common.seo_description_help');

        // Social network checkboxes (one per installed integration bundle) — only for an existing project:
        // a new one has no images yet.
        if ($editing) {
            yield FormField::addTab('project.tab.social', 'fa fa-share-nodes');
            yield Field::new(self::SOCIAL_FIELD, false)
                ->setFormType(SocialChannelsType::class)
                ->setFormTypeOptions([
                    'subject' => $project,
                    'accounts_url' => $this->generateUrl('admin_social_account_overview'),
                ])
                ->onlyWhenUpdating();
        }

        yield DateTimeField::new('publishedAt', 'project.published_at')->hideOnForm();
        yield DateTimeField::new('updatedAt', 'common.updated_at')->onlyOnIndex();
    }

    public function configureActions(Actions $actions): Actions
    {
        // Shortcut to the "Photos" tab of the edit page (on the edit page itself it is the tab).
        $gallery = Action::new('gallery', 'project.action.gallery', 'fa fa-images')
            ->linkToRoute('admin_project_gallery', static fn (Project $project): array => ['id' => $project->getId()]);

        $publish = $this->statusAction('publish', 'project.action.publish', 'fa fa-eye')
            ->asSuccessAction()
            ->displayIf(static fn (Project $project): bool => ProjectStatus::Published !== $project->getStatus());
        $archive = $this->statusAction('archive', 'project.action.archive', 'fa fa-box-archive')
            ->displayIf(static fn (Project $project): bool => ProjectStatus::Published === $project->getStatus());
        $draft = $this->statusAction('draft', 'project.action.draft', 'fa fa-eye-slash')
            ->displayIf(static fn (Project $project): bool => ProjectStatus::Draft !== $project->getStatus());

        foreach ([Crud::PAGE_INDEX, Crud::PAGE_DETAIL, Crud::PAGE_EDIT] as $page) {
            $actions->add($page, $publish)->add($page, $archive)->add($page, $draft);
        }
        $actions->add(Crud::PAGE_INDEX, $gallery)->add(Crud::PAGE_DETAIL, $gallery);

        // After creating a project, stay on its edit page: that is where photos are added.
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_NEW, Action::SAVE_AND_CONTINUE);
    }

    private function statusAction(string $name, string $label, string $icon): Action
    {
        return Action::new($name, $label, $icon)
            ->linkToRoute('admin_project_'.$name, fn (Project $project): array => [
                'id' => $project->getId(),
                'token' => $this->csrfTokenManager->getToken('project-status'.$project->getId())->getValue(),
            ])
            ->renderAsForm();
    }

    public function createEntity(string $entityFqcn): Project
    {
        return new Project();
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->projects->save($entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->flashSocialReport($this->projects->save($entityInstance, $this->socialSelection));
    }

    /**
     * @return FormBuilderInterface<mixed>
     */
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        // EasyAdmin passes only the entity to updateEntity() — the "Social networks" tab data is taken from the form.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $data = $form->has(self::SOCIAL_FIELD) ? $form->get(self::SOCIAL_FIELD)->getData() : null;
            $this->socialSelection = \is_array($data) ? ChannelSelection::fromFormData($data) : null;
        });

        return $builder;
    }

    private function flashSocialReport(SyncReport $report): void
    {
        if ($report->created + $report->requeued + $report->updated > 0) {
            $this->flash('success', 'project.flash.social_queued', ['created' => $report->created, 'updated' => $report->requeued + $report->updated]);
        }
        if ($report->outdated > 0) {
            $this->flash('warning', 'project.flash.social_outdated', ['count' => $report->outdated]);
        }
        if ($report->cancelled > 0) {
            $this->flash('info', 'project.flash.social_cancelled', ['count' => $report->cancelled]);
        }
        foreach ($report->errors as $platform => $error) {
            $this->flash('danger', 'project.flash.social_error', ['platform' => $this->integrations->label($platform), 'error' => $error]);
        }
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->projects->delete($entityInstance);
    }

    // ---- Status -------------------------------------------------------------

    #[AdminRoute('/{id}/publish', name: 'publish', options: ['methods' => ['POST']])]
    public function publish(Project $project, Request $request): Response
    {
        return $this->changeStatus($project, $request, fn () => $this->flashSocialReport($this->projects->publish($project)), 'project.flash.published');
    }

    #[AdminRoute('/{id}/archive', name: 'archive', options: ['methods' => ['POST']])]
    public function archive(Project $project, Request $request): Response
    {
        return $this->changeStatus($project, $request, fn () => $this->projects->archive($project), 'project.flash.archived');
    }

    #[AdminRoute('/{id}/draft', name: 'draft', options: ['methods' => ['POST']])]
    public function draft(Project $project, Request $request): Response
    {
        return $this->changeStatus($project, $request, fn () => $this->projects->moveToDraft($project), 'project.flash.drafted');
    }

    private function changeStatus(Project $project, Request $request, callable $operation, string $successMessage): Response
    {
        if (!$this->isCsrfTokenValid('project-status'.$project->getId(), $request->query->getString('token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $operation();
            $this->flash('success', $successMessage);
        } catch (CatalogException $e) {
            $this->flash('danger', $e);
        }

        // Return to the page where the button was clicked (only within this site).
        $referer = (string) $request->headers->get('referer');
        $isLocal = str_starts_with($referer, $request->getSchemeAndHttpHost().'/');

        return $this->redirect($isLocal ? $referer : $this->generateUrl('admin_project_index'));
    }

    // ---- Gallery ------------------------------------------------------------

    // ---- Drafts by year ----------------------------------------------------

    /**
     * Drafts grouped by the year of the work (imported photos land here): years with counts and one year's drafts.
     */
    #[AdminRoute('/drafts/by-year', name: 'drafts', options: ['methods' => ['GET']])]
    public function drafts(Request $request, ProjectRepositoryInterface $projects): Response
    {
        $years = $projects->countDraftsByWorkYear();
        $year = $request->query->getInt('year', (int) (array_key_first($years) ?? 0));
        $page = max(1, $request->query->getInt('page', 1));
        $total = $years[$year] ?? 0;

        return $this->render('admin/project/drafts.html.twig', [
            'years' => $years,
            'year' => $year,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::DRAFTS_PER_PAGE)),
            'drafts' => $projects->findDraftsByWorkYear($year, ($page - 1) * self::DRAFTS_PER_PAGE, self::DRAFTS_PER_PAGE),
        ]);
    }

    /**
     * The gallery lives in the "Photos" tab of the edit page; this URL stays for bookmarks and the list action.
     */
    #[AdminRoute('/{id}/gallery', name: 'gallery', options: ['methods' => ['GET']])]
    public function gallery(Project $project): Response
    {
        return $this->redirect($this->editUrl($project));
    }

    private function editUrl(Project $project): string
    {
        return $this->generateUrl('admin_project_edit', ['entityId' => $project->getId()]);
    }

    /**
     * Uploads photos. From the gallery manager (Accept: application/json) — one or more files, answered with
     * the rendered gallery items and per-file errors; from a plain form — redirect back to the edit page with flashes.
     */
    #[AdminRoute('/{id}/gallery/upload', name: 'gallery_upload', options: ['methods' => ['POST']])]
    public function galleryUpload(Project $project, Request $request): Response
    {
        $json = self::wantsJson($request);
        if (!$this->isCsrfTokenValid('gallery-upload'.$project->getId(), $request->request->getString('_token'))) {
            if ($json) {
                return new JsonResponse(['error' => 'Invalid CSRF token.'], Response::HTTP_FORBIDDEN);
            }
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        /** @var array<UploadedFile|null> $picked */
        $picked = $request->files->all('files');
        $files = array_filter($picked);
        $items = [];
        $errors = [];

        foreach ($files as $file) {
            $name = $file->getClientOriginalName();

            if (!$file->isValid()) {
                $errors[] = $this->trans('gallery.flash.file_error', ['file' => $name, 'error' => $file->getErrorMessage()]);
                continue;
            }

            try {
                $image = $this->uploader->upload($project, $file->getPathname(), $name);
                $items[] = $json ? $this->renderView('admin/project/gallery/_item.html.twig', ['image' => $image]) : $name;
            } catch (InvalidImageException $e) {
                $errors[] = $this->trans('gallery.flash.file_error', ['file' => $name, 'error' => $e]);
            }
        }

        if ($json) {
            return new JsonResponse(
                ['items' => $items, 'errors' => $errors],
                [] === $items && [] !== $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
            );
        }

        foreach ($errors as $error) {
            // Already translated: escape only.
            $this->addFlash('danger', htmlspecialchars($error, \ENT_QUOTES | \ENT_SUBSTITUTE));
        }
        if ([] !== $items) {
            $this->flash('success', 'gallery.flash.uploaded', ['count' => \count($items)]);
        } elseif ([] === $files) {
            $this->flash('warning', 'gallery.flash.no_files');
        }

        return $this->redirect($this->editUrl($project));
    }

    #[AdminRoute('/{id}/gallery/reorder', name: 'gallery_reorder', options: ['methods' => ['POST']])]
    public function galleryReorder(Project $project, Request $request): JsonResponse
    {
        if (!$this->isCsrfTokenValid('gallery-reorder'.$project->getId(), (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['error' => 'Invalid CSRF token.'], Response::HTTP_FORBIDDEN);
        }

        try {
            $payload = json_decode($request->getContent(), true, 4, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON.'], Response::HTTP_BAD_REQUEST);
        }

        $ids = \is_array($payload) && \is_array($payload['ids'] ?? null) ? $payload['ids'] : null;
        if (null === $ids || !array_is_list($ids) || array_filter($ids, is_string(...)) !== $ids) {
            return new JsonResponse(['error' => 'Expected {"ids": [string]}.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            /** @var list<string> $ids */
            $this->projects->reorderImages($project, $ids);
        } catch (CatalogException $e) {
            return new JsonResponse(['error' => $this->trans($e)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['status' => 'ok']);
    }
}
