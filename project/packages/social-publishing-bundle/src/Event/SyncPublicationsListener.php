<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Event;

use Artman\SocialPublishing\Service\PublicationSynchronizer;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class SyncPublicationsListener
{
    public function __construct(
        private PublicationSynchronizer $synchronizer,
    ) {
    }

    public function __invoke(PublishableSubjectSaved $event): void
    {
        $event->report = $this->synchronizer->sync($event->subject, $event->selection);
    }
}
