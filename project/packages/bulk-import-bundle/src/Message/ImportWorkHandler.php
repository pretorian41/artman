<?php

declare(strict_types=1);

namespace Artman\BulkImport\Message;

use Artman\BulkImport\Date\WorkDateDetector;
use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Repository\WorkImportRepositoryInterface;
use Artman\BulkImport\Service\ImportDirectory;
use Artman\BulkImport\Target\ImportDraft;
use Artman\BulkImport\Target\ImportFailedException;
use Artman\BulkImport\Target\ImportPhoto;
use Artman\BulkImport\Target\ImportTargetInterface;
use Artman\BulkImport\Text;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Import worker: one WorkImport → one draft in the application (ImportTargetInterface).
 *
 * - idempotent: only a QUEUED import is taken (atomic claim), a redelivered message does nothing;
 * - photos already in the application (same SHA-256) are skipped; if all are, nothing is created (DUPLICATE);
 * - the target creates the draft all or nothing; a failure is recorded with its reason (FAILED), and resubmitting
 *   the request with the same externalId retries it;
 * - the collection is only read.
 */
#[AsMessageHandler]
final readonly class ImportWorkHandler
{
    private const int TITLE_MAX = 120;

    public function __construct(
        private WorkImportRepositoryInterface $imports,
        private ImportDirectory $directory,
        private ImportTargetInterface $target,
        private WorkDateDetector $dates,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ImportWork $message): void
    {
        $import = Uuid::isValid($message->importId) ? $this->imports->claim(Uuid::fromString($message->importId)) : null;
        if (null === $import) {
            return;
        }

        $context = ['importId' => $message->importId];
        try {
            $this->import($import);
            $this->logger->info('Work imported', $context + ['status' => $import->getStatus()->value]);
        } catch (ImportFailedException $e) {
            $import->fail($e->text);
            $this->logger->warning('Work import failed: '.$e->getMessage(), $context);
        } catch (\Throwable $e) {
            $import->fail(Text::import('import.unexpected_error', ['class' => $e::class]));
            $this->logger->error('Work import failed with unexpected error', $context + ['exception' => $e]);
        }

        $this->imports->save($import);
    }

    /**
     * @throws ImportFailedException
     */
    private function import(WorkImport $import): void
    {
        // Every requested photo; the same file twice counts once.
        $photos = [];
        foreach ($import->getPaths() as $path) {
            $file = $this->directory->resolve($path);
            $hash = null === $file ? false : hash_file('sha256', $file);
            if (null === $file || false === $hash) {
                throw new ImportFailedException(Text::import('import.file_missing', ['path' => $path]));
            }
            $photos[$hash] ??= new ImportPhoto($file, $path, $hash);
        }

        $existing = $this->target->findByPhotoHashes(array_map('strval', array_keys($photos)));
        $new = array_values(array_diff_key($photos, $existing));
        if ([] === $new) {
            $import->markDuplicate(array_values($existing)[0] ?? null);

            return;
        }
        $skipped = array_values(array_map(static fn (ImportPhoto $p): string => $p->path, array_intersect_key($photos, $existing)));

        $date = $this->dates->detect(
            $import->getRequestedDate(),
            array_map(static fn (ImportPhoto $p): string => $p->path, $new),
            array_map(static fn (ImportPhoto $p): string => $p->file, $new),
        );

        $draft = $this->target->createDraft(new ImportDraft(
            title: $import->getTitle() ?? self::title($import),
            description: $import->getDescription(),
            tags: $import->getTags(),
            photos: $new,
            date: $date,
        ));

        $import->complete($draft, $skipped);
    }

    /** The first line of the description, otherwise the cover's file name made readable. */
    private static function title(WorkImport $import): string
    {
        $line = trim(strtok((string) $import->getDescription(), "\n") ?: '');
        if ('' === $line) {
            $line = trim((string) preg_replace('/[\s_\-]+/u', ' ', pathinfo($import->getPaths()[0], \PATHINFO_FILENAME)));
        }
        if (mb_strlen($line) > self::TITLE_MAX) {
            $cut = mb_substr($line, 0, self::TITLE_MAX);
            $line = preg_replace('/[\s,.;:\x{2014}-]+$/u', '', mb_substr($cut, 0, mb_strrpos($cut, ' ') ?: self::TITLE_MAX)).'…';
        }

        return mb_strtoupper(mb_substr($line, 0, 1)).mb_substr($line, 1);
    }
}
