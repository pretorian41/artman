<?php

declare(strict_types=1);

namespace Artman\BulkImport\Rpc;

use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Repository\WorkImportRepositoryInterface;
use Artman\BulkImport\Service\InvalidImportRequestException;
use Artman\BulkImport\Service\WorkImportRequest;
use Artman\BulkImport\Service\WorkImportService;
use Artman\BulkImport\Target\ImportTargetInterface;
use Artman\BulkImport\Text;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * JSON-RPC 2.0 gateway for the bulk photo import ("Authorization: Bearer <bulk_import.rpc_token>"); the path comes
 * from the application's import of @BulkImportBundle/config/routes.php (e.g. POST /api/rpc).
 *
 * Methods:
 * - works.import       {photos: [path…], title?, description?, tags?: [..], date?, externalId?} → import status;
 *                      only queues the work, the import worker creates a draft;
 * - works.importStatus {jobId} | {externalId} → import status.
 *
 * Batches (an array of requests, up to MAX_BATCH) and notifications (no "id") are supported. Error messages are
 * translated into ?locale (uk by default), codes follow the JSON-RPC spec.
 */
#[AsController]
final readonly class JsonRpcController
{
    public const int MAX_BATCH = 500;

    public function __construct(
        private WorkImportService $service,
        private WorkImportRepositoryInterface $imports,
        private TranslatorInterface $translator,
        private ImportTargetInterface $target,
        private LoggerInterface $logger,
        /** bulk_import.rpc_token; empty — the gateway is closed */
        #[\SensitiveParameter]
        private string $token,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if ('' === $this->token || !hash_equals('Bearer '.$this->token, (string) $request->headers->get('Authorization'))) {
            // No token configured = the gateway is closed.
            return $this->respond($this->error(null, new RpcError(RpcError::UNAUTHORIZED, 'rpc.unauthorized')), Response::HTTP_UNAUTHORIZED);
        }

        try {
            $payload = json_decode($request->getContent(), true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->respond($this->error(null, new RpcError(RpcError::PARSE_ERROR, 'rpc.parse_error')));
        }

        if (!\is_array($payload) || !array_is_list($payload) || [] === $payload) {
            $response = \is_array($payload) && !array_is_list($payload)
                ? $this->call($payload)
                : $this->error(null, new RpcError(RpcError::INVALID_REQUEST, 'rpc.invalid_request'));

            return null === $response ? new Response(status: Response::HTTP_NO_CONTENT) : $this->respond($response);
        }

        if (\count($payload) > self::MAX_BATCH) {
            return $this->respond($this->error(null, new RpcError(RpcError::INVALID_REQUEST, 'rpc.batch_too_large', ['max' => self::MAX_BATCH])));
        }

        $responses = array_values(array_filter(array_map($this->call(...), $payload)));

        return [] === $responses ? new Response(status: Response::HTTP_NO_CONTENT) : $this->respond($responses);
    }

    /**
     * One request of the (batch) payload; null for a notification.
     *
     * @return ?array<string, mixed>
     */
    private function call(mixed $call): ?array
    {
        $id = \is_array($call) && \array_key_exists('id', $call) && (\is_string($call['id']) || \is_int($call['id']) || null === $call['id']) ? $call['id'] : null;
        $isNotification = \is_array($call) && !\array_key_exists('id', $call);

        try {
            if (!\is_array($call) || '2.0' !== ($call['jsonrpc'] ?? null) || !\is_string($call['method'] ?? null)
                || (\array_key_exists('params', $call) && !\is_array($call['params']))) {
                throw new RpcError(RpcError::INVALID_REQUEST, 'rpc.invalid_request');
            }
            /** @var array<mixed> $params */
            $params = $call['params'] ?? [];

            $result = match ($call['method']) {
                'works.import' => $this->import($params),
                'works.importStatus' => $this->status($params),
                default => throw new RpcError(RpcError::METHOD_NOT_FOUND, 'rpc.method_not_found', ['method' => $call['method']]),
            };
        } catch (RpcError $e) {
            return $isNotification ? null : $this->error($id, $e);
        } catch (InvalidImportRequestException $e) {
            return $isNotification ? null : $this->error($id, new RpcError(RpcError::INVALID_PARAMS, 'rpc.invalid_params', data: ['violations' => $e->violations]));
        } catch (\Throwable $e) {
            $this->logger->error('JSON-RPC call failed', ['method' => \is_array($call) ? ($call['method'] ?? null) : null, 'exception' => $e]);

            return $isNotification ? null : $this->error($id, new RpcError(RpcError::INTERNAL_ERROR, 'rpc.internal_error'));
        }

        return $isNotification ? null : ['jsonrpc' => '2.0', 'result' => $result, 'id' => $id];
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>
     */
    private function import(array $params): array
    {
        $request = new WorkImportRequest();
        $request->photos = self::strings($params, 'photos');
        $request->title = self::string($params, 'title');
        $request->description = self::string($params, 'description');
        $request->tags = self::strings($params, 'tags');
        $request->date = self::string($params, 'date');
        $request->externalId = self::string($params, 'externalId');

        [$import, $existing] = $this->service->submit($request);

        return $this->describe($import) + ['existing' => $existing];
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>
     */
    private function status(array $params): array
    {
        $jobId = self::string($params, 'jobId');
        $externalId = self::string($params, 'externalId');
        $import = match (true) {
            null !== $jobId && Uuid::isValid($jobId) => $this->imports->findById(Uuid::fromString($jobId)),
            null !== $externalId => $this->imports->findByExternalId($externalId),
            default => throw new RpcError(RpcError::INVALID_PARAMS, 'rpc.status_params'),
        };

        return $this->describe($import ?? throw new RpcError(RpcError::NOT_FOUND, 'rpc.import_not_found'));
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(WorkImport $import): array
    {
        $draft = $import->getDraft();

        return [
            'jobId' => $import->getId()->toRfc4122(),
            'externalId' => $import->getExternalId(),
            'status' => strtolower($import->getStatus()->value),
            'draftId' => $draft?->getId()->toRfc4122(),
            'draftUrl' => null === $draft ? null : $this->target->draftUrl($draft),
            'skippedPhotos' => $import->getSkippedPaths(),
            'error' => $import->getError()?->trans($this->translator),
            'createdAt' => self::utc($import->getCreatedAt()),
            'finishedAt' => null === $import->getFinishedAt() ? null : self::utc($import->getFinishedAt()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string|int|null $id, RpcError $error): array
    {
        $body = ['code' => $error->getCode(), 'message' => $this->translator->trans($error->messageKey, $error->parameters, Text::DOMAIN)];
        if (null !== $error->data) {
            $body['data'] = $error->data;
        }

        return ['jsonrpc' => '2.0', 'error' => $body, 'id' => $id];
    }

    /**
     * @param array<mixed> $body
     */
    private function respond(array $body, int $status = Response::HTTP_OK): JsonResponse
    {
        $response = new JsonResponse($body, $status);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return $response;
    }

    /** Timestamps are always in UTC, whether just created or read back from the database. */
    private static function utc(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }

    /**
     * @param array<mixed> $params
     */
    private static function string(array $params, string $key): ?string
    {
        $value = $params[$key] ?? null;
        if (null !== $value && !\is_string($value)) {
            throw new RpcError(RpcError::INVALID_PARAMS, 'rpc.string_expected', ['field' => $key]);
        }

        return $value;
    }

    /**
     * @param array<mixed> $params
     *
     * @return list<string>
     */
    private static function strings(array $params, string $key): array
    {
        $value = $params[$key] ?? [];
        if (!\is_array($value) || !array_is_list($value) || $value !== array_filter($value, is_string(...))) {
            throw new RpcError(RpcError::INVALID_PARAMS, 'rpc.list_expected', ['field' => $key]);
        }

        /** @var list<string> $value */
        return $value;
    }
}
