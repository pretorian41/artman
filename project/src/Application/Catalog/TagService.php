<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Domain\Catalog\Entity\Tag;
use App\Domain\Catalog\Repository\TagRepositoryInterface;

final readonly class TagService
{
    public function __construct(
        private TagRepositoryInterface $tags,
        private SlugGenerator $slugGenerator,
    ) {
    }

    public function save(Tag $tag): void
    {
        if ('' === $tag->getSlug()) {
            $tag->setSlug($this->slugGenerator->unique(
                $tag->getName(),
                fn (string $slug): bool => $this->tags->slugExists($slug, $tag->getId()),
                'tag',
            ));
        }

        $this->tags->save($tag);
    }

    /**
     * Finds existing tags by name or creates new ones (not yet persisted:
     * they are saved together with the project via cascade persist).
     *
     * @param iterable<string> $names
     *
     * @return list<Tag>
     */
    public function resolve(iterable $names): array
    {
        $bySlug = [];
        foreach ($names as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
            $slug = $this->slugGenerator->slugify($name);
            if ('' !== $slug && !isset($bySlug[$slug])) {
                $bySlug[$slug] = $name;
            }
        }

        $existing = [];
        foreach ($this->tags->findBySlugs(array_keys($bySlug)) as $tag) {
            $existing[$tag->getSlug()] = $tag;
        }

        $result = [];
        foreach ($bySlug as $slug => $name) {
            $result[] = $existing[$slug] ?? new Tag(mb_substr($name, 0, 80), $slug);
        }

        return $result;
    }
}
