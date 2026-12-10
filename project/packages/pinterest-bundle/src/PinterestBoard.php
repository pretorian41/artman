<?php

declare(strict_types=1);

namespace Artman\Pinterest;

final readonly class PinterestBoard
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
