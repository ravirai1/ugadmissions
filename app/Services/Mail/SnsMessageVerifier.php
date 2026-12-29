<?php

namespace App\Services\Mail;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Checks that a message really came from Amazon SNS: the signing certificate must be served by an
 * sns.<region>.amazonaws.com host over HTTPS, and the message signature must verify against it.
 */
class SnsMessageVerifier
{
    private const KEYS = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    public static function isAmazonUrl(?string $url, bool $pem = false): bool
    {
        $p = parse_url((string) $url);
        if (($p['scheme'] ?? '') !== 'https' || ! preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', $p['host'] ?? '') || isset($p['port']) || isset($p['user'])) {
            return false;
        }

        return ! $pem || str_ends_with($p['path'] ?? '', '.pem');
    }

    public function verify(array $m): bool
    {
        $type = $m['Type'] ?? '';
        if (! isset(self::KEYS[$type], $m['Signature'], $m['SigningCertURL']) || ! self::isAmazonUrl($m['SigningCertURL'], pem: true)) {
            return false;
        }

        $string = '';
        foreach (self::KEYS[$type] as $key) {
            if (array_key_exists($key, $m)) {
                $string .= $key."\n".$m[$key]."\n";
            }
        }

        $cert = $this->certificate($m['SigningCertURL']);
        $sig = base64_decode((string) $m['Signature'], true);
        if (! $cert || $sig === false) {
            return false;
        }
        $algo = ($m['SignatureVersion'] ?? '1') === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        return openssl_verify($string, $sig, $cert, $algo) === 1;
    }

    private function certificate(string $url): ?string
    {
        $pem = Cache::remember('sns.cert.'.sha1($url), now()->addDay(), function () use ($url) {
            try {
                $res = Http::timeout(10)->withOptions(['allow_redirects' => false])->get($url);
            } catch (\Throwable $e) {
                Log::warning('Could not fetch SNS signing certificate', ['url' => $url, 'error' => $e->getMessage()]);

                return '';
            }

            return $res->successful() && str_contains($res->body(), 'BEGIN CERTIFICATE') ? $res->body() : '';
        });

        return $pem !== '' && openssl_pkey_get_public($pem) ? $pem : null;
    }
}
