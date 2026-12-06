<?php
declare(strict_types=1);

namespace Tests\Support;

/** Tiny cookie-keeping HTTP client (curl) for black-box tests; never follows redirects. */
final class HttpClient
{
    /** @var array<string,string> */
    public array $cookies = [];

    public function __construct(private string $base)
    {
    }

    public function get(string $path, array $headers = []): HttpResponse
    {
        return $this->request('GET', $path, null, $headers);
    }

    public function post(string $path, array $data, array $headers = []): HttpResponse
    {
        return $this->request('POST', $path, http_build_query($data), $headers);
    }

    /** GET $page, then POST $data to $action with that page's CSRF token. */
    public function submit(string $page, array $data, ?string $action = null): HttpResponse
    {
        $token = $this->get($page)->csrfToken();
        return $this->post($action ?? strtok($page, '?'), ['_token' => $token] + $data);
    }

    public function request(string $method, string $path, ?string $body = null, array $headers = []): HttpResponse
    {
        $ch = curl_init($this->base . '/' . ltrim($path, '/'));
        $h = $headers;
        if ($this->cookies) {
            $h[] = 'Cookie: ' . implode('; ', array_map(static fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        }
        if ($body !== null) {
            $h[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 120, CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            throw new \RuntimeException('HTTP request failed: ' . curl_error($ch));
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headerText = substr((string) $raw, 0, $headerSize);
        $resp = new HttpResponse($status, $headerText, substr((string) $raw, $headerSize));
        foreach ($resp->headerValues('set-cookie') as $c) {
            [$pair] = explode(';', $c, 2);
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            if ($v === '' || $v === 'deleted') {
                unset($this->cookies[trim($k)]);
            } else {
                $this->cookies[trim($k)] = trim($v);
            }
        }
        return $resp;
    }
}
