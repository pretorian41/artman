<?php

declare(strict_types=1);

namespace Artman\Instagram;

final class Hashtags
{
    /**
     * "acrylic, #Painting  art #acrylic" → "#acrylic #Painting #art".
     */
    public static function normalize(string $input): string
    {
        $tags = [];
        foreach (preg_split('/[\s,;]+/u', $input, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $raw) {
            $tag = preg_replace('/[^\p{L}\p{N}_]/u', '', ltrim($raw, '#')) ?? '';
            if ('' !== $tag) {
                $tags[mb_strtolower($tag)] ??= '#'.$tag;
            }
        }

        return implode(' ', $tags);
    }

    public static function count(string $normalized): int
    {
        return '' === $normalized ? 0 : \count(explode(' ', $normalized));
    }
}
