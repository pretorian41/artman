<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Event;

use Artman\SocialPublishing\Service\ChannelSelection;
use Artman\SocialPublishing\Service\SyncReport;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;

/**
 * The application dispatches the event after creating/editing the entity (in the same transaction).
 * The bundle creates, updates or cancels publications (SyncPublicationsListener).
 *
 * $selection — the choice from the form (checkboxes and integration fields); null — the entity was changed elsewhere
 * (gallery, status), the channels stay as they were.
 */
final class PublishableSubjectSaved
{
    public ?SyncReport $report = null;

    public function __construct(
        public readonly PublishableSubjectInterface $subject,
        public readonly ?ChannelSelection $selection = null,
    ) {
    }
}
