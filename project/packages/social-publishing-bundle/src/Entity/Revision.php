<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Entity;

/**
 * Result of Publication::revise().
 */
enum Revision
{
    /** The content is the same. */
    case Unchanged;
    /** Not published yet: the new content (or date) goes out with the first attempt. */
    case Updated;
    /** The publication was enqueued again: a retry after an error or a post update. */
    case Requeued;
    /** The post is published, but the platform cannot edit it — the old version stays on the platform. */
    case Outdated;
}
