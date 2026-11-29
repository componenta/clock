<?php

declare(strict_types=1);

namespace Componenta\Clock\Internal;

/** @internal Bounded single-line representation of untrusted diagnostic input. */
final class DiagnosticPreview
{
    private const int MAX_LENGTH = 50;

    private function __construct() {}

    public static function of(string $value): string
    {
        // Invalid UTF-8 must not reach the message as raw bytes. Preserve
        // the original value separately in the exception's public fields.
        if (preg_match('//u', $value) !== 1) {
            $preview = strlen($value) > self::MAX_LENGTH
                ? substr($value, 0, self::MAX_LENGTH - 3) . '...'
                : $value;

            return addcslashes($preview, "\0..\37\177..\377");
        }

        if (mb_strlen($value, 'UTF-8') > self::MAX_LENGTH) {
            $value = mb_substr($value, 0, self::MAX_LENGTH - 3, 'UTF-8') . '...';
        }

        // Escape ASCII and Unicode controls, including line separators.
        // JSON encoding a single code point keeps the escaping independent
        // of the application's global multibyte configuration.
        return preg_replace_callback(
            '/[\x00-\x1f\x7f-\x9f\x{2028}\x{2029}]/u',
            static fn (array $match): string => substr(json_encode($match[0], JSON_THROW_ON_ERROR), 1, -1),
            $value,
        ) ?? addcslashes($value, "\0..\37\177..\377");
    }
}
