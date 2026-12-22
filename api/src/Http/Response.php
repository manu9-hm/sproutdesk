<?php
declare(strict_types=1);

namespace SproutDesk\Http;

final class Response
{
    public function __construct(public readonly mixed $data, public readonly int $status = 200) {}

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
