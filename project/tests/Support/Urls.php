<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * URLs shared by three or more test classes.
 */
final class Urls
{
    public const string ADMIN_DASHBOARD_URL = '/admin';

    /** Instagram profile from tests/DataFixtures/Catalog/public.yaml (site settings). */
    public const string INSTAGRAM_PROFILE_URL = 'https://instagram.com/test';
}
