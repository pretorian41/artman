<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Scheduler;

use App\Infrastructure\Scheduler\MainSchedule;
use App\Tests\Support\IntegrationTestCase;
use Artman\SocialPublishing\Message\DispatchDuePublications;
use Artman\SocialPublishing\Message\RecoverStuckPublications;
use Artman\SocialPublishing\Message\RefreshSocialTokens;
use Symfony\Component\Scheduler\Generator\MessageContext;

final class MainScheduleTest extends IntegrationTestCase
{
    public function testAllRecurringMessagesHaveValidTriggers(): void
    {
        $schedule = self::getService(MainSchedule::class)->getSchedule();
        $now = new \DateTimeImmutable('2026-11-25 12:00:00', new \DateTimeZone('Europe/Kyiv'));

        $next = [];
        foreach ($schedule->getRecurringMessages() as $recurring) {
            $trigger = $recurring->getTrigger();
            $runDate = $trigger->getNextRunDate($now);
            self::assertNotNull($runDate, (string) $trigger);

            foreach ($recurring->getProvider()->getMessages(new MessageContext('default', $recurring->getId(), $trigger, $runDate)) as $message) {
                $next[$message::class] = $runDate;
            }
        }

        self::assertSame([DispatchDuePublications::class, RecoverStuckPublications::class, RefreshSocialTokens::class], array_keys($next));
        // The token refresh starts from "today 03:30" (real clock), so only the time of day is stable.
        self::assertSame('03:30', $next[RefreshSocialTokens::class]->setTimezone(new \DateTimeZone('Europe/Kyiv'))->format('H:i'));
        self::assertLessThanOrEqual(60, $next[DispatchDuePublications::class]->getTimestamp() - $now->getTimestamp());
    }
}
