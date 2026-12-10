<?php

declare(strict_types=1);

namespace Artman\BulkImport\Service;

use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Enum\WorkImportStatus;
use Artman\BulkImport\Message\ImportWork;
use Artman\BulkImport\Repository\WorkImportRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The import gateway: validates a request, records it and queues it for the import worker.
 * Only cheap checks happen here (paths exist); reading the photos is the worker's job.
 */
final readonly class WorkImportService
{
    public function __construct(
        private WorkImportRepositoryInterface $imports,
        private ImportDirectory $directory,
        private ValidatorInterface $validator,
        private TranslatorInterface $translator,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        /** bulk_import.transport: Messenger transport of ImportWork; null — framework.messenger.routing */
        private ?string $transport = null,
    ) {
    }

    /**
     * @return array{WorkImport, bool} the import and whether it already existed (same externalId)
     *
     * @throws InvalidImportRequestException
     */
    public function submit(WorkImportRequest $request): array
    {
        $this->validate($request);

        if (null !== $request->externalId) {
            $existing = $this->imports->findByExternalId($request->externalId);
            if (null !== $existing) {
                if (WorkImportStatus::Failed === $existing->getStatus()) {
                    // The cause (missing or broken file) may be fixed by now: try again.
                    $existing->requeue();
                    $this->imports->save($existing);
                    $this->enqueue($existing);
                }

                return [$existing, true];
            }
        }

        $photos = array_values(array_unique(array_map(trim(...), $request->photos)));
        \assert([] !== $photos);
        $tags = array_values(array_unique(array_map(trim(...), $request->tags)));

        $import = new WorkImport(
            $photos,
            self::blankToNull($request->title),
            self::blankToNull($request->description),
            $tags,
            $request->date,
            self::blankToNull($request->externalId),
        );
        // Doctrine transport: the message is committed in the same database as the import record.
        $this->imports->save($import);
        $this->enqueue($import);
        $this->logger->info('Work import queued', ['importId' => $import->getId()->toRfc4122(), 'photos' => \count($photos)]);

        return [$import, false];
    }

    /**
     * @throws InvalidImportRequestException
     */
    private function validate(WorkImportRequest $request): void
    {
        $violations = [];
        foreach ($this->validator->validate($request) as $violation) {
            $violations[$violation->getPropertyPath() ?: 'params'][] = (string) $violation->getMessage();
        }

        if ([] === $violations) {
            foreach ($request->photos as $index => $path) {
                if (null === $this->directory->resolve($path)) {
                    $violations["photos[{$index}]"][] = $this->translator->trans('bulk_import.photo_not_found', ['{{ path }}' => $path], 'validators');
                }
            }
        }

        if ([] !== $violations) {
            throw new InvalidImportRequestException($violations);
        }
    }

    private function enqueue(WorkImport $import): void
    {
        $this->bus->dispatch(new ImportWork($import->getId()->toRfc4122()), null === $this->transport ? [] : [new TransportNamesStamp([$this->transport])]);
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
