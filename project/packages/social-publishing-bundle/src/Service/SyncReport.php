<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Service;

use Artman\SocialPublishing\Entity\Revision;
use Artman\TranslatableText\TranslatableText;

/**
 * What the synchronization changed — for messages to the administrator.
 */
final class SyncReport
{
    public int $created = 0;
    public int $updated = 0;
    public int $requeued = 0;
    public int $outdated = 0;
    public int $cancelled = 0;

    /** @var array<string, TranslatableText> channels that failed to synchronize (key — platform) */
    public array $errors = [];

    public function count(Revision $revision): void
    {
        match ($revision) {
            Revision::Unchanged => null,
            Revision::Updated => ++$this->updated,
            Revision::Requeued => ++$this->requeued,
            Revision::Outdated => ++$this->outdated,
        };
    }

    public function hasChanges(): bool
    {
        return $this->created + $this->updated + $this->requeued + $this->outdated + $this->cancelled > 0;
    }
}
