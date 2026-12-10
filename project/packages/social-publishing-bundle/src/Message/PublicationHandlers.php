<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Message;

use Artman\SocialPublishing\Service\PublicationRunner;
use Artman\SocialPublishing\Service\PublicationService;
use Artman\SocialPublishing\Service\SocialAccountService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Message handlers. All the logic lives in PublicationRunner/PublicationService/SocialAccountService.
 */
final readonly class PublicationHandlers
{
    public function __construct(
        private PublicationRunner $runner,
        private PublicationService $publications,
        private SocialAccountService $accounts,
    ) {
    }

    #[AsMessageHandler]
    public function publish(PublishPublication $message): void
    {
        $this->runner->run($message->publicationId);
    }

    #[AsMessageHandler]
    public function dispatchDue(DispatchDuePublications $message): void
    {
        $this->publications->enqueueDue();
    }

    #[AsMessageHandler]
    public function recoverStuck(RecoverStuckPublications $message): void
    {
        $this->publications->recoverStuck();
    }

    #[AsMessageHandler]
    public function refreshTokens(RefreshSocialTokens $message): void
    {
        $this->accounts->refreshExpiringTokens();
    }
}
