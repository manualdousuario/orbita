<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Visual for a reaction type: a coloured disc with a symbolic glyph, picked by the type's emoji.
 *
 * Keyed by emoji rather than slug because the emoji is what the admin sets and what
 * production shares across installs; slugs are free-form. An unknown emoji falls back
 * to the emoji itself on a neutral disc.
 */
final class ReactionIcon
{
    /** @var array<string, array{color: string, glyph?: string, face?: string}> */
    private const MAP = [
        '👍' => ['color' => '#2d5ebd', 'glyph' => 'heroicon-s-hand-thumb-up'],
        '❤' => ['color' => '#c42e4c', 'glyph' => 'heroicon-s-heart'],
        '😂' => ['color' => '#2a8e4e', 'face' => 'grin'],
        '💡' => ['color' => '#d29c20', 'glyph' => 'heroicon-s-light-bulb'],
        '🤔' => ['color' => '#6f45be', 'face' => 'neutral'],
    ];

    /** @return array{color: string, glyph?: string, face?: string}|null */
    public static function for(?string $emoji): ?array
    {
        return self::MAP[self::normalize($emoji)] ?? null;
    }

    public static function color(?string $emoji): ?string
    {
        return self::for($emoji)['color'] ?? null;
    }

    public static function isLike(?string $emoji): bool
    {
        return self::normalize($emoji) === '👍';
    }

    /** Drops variation selectors and skin tones so "❤️" and "❤" match. */
    private static function normalize(?string $emoji): string
    {
        return (string) preg_replace('/[\x{FE0E}\x{FE0F}\x{1F3FB}-\x{1F3FF}]/u', '', trim((string) $emoji));
    }
}
