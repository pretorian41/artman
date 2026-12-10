<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Subject;

/**
 * Implemented by the application: visibility rules and the entity's content for social networks.
 */
interface SubjectProviderInterface
{
    /** Whether it can be published right now (e.g. the work is published and not private). */
    public function isPublishable(PublishableSubjectInterface $subject): bool;

    public function content(PublishableSubjectInterface $subject): SubjectContent;
}
