<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Enum;

/**
 * Publication lifecycle:
 *
 *     SCHEDULED ──(time comes)──► PENDING ──► PROCESSING ──► PUBLISHED ──(content change,
 *         │                        ▲  │            │            │          platform can
 *         │          (auto-retry)  └──┼────────────┤            │          edit)──► PENDING
 *         ▼                           ▼            ▼            ▼
 *     CANCELLED ◄─────────────── CANCELLED       FAILED ──(manual retry / new version)──► PENDING
 *
 * PENDING — in the Messenger queue, waiting for a worker. If the publication already has an external ID,
 * PENDING means updating the existing post rather than creating a new one.
 */
enum PublicationStatus: string
{
    case Pending = 'PENDING';
    case Scheduled = 'SCHEDULED';
    case Processing = 'PROCESSING';
    case Published = 'PUBLISHED';
    case Failed = 'FAILED';
    case Cancelled = 'CANCELLED';

    public function isCancellable(): bool
    {
        return self::Scheduled === $this || self::Pending === $this;
    }
}
