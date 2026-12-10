<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Optional SEO overrides of a listing page (category, tag): <title> and meta description in both languages.
 * Empty values fall back to texts generated from the name and description.
 */
trait SeoMetadataTrait
{
    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $seoTitle = null;

    #[ORM\Column(length: 320, nullable: true)]
    #[Assert\Length(max: 320)]
    private ?string $seoDescription = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $seoTitleEn = null;

    #[ORM\Column(length: 320, nullable: true)]
    #[Assert\Length(max: 320)]
    private ?string $seoDescriptionEn = null;

    public function getSeoTitle(): ?string
    {
        return $this->seoTitle;
    }

    public function setSeoTitle(?string $seoTitle): void
    {
        $this->seoTitle = self::blankToNull($seoTitle);
    }

    public function getSeoDescription(): ?string
    {
        return $this->seoDescription;
    }

    public function setSeoDescription(?string $seoDescription): void
    {
        $this->seoDescription = self::blankToNull($seoDescription);
    }

    public function getSeoTitleEn(): ?string
    {
        return $this->seoTitleEn;
    }

    public function setSeoTitleEn(?string $seoTitleEn): void
    {
        $this->seoTitleEn = self::blankToNull($seoTitleEn);
    }

    public function getSeoDescriptionEn(): ?string
    {
        return $this->seoDescriptionEn;
    }

    public function setSeoDescriptionEn(?string $seoDescriptionEn): void
    {
        $this->seoDescriptionEn = self::blankToNull($seoDescriptionEn);
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
