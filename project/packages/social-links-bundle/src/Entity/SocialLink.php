<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Entity;

use Artman\SocialLinks\Platform\SocialPlatform;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A profile link of the site owner (Instagram, Behance, a personal site…), shown in the given order.
 *
 * The platform may be left empty: it is then detected from the URL (and stays in sync when the URL changes).
 * An explicit platform is needed only where the host says nothing (Mastodon instances) or to override detection.
 */
#[ORM\Entity]
#[ORM\Table(name: 'social_link')]
#[ORM\Index(name: 'social_link_position_idx', columns: ['position'])]
class SocialLink
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 500)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 500)]
    #[Assert\Url(protocols: ['https', 'http'], requireTld: true)]
    private string $url;

    #[ORM\Column(length: 32, nullable: true, enumType: SocialPlatform::class)]
    private ?SocialPlatform $platform;

    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $label = null;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column]
    private bool $visible = true;

    public function __construct(string $url = '', ?SocialPlatform $platform = null)
    {
        $this->id = Uuid::v7();
        $this->url = trim($url);
        $this->platform = $platform;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(?string $url): void
    {
        $this->url = trim((string) $url);
    }

    /**
     * The platform as chosen; null — detected from the URL (see getEffectivePlatform()).
     */
    public function getPlatform(): ?SocialPlatform
    {
        return $this->platform;
    }

    public function setPlatform(?SocialPlatform $platform): void
    {
        $this->platform = $platform;
    }

    public function getEffectivePlatform(): SocialPlatform
    {
        return $this->platform ?? SocialPlatform::detect($this->url);
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): void
    {
        $label = null === $label ? '' : trim($label);
        $this->label = '' === $label ? null : $label;
    }

    /**
     * Own label, otherwise the platform name, otherwise (a website) its host.
     */
    public function getDisplayLabel(): string
    {
        return $this->label
            ?? $this->getEffectivePlatform()->label()
            ?? SocialPlatform::host($this->url)
            ?? $this->url;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function isVisible(): bool
    {
        return $this->visible;
    }

    public function setVisible(bool $visible): void
    {
        $this->visible = $visible;
    }

    #[Assert\Callback]
    public function validatePlatform(ExecutionContextInterface $context): void
    {
        if (null !== $this->platform && '' !== $this->url && !$this->platform->accepts($this->url)) {
            $context->buildViolation('social_links.url_platform_mismatch')
                ->setParameter('{platform}', (string) $this->platform->label())
                ->setTranslationDomain('validators')
                ->atPath('url')
                ->addViolation();
        }
    }
}
