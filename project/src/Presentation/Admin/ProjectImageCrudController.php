<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Media\ProjectImageService;
use App\Domain\Catalog\Entity\ProjectImage;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * Overview of all images. Uploading and ordering happen on the project's "Gallery" page.
 *
 * @extends AbstractCrudController<ProjectImage>
 */
final class ProjectImageCrudController extends AbstractCrudController
{
    use AdminFlashTrait;
    use JsonRequestTrait;

    public function __construct(
        private readonly ProjectImageService $images,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return ProjectImage::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('image.singular')
            ->setEntityLabelInPlural('image.plural')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['originalFilename', 'altText', 'project.title']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('project');
    }

    public function configureFields(string $pageName): iterable
    {
        yield Field::new('thumbnailPath', 'image.thumbnail')
            ->hideOnForm()
            ->setSortable(false)
            ->setTemplatePath('admin/field/image_thumbnail.html.twig');
        yield AssociationField::new('project', 'image.project')->setDisabled();
        yield TextField::new('altText', 'image.alt_text')->setHelp('image.alt_text_help');
        yield TextField::new('altTextEn', 'image.alt_text_en')->hideOnIndex();
        yield TextField::new('originalFilename', 'image.file')->hideOnForm();
        yield IntegerField::new('position', 'image.position')->hideOnForm();
        yield TextField::new('dimensions', 'image.dimensions')
            ->hideOnForm()
            ->setSortable(false)
            ->formatValue(fn (mixed $value, ProjectImage $image): string => $this->trans('image.dimensions_value', [
                'width' => $image->getWidth(),
                'height' => $image->getHeight(),
                'size_mb' => round($image->getFileSize() / 1048576, 1),
            ]));
        yield DateTimeField::new('createdAt', 'image.created_at')->hideOnForm();
    }

    public function configureActions(Actions $actions): Actions
    {
        $gallery = Action::new('openGallery', 'image.action.gallery', 'fa fa-images')
            ->linkToRoute('admin_project_gallery', static fn (ProjectImage $image): array => ['id' => $image->getProject()->getId()]);

        return $actions
            ->disable(Action::NEW)
            ->add(Crud::PAGE_INDEX, $gallery)
            ->add(Crud::PAGE_DETAIL, $gallery);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->images->updateAltText($entityInstance, $entityInstance->getAltText(), $entityInstance->getAltTextEn());
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->images->delete($entityInstance);
    }

    // ---- Gallery page actions ------------------------------------------------

    /**
     * One gallery item, re-rendered: the gallery manager polls it until the background processing has made a thumbnail.
     */
    #[AdminRoute('/{id}/gallery-item', name: 'gallery_item', options: ['methods' => ['GET']])]
    public function galleryItem(ProjectImage $image): Response
    {
        return $this->render('admin/project/gallery/_item.html.twig', ['image' => $image]);
    }

    #[AdminRoute('/{id}/alt-text', name: 'gallery_alt_text', options: ['methods' => ['POST']])]
    public function galleryAltText(ProjectImage $image, Request $request): Response
    {
        if ($denied = $this->checkToken($image, $request)) {
            return $denied;
        }

        $this->images->updateAltText($image, $request->request->getString('altText'), $request->request->getString('altTextEn'));

        if (self::wantsJson($request)) {
            return new JsonResponse(['status' => 'ok']);
        }
        $this->flash('success', 'gallery.flash.alt_saved');

        return $this->redirectToProject($image->getProject()->getId());
    }

    #[AdminRoute('/{id}/gallery-delete', name: 'gallery_delete', options: ['methods' => ['POST']])]
    public function galleryDelete(ProjectImage $image, Request $request): Response
    {
        if ($denied = $this->checkToken($image, $request)) {
            return $denied;
        }

        $projectId = $image->getProject()->getId();
        $this->images->delete($image);

        if (self::wantsJson($request)) {
            return new JsonResponse(['status' => 'ok']);
        }
        $this->flash('success', 'gallery.flash.deleted');

        return $this->redirectToProject($projectId);
    }

    private function checkToken(ProjectImage $image, Request $request): ?JsonResponse
    {
        if ($this->isCsrfTokenValid('image-edit'.$image->getId(), $request->request->getString('_token'))) {
            return null;
        }
        if (self::wantsJson($request)) {
            return new JsonResponse(['error' => 'Invalid CSRF token.'], Response::HTTP_FORBIDDEN);
        }

        throw $this->createAccessDeniedException('Invalid CSRF token.');
    }

    private function redirectToProject(Uuid $projectId): Response
    {
        return $this->redirectToRoute('admin_project_edit', ['entityId' => $projectId]);
    }
}
