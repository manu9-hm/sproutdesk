<?php
declare(strict_types=1);

namespace SproutDesk\Http;

use RuntimeException;

/** Thrown anywhere in the app; turned into a JSON error response in App. */
final class HttpError extends RuntimeException
{
    /** @param array<string,string> $fields messages keyed by input name */
    public function __construct(public readonly int $status, string $message, public readonly array $fields = [])
    {
        parent::__construct($message);
    }
}
