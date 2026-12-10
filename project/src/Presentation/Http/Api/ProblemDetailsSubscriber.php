<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Errors under /api/ → RFC 9457 Problem Details (application/problem+json):
 *
 *     {"type": "about:blank", "title": "Not Found", "status": 404, "detail": "…"}
 *     {"type": "about:blank", "title": "Unprocessable Content", "status": 422, "detail": "…",
 *      "violations": [{"field": "perPage", "message": "…"}]}
 *
 * Texts use the api translation domain, in the language from ?locale (see LocaleFromPathListener).
 *
 * Priority -64: after exception logging (0), but before Symfony's HTML rendering (-128).
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -64)]
final readonly class ProblemDetailsSubscriber
{
    public const string CONTENT_TYPE = 'application/problem+json';

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

        // Explicit locale: for routing errors the translator is not yet synchronized with the request.
        $locale = $event->getRequest()->getLocale();
        $problem = [
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $this->detail($exception, $status, $locale),
        ];

        $validation = $exception->getPrevious();
        if ($validation instanceof ValidationFailedException) {
            $problem['detail'] = $this->translator->trans('problem.invalid_parameters', [], 'api', $locale);
            $problem['violations'] = array_map(
                static fn (ConstraintViolationInterface $v): array => ['field' => $v->getPropertyPath(), 'message' => (string) $v->getMessage()],
                iterator_to_array($validation->getViolations(), false),
            );
        }

        $response = new JsonResponse($problem, $status, $headers);
        $response->headers->set('Content-Type', self::CONTENT_TYPE);
        $response->headers->set('Content-Language', $event->getRequest()->getLocale());
        $response->headers->set('Cache-Control', 'no-store');
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        $event->setResponse($response);
        $event->stopPropagation();
    }

    private function detail(\Throwable $exception, int $status, string $locale): string
    {
        // Messages of our HTTP exceptions (api domain keys: "project.not_found" etc.) are meant for the client;
        // internal ones (routing, 5xx) are replaced with a generic text so as not to leak details.
        $previous = $exception->getPrevious();
        $isRouting = $previous instanceof ResourceNotFoundException || $previous instanceof MethodNotAllowedException;

        if ($status < 500 && $exception instanceof HttpExceptionInterface && !$isRouting && '' !== $exception->getMessage()) {
            return $this->translator->trans($exception->getMessage(), [], 'api', $locale);
        }

        return $this->translator->trans(match (true) {
            Response::HTTP_NOT_FOUND === $status => 'problem.not_found',
            Response::HTTP_METHOD_NOT_ALLOWED === $status => 'problem.method_not_allowed',
            $status >= 500 => 'problem.server_error',
            default => 'problem.bad_request',
        }, [], 'api', $locale);
    }
}
