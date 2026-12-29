<?php

namespace App\Services\Payments;

/**
 * BillDesk signs requests and responses as compact JWS with HMAC-SHA256 (HS256) and the merchant's secret key.
 * Only HS256 is accepted when reading, so a token cannot switch to "none" or another algorithm.
 */
class BillDeskJws
{
    public function __construct(private string $secret, private string $clientId) {}

    public function encode(array $payload): string
    {
        $head = $this->b64(json_encode(['alg' => 'HS256', 'clientid' => $this->clientId], JSON_UNESCAPED_SLASHES));
        $body = $this->b64(json_encode($payload, JSON_UNESCAPED_SLASHES));

        return "$head.$body.".$this->b64(hash_hmac('sha256', "$head.$body", $this->secret, true));
    }

    public function decode(string $jws): ?array
    {
        if ($this->secret === '') {
            return null;
        }
        $parts = explode('.', trim($jws));
        if (count($parts) !== 3) {
            return null;
        }
        [$head, $body, $sig] = $parts;
        $header = json_decode((string) $this->unb64($head), true);
        if (($header['alg'] ?? null) !== 'HS256') {
            return null;
        }
        if (! hash_equals($this->b64(hash_hmac('sha256', "$head.$body", $this->secret, true)), $sig)) {
            return null;
        }
        $data = json_decode((string) $this->unb64($body), true);

        return is_array($data) ? $data : null;
    }

    private function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private function unb64(string $s): string|false
    {
        return base64_decode(strtr($s, '-_', '+/'), true);
    }
}
