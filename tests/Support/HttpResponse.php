<?php
declare(strict_types=1);

namespace Tests\Support;

final class HttpResponse
{
    public function __construct(public int $status, public string $headers, public string $body)
    {
    }

    /** @return list<string> */
    public function headerValues(string $name): array
    {
        preg_match_all('/^' . preg_quote($name, '/') . ':\s*(.*)$/mi', $this->headers, $m);
        return array_map('trim', $m[1]);
    }

    public function header(string $name): ?string
    {
        return $this->headerValues($name)[0] ?? null;
    }

    public function location(): ?string
    {
        $l = $this->header('location');
        return $l === null ? null : (string) preg_replace('#^https?://[^/]+#', '', $l);
    }

    public function csrfToken(): string
    {
        if (!preg_match('/name="_token" value="([^"]+)"/', $this->body, $m)) {
            throw new \RuntimeException("No CSRF token in response (HTTP {$this->status}).");
        }
        return html_entity_decode($m[1]);
    }

    public function input(string $name): ?string
    {
        return preg_match('/name="' . preg_quote($name, '/') . '" value="([^"]*)"/', $this->body, $m) ? html_entity_decode($m[1]) : null;
    }
}
