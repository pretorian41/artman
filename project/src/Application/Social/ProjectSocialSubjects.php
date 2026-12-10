<?php

declare(strict_types=1);

namespace App\Application\Social;

use App\Application\Locale\SupportedLocale;
use App\Application\Media\MediaUrlGeneratorInterface;
use App\Domain\Catalog\Entity\Project;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectImage;
use Artman\SocialPublishing\Subject\SubjectProviderInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * A portfolio project as a subject for social networks: visibility rule, texts (in Ukrainian — the accounts'
 * primary language), images and a link to the project page.
 */
final readonly class ProjectSocialSubjects implements SubjectProviderInterface
{
    public function __construct(
        private MediaUrlGeneratorInterface $mediaUrls,
        private UrlGeneratorInterface $router,
    ) {
    }

    public function isPublishable(PublishableSubjectInterface $subject): bool
    {
        return self::project($subject)->isSocialPublishable();
    }

    public function content(PublishableSubjectInterface $subject): SubjectContent
    {
        $project = self::project($subject);

        $images = [];
        foreach ($project->getImages() as $image) {
            $optimized = $image->getOptimizedPath();
            $thumbnail = $image->getThumbnailPath();
            $images[] = new SubjectImage(
                id: $image->getId()->toRfc4122(),
                filename: $image->getOriginalFilename(),
                width: $image->getWidth(),
                height: $image->getHeight(),
                url: null === $optimized ? null : $this->mediaUrls->publicUrl($optimized),
                thumbnailUrl: null === $thumbnail ? null : $this->mediaUrls->publicUrl($thumbnail),
                altText: $image->getAltText(),
            );
        }

        return new SubjectContent(
            title: $project->getTitle(),
            description: trim((string) $project->getDescription()),
            tags: array_map(static fn ($tag): string => $tag->getName(), $project->getTags()),
            link: $this->router->generate('project_show', ['_locale' => SupportedLocale::DEFAULT, 'slug' => $project->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
            images: $images,
        );
    }

    private static function project(PublishableSubjectInterface $subject): Project
    {
        return $subject instanceof Project ? $subject : throw new \InvalidArgumentException(\sprintf('Expected %s, got %s.', Project::class, $subject::class));
    }
}
