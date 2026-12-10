<?php

declare(strict_types=1);

namespace Artman\ContentPages\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * An editable page of the site, addressed by a key ("about", "contacts", "home"), with one translation per locale.
 * The application decides which keys exist and where they are shown; the bundle only stores and renders them.
 */
#[ORM\Entity]
#[ORM\Table(name: 'content_page')]
#[ORM\UniqueConstraint(name: 'uniq_content_page_key', columns: ['page_key'])]
class Page
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(name: 'page_key', length: 64)]
    private string $key;

    /** @var Collection<string, PageTranslation> keyed by locale */
    #[ORM\OneToMany(targetEntity: PageTranslation::class, mappedBy: 'page', cascade: ['persist', 'remove'], orphanRemoval: true, indexBy: 'locale')]
    private Collection $translations;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $key)
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $key)) {
            throw new \InvalidArgumentException(\sprintf('Invalid page key "%s".', $key));
        }

        $this->id = Uuid::v7();
        $this->key = $key;
        $this->translations = new ArrayCollection();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * The translation for a locale, created empty on first access (forms edit it in place).
     */
    public function translation(string $locale): PageTranslation
    {
        return $this->translations[$locale] ??= new PageTranslation($this, $locale);
    }

    public function findTranslation(string $locale): ?PageTranslation
    {
        return $this->translations[$locale] ?? null;
    }

    /**
     * @return array<string, PageTranslation>
     */
    public function getTranslations(): array
    {
        return $this->translations->toArray();
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
