<?php

declare(strict_types=1);

namespace Componenta\Clock\Exception;

use Componenta\Clock\Internal\DiagnosticPreview;
use InvalidArgumentException;
use Throwable;

/**
 * Exception thrown when an invalid timezone is provided.
 */
final class InvalidTimezoneException extends InvalidArgumentException
{
    public function __construct(
        public readonly string $timezone,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf("Invalid timezone '%s'", DiagnosticPreview::of($timezone)),
            0,
            $previous,
        );
    }
}