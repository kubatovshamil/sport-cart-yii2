<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;

final readonly class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $body,
        public array $headers = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     * @throws JsonException
     */
    public static function json(int $status, array $data, array $headers = []): self
    {
        return new self(
            status: $status,
            body: json_encode(
                $data,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ),
            headers: ['Content-Type' => 'application/json; charset=utf-8'] + $headers,
        );
    }

    public static function html(string $body): self
    {
        return new self(
            status: 200,
            body: $body,
            headers: ['Content-Type' => 'text/html; charset=utf-8'],
        );
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name.': '.$value);
        }

        echo $this->body;
    }
}
