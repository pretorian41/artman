<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Application\Media\Message\GenerateImageVariants;
use App\Domain\Catalog\Repository\ProjectImageRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * One-off after deploying responsive images: queues WebP variants for photos processed earlier.
 * The work is done by messenger-worker; running the command again only picks up what is still missing.
 */
#[AsCommand(name: 'app:media:generate-variants', description: 'Queue WebP variants for images processed before they existed')]
final readonly class GenerateImageVariantsCommand
{
    public function __construct(
        private ProjectImageRepositoryInterface $images,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $ids = $this->images->findIdsWithoutVariants();
        foreach ($ids as $id) {
            $this->bus->dispatch(new GenerateImageVariants($id));
        }

        $io->success(\sprintf('Queued %d image(s).', \count($ids)));

        return Command::SUCCESS;
    }
}
