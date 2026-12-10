<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Subject;

/**
 * The entity's content for social networks. Integrations take default texts from it
 * (when the administrator has not set their own) and photos.
 */
final readonly class SubjectContent
{
    /**
     * @param list<string>       $tags   without "#"
     * @param list<SubjectImage> $images in gallery order (the first is the cover)
     */
    public function __construct(
        public string $title,
        public string $description,
        public array $tags,
        /** Absolute URL of the page on the site (a Pin's link, etc.). */
        public string $link,
        public array $images,
    ) {
    }

    public function image(string $id): ?SubjectImage
    {
        foreach ($this->images as $image) {
            if ($image->id === $id) {
                return $image;
            }
        }

        return null;
    }
}
