<?php

declare(strict_types=1);

namespace App\Infrastructure\Scheduler;

use Artman\SocialPublishing\Message\DispatchDuePublications;
use Artman\SocialPublishing\Message\RecoverStuckPublications;
use Artman\SocialPublishing\Message\RefreshSocialTokens;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Main application schedule (transport `scheduler_default`, container `scheduler`).
 *
 * Tasks are short and run directly in the scheduler; the publishing itself happens in the platform workers
 * (DispatchDuePublications only puts them into the social_<platform> queues).
 */
#[AsSchedule('default')]
final readonly class MainSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): Schedule
    {
        return new Schedule()
            ->add(
                RecurringMessage::every('1 minute', new DispatchDuePublications()),
                RecurringMessage::every('5 minutes', new RecoverStuckPublications()),
                // Daily at 03:30 Kyiv time (every + from — without the cron-expression package).
                RecurringMessage::every('1 day', new RefreshSocialTokens(), new \DateTimeImmutable('03:30', new \DateTimeZone('Europe/Kyiv'))),
            )
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true);
    }
}
