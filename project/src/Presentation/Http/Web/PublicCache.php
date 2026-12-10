<?php

declare(strict_types=1);

namespace App\Presentation\Http\Web;

use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP caching of public pages.
 *
 * The shared cache (Symfony HttpCache in prod) keeps a page for 5 min, the browser for 1 min.
 * Changes made in the admin panel become visible within 5 min at most.
 */
final class PublicCache
{
    public const int SHARED_MAX_AGE = 300;
    public const int BROWSER_MAX_AGE = 60;

    /**
     * @template T of Response
     *
     * @param T $response
     *
     * @return T
     */
    public static function apply(Response $response, int $sharedMaxAge = self::SHARED_MAX_AGE): Response
    {
        $response->setPublic();
        $response->setMaxAge(self::BROWSER_MAX_AGE);
        $response->setSharedMaxAge($sharedMaxAge);

        return $response;
    }
}
