<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Entity;

use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;

use function Symfony\Component\Clock\now;

use Symfony\Component\Uid\Uuid;

/**
 * Publishing settings of an entity on one platform: a checkbox in the form + integration fields.
 *
 * Publications are computed from the channel (PublicationSynchronizer) every time the entity is saved,
 * so a change to the entity's text or photos reaches the social networks without refilling the form.
 */
#[ORM\Entity]
#[ORM\Table(name: 'social_channel')]
#[ORM\UniqueConstraint(name: 'uniq_social_channel', columns: ['subject_id', 'platform'])]
class SocialChannel
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: PublishableSubjectInterface::class)]
    #[ORM\JoinColumn(name: 'subject_id', nullable: false, onDelete: 'CASCADE')]
    private PublishableSubjectInterface $subject;

    #[ORM\Column(length: 30)]
    private string $platform;

    #[ORM\Column]
    private bool $enabled;

    /** @var array<string, mixed> integration form data */
    #[ORM\Column(type: Types::JSON)]
    private array $options;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(PublishableSubjectInterface $subject, string $platform, bool $enabled, array $options = [])
    {
        $this->id = Uuid::v7();
        $this->subject = $subject;
        $this->platform = $platform;
        $this->enabled = $enabled;
        $this->options = $options;
        $this->updatedAt = now();
    }

    /**
     * @param array<string, mixed> $options
     */
    public function configure(bool $enabled, array $options): void
    {
        $this->enabled = $enabled;
        // A disabled channel keeps its previous fields: if the box is ticked again, they need not be re-entered.
        if ($enabled || [] !== $options) {
            $this->options = $options;
        }
        $this->updatedAt = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSubject(): PublishableSubjectInterface
    {
        return $this->subject;
    }

    public function getPlatform(): string
    {
        return $this->platform;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
