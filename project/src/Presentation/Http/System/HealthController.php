<?php

declare(strict_types=1);

namespace App\Presentation\Http\System;

use App\Infrastructure\Health\HealthChecker;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Service endpoint for the Docker healthcheck, post-deployment checks and uptime monitoring.
 *
 *     200 {"status": "ok"}        — everything works
 *     200 {"status": "degraded"}  — the site works, but background processes have a problem (warnings)
 *     503 {"status": "fail"}      — the DB or storage is unavailable
 *
 * The response contains no internal details (only boolean flags and warning codes).
 */
final readonly class HealthController
{
    public function __construct(
        private HealthChecker $healthChecker,
    ) {
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $checks = $this->healthChecker->check();
        $healthy = !\in_array(false, $checks, true);
        $warnings = $healthy ? $this->healthChecker->warnings() : [];

        $response = new JsonResponse(
            [
                'status' => $healthy ? ([] === $warnings ? 'ok' : 'degraded') : 'fail',
                'checks' => $checks,
                'warnings' => $warnings,
            ],
            $healthy ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
        );
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
