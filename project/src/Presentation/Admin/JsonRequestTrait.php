<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use Symfony\Component\HttpFoundation\Request;

/**
 * Admin actions that serve both a plain form POST (redirect + flash) and fetch() from the gallery manager (JSON).
 */
trait JsonRequestTrait
{
    private static function wantsJson(Request $request): bool
    {
        return \in_array('application/json', $request->getAcceptableContentTypes(), true);
    }
}
