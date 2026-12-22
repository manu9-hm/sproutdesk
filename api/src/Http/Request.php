<?php
declare(strict_types=1);

namespace SproutDesk\Http;

final class Request
{
    /** The signed-in user, filled in by App before a protected handler runs. */
    public array $user = [];

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly ?string $token = null,
    ) {}

    public static function fromGlobals(): self
    {
        $raw = file_get_contents('php://input') ?: '';
        $body = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($body)) {
            throw new HttpError(400, 'The request body must be a JSON object.');
        }
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        return new self(
            $_SERVER['REQUEST_METHOD'],
            parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/',
            $_GET,
            $body,
            preg_match('/^Bearer ([a-f0-9]{64})$/', $header, $match) ? $match[1] : null,
        );
    }
}
