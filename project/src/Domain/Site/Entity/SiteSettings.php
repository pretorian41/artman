<?php

declare(strict_types=1);

namespace App\Domain\Site\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Global site settings (a single record): "About me" texts, contacts, social networks.
 */
#[ORM\Entity]
#[ORM\Table(name: 'site_settings')]
class SiteSettings
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $artistName;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $tagline = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    private ?string $contactEmail = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $contactPhone = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $location = null;

    /** Site description for search engines when a page has none of its own. */
    #[ORM\Column(length: 320, nullable: true)]
    #[Assert\Length(max: 320)]
    private ?string $defaultSeoDescription = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $artistNameEn = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $taglineEn = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $locationEn = null;

    #[ORM\Column(length: 320, nullable: true)]
    #[Assert\Length(max: 320)]
    private ?string $defaultSeoDescriptionEn = null;

    public function __construct(string $artistName)
    {
        $this->id = Uuid::v7();
        $this->artistName = $artistName;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getArtistName(): string
    {
        return $this->artistName;
    }

    public function setArtistName(?string $artistName): void
    {
        $this->artistName = trim((string) $artistName);
    }

    public function getTagline(): ?string
    {
        return $this->tagline;
    }

    public function setTagline(?string $tagline): void
    {
        $this->tagline = self::nullIfBlank($tagline);
    }

    public function getContactEmail(): ?string
    {
        return $this->contactEmail;
    }

    public function setContactEmail(?string $contactEmail): void
    {
        $this->contactEmail = self::nullIfBlank($contactEmail);
    }

    public function getContactPhone(): ?string
    {
        return $this->contactPhone;
    }

    public function setContactPhone(?string $contactPhone): void
    {
        $this->contactPhone = self::nullIfBlank($contactPhone);
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): void
    {
        $this->location = self::nullIfBlank($location);
    }

    public function getDefaultSeoDescription(): ?string
    {
        return $this->defaultSeoDescription;
    }

    public function setDefaultSeoDescription(?string $defaultSeoDescription): void
    {
        $this->defaultSeoDescription = self::nullIfBlank($defaultSeoDescription);
    }

    public function getArtistNameEn(): ?string
    {
        return $this->artistNameEn;
    }

    public function setArtistNameEn(?string $artistNameEn): void
    {
        $this->artistNameEn = self::nullIfBlank($artistNameEn);
    }

    public function getTaglineEn(): ?string
    {
        return $this->taglineEn;
    }

    public function setTaglineEn(?string $taglineEn): void
    {
        $this->taglineEn = self::nullIfBlank($taglineEn);
    }

    public function getLocationEn(): ?string
    {
        return $this->locationEn;
    }

    public function setLocationEn(?string $locationEn): void
    {
        $this->locationEn = self::nullIfBlank($locationEn);
    }

    public function getDefaultSeoDescriptionEn(): ?string
    {
        return $this->defaultSeoDescriptionEn;
    }

    public function setDefaultSeoDescriptionEn(?string $defaultSeoDescriptionEn): void
    {
        $this->defaultSeoDescriptionEn = self::nullIfBlank($defaultSeoDescriptionEn);
    }

    private static function nullIfBlank(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
