<?php
declare(strict_types=1);

namespace Ayu\Core;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $route,
        private readonly array $query,
        private readonly array $post,
        private readonly array $files,
        public readonly string $ip,
        public readonly string $userAgent,
    ) {
    }

    public static function fromGlobals(): self
    {
        $route = is_string($_GET['r'] ?? null) ? $_GET['r'] : 'dashboard';
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            preg_replace('/[^a-z0-9_.\/-]/', '', strtolower($route)) ?: 'dashboard',
            $_GET,
            $_POST,
            $_FILES,
            (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'),
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        );
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /** Trimmed string from POST (or GET when $fromQuery). Arrays are rejected. */
    public function input(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    public function query(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    public function int(string $key, bool $fromQuery = false): int
    {
        $raw = $fromQuery ? $this->query($key) : $this->input($key);
        return ctype_digit($raw) ? (int) $raw : 0;
    }

    public function bool(string $key): bool
    {
        return in_array($this->post[$key] ?? '', ['1', 'on', 'yes', 'true'], true);
    }

    /** @return array<mixed> */
    public function array(string $key): array
    {
        $value = $this->post[$key] ?? [];
        return is_array($value) ? $value : [];
    }

    public function all(): array
    {
        return $this->post;
    }

    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) && isset($file['error']) && !is_array($file['error']) ? $file : null;
    }
}
