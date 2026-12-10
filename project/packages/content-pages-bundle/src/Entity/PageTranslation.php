<?php

declare(strict_types=1);

namespace Artman\ContentPages\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Texts of a page in one locale. Every field is optional: templates fall back to their own defaults.
 * $body is HTML from the rich text editor, sanitized by PageService before it is saved.
 */
#[ORM\Entity]
#[ORM\Table(name: 'content_page_translation')]
#[ORM\UniqueConstraint(name: 'uniq_content_page_translation', columns: ['page_id', 'locale'])]
class PageTranslation
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Page::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Page $page;

    #[ORM\Column(length: 8)]
    private string $locale;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 1000)]
    private ?string $lead = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 100000)]
    private ?string $body = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $seoTitle = null;

    #[ORM\Column(length: 320, nullable: true)]
    #[Assert\Length(max: 320)]
    private ?string $seoDescription = null;

    public function __construct(Page $page, string $locale)
    {
        $this->id = Uuid::v7();
        $this->page = $page;
        $this->locale = $locale;
    }

    public function getPage(): Page
    {
        return $this->page;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = self::nullIfBlank($title);
    }

    public function getLead(): ?string
    {
        return $this->lead;
    }

    public function setLead(?string $lead): void
    {
        $this->lead = self::nullIfBlank($lead);
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    /** Raw editor HTML; PageService sanitizes it on save. An editor's empty document ("<p></p>") clears it. */
    public function setBody(?string $body): void
    {
        $body = self::nullIfBlank($body);
        $this->body = null === $body || '' === trim(strip_tags($body)) ? null : $body;
    }

    public function getSeoTitle(): ?string
    {
        return $this->seoTitle;
    }

    public function setSeoTitle(?string $seoTitle): void
    {
        $this->seoTitle = self::nullIfBlank($seoTitle);
    }

    public function getSeoDescription(): ?string
    {
        return $this->seoDescription;
    }

    public function setSeoDescription(?string $seoDescription): void
    {
        $this->seoDescription = self::nullIfBlank($seoDescription);
    }

    public function isEmpty(): bool
    {
        return null === $this->title && null === $this->lead && null === $this->body
            && null === $this->seoTitle && null === $this->seoDescription;
    }

    private static function nullIfBlank(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
