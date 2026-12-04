<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Request
{
    public function __construct(
        public string $method,
        public string $path,
        public string $body,
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            $path = '/';
        }

        $path = rtrim($path, '/');

        if ($path === '') {
            $path = '/';
        }

        return new self(
            method: strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            path: $path,
            body: (string) file_get_contents('php://input'),
        );
    }
}
