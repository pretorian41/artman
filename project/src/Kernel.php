<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        parent::boot();

        // Dates without an explicit zone (new \DateTimeImmutable(), Doctrine DATE columns, EasyAdmin, Intl)
        // follow the site's time zone on any server, whatever php.ini says.
        date_default_timezone_set($this->getContainer()->getParameter('app.timezone'));
    }
}
