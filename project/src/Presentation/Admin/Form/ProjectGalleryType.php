<?php

declare(strict_types=1);

namespace App\Presentation\Admin\Form;

use App\Application\Media\ProjectImageUploader;
use App\Domain\Catalog\Entity\Project;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * "Photos" tab of the project edit form: renders the gallery manager (templates/admin/form/project_gallery_theme.html.twig).
 *
 * Holds no data — photos are uploaded, reordered and deleted right away over AJAX (ProjectCrudController /
 * ProjectImageCrudController), independently of the "Save" button.
 *
 * @extends AbstractType<null>
 */
final class ProjectGalleryType extends AbstractType
{
    public function __construct(
        #[Autowire('%app.media.max_upload_bytes%')]
        private readonly int $maxUploadBytes,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('project')
            ->setAllowedTypes('project', Project::class)
            ->setDefaults(['mapped' => false, 'required' => false, 'label' => false, 'compound' => false]);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['project'] = $options['project'];
        // The effective limit is the smaller of the application limit and PHP's upload_max_filesize.
        $view->vars['max_upload_mb'] = self::maxUploadMb($this->maxUploadBytes);
        $view->vars['allowed_mime_types'] = array_keys(ProjectImageUploader::ALLOWED_MIME_TYPES);
    }

    public function getBlockPrefix(): string
    {
        return 'project_gallery';
    }

    public static function maxUploadMb(int $maxUploadBytes): int
    {
        return intdiv(min($maxUploadBytes, (int) UploadedFile::getMaxFilesize()), 1024 * 1024);
    }
}
