<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * BillDesk Payments API v1.2.
 *
 * 1. Create Order (server to BillDesk, JWS) returns bdorderid and rdata.
 * 2. The browser is posted to BillDesk's payment page with merchantid, bdorderid and rdata.
 * 3. BillDesk posts transaction_response (JWS) back to the return URL, and to the webhook.
 * 4. Retrieve Transaction confirms the status server to server before a receipt is issued.
 *
 * Field names follow BillDesk's v1.2 integration document; confirm them against the kit BillDesk issues to the College.
 */
class BillDeskGateway implements PaymentGateway
{
    public function __construct(private array $cfg, private BillDeskJws $jws) {}

    public function requestForm(Payment $payment, string $returnUrl): array
    {
        $req = request();
        $res = $this->call($this->cfg['create_path'], [
            'mercid' => $this->cfg['merchant_id'],
            'orderid' => $payment->order_no,
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'order_date' => now('Asia/Kolkata')->format('Y-m-d\TH:i:sP'),
            'currency' => $this->cfg['currency'],
            'ru' => $returnUrl,
            'itemcode' => $this->cfg['item_code'],
            'additional_info' => [
                'additional_info1' => 'APP-'.$payment->application_id,
                'additional_info2' => $payment->purpose,
            ],
            'device' => [
                'init_channel' => 'internet',
                'ip' => (string) $req->ip(),
                'user_agent' => mb_substr((string) $req->userAgent(), 0, 250),
                'accept_header' => 'text/html',
            ],
        ]);

        $link = collect($res['links'] ?? [])->firstWhere('rel', 'redirect');
        $params = $link['parameters'] ?? [];
        if (($res['orderid'] ?? null) !== $payment->order_no || empty($params['bdorderid']) || empty($params['rdata'])) {
            Log::warning('BillDesk create order: unexpected reply', ['order' => $payment->order_no, 'reply' => $this->safe($res)]);
            throw new RuntimeException('BillDesk could not start the payment. Please try again or choose another payment option.');
        }

        return [
            'action' => $this->cfg['redirect_url'],
            'fields' => [
                'merchantid' => (string) ($params['mercid'] ?? $this->cfg['merchant_id']),
                'bdorderid' => (string) $params['bdorderid'],
                'rdata' => (string) $params['rdata'],
            ],
        ];
    }

    public function parseResponse(Request $request): ?GatewayResult
    {
        // Browser return posts transaction_response; the webhook posts the JWS as the raw body.
        $token = (string) ($request->input('transaction_response') ?: trim((string) $request->getContent()));
        $data = $token !== '' ? $this->jws->decode($token) : null;

        return $data ? $this->result($data) : null;
    }

    public function queryStatus(Payment $payment): ?GatewayResult
    {
        try {
            $data = $this->call($this->cfg['status_path'], ['mercid' => $this->cfg['merchant_id'], 'orderid' => $payment->order_no]);
        } catch (RuntimeException) {
            return null;
        }
        if (($data['orderid'] ?? null) !== $payment->order_no) {
            return null;
        }

        return $this->result($data);
    }

    /** auth_status: 0300 success, 0002 pending (waiting for the bank), 0399 / anything else failed. */
    public static function mapStatus(?string $code): string
    {
        return match ((string) $code) {
            '0300' => 'success',
            '0002' => 'pending',
            default => 'failed',
        };
    }

    private function result(array $d): GatewayResult
    {
        return new GatewayResult(
            orderNo: $d['orderid'] ?? null,
            status: self::mapStatus($d['auth_status'] ?? null),
            amount: isset($d['amount']) ? (float) $d['amount'] : null,
            gatewayRef: $d['transactionid'] ?? null,
            bankRef: $d['bank_ref_no'] ?? null,
            payMode: $d['payment_method_type'] ?? null,
            gatewayStatus: isset($d['auth_status']) ? 'auth_status '.$d['auth_status'].(isset($d['transaction_error_type']) ? ' '.$d['transaction_error_type'] : '') : null,
            reason: $d['transaction_error_desc'] ?? null,
            merchantId: $d['mercid'] ?? null,
        );
    }

    /** POSTs a signed request and returns the verified reply. */
    private function call(string $path, array $payload): array
    {
        try {
            $res = Http::withHeaders([
                'Content-Type' => 'application/jose',
                'Accept' => 'application/jose',
                'BD-Traceid' => Str::upper(Str::random(20)),
                'BD-Timestamp' => now('Asia/Kolkata')->format('YmdHis'),
            ])->timeout($this->cfg['timeout'])->withBody($this->jws->encode($payload), 'application/jose')
                ->post(rtrim($this->cfg['base_url'], '/').$path);
        } catch (\Throwable $e) {
            Log::warning('BillDesk request failed', ['path' => $path, 'error' => $e->getMessage()]);
            throw new RuntimeException('BillDesk is not reachable right now.');
        }

        $data = $this->jws->decode(trim($res->body()));
        if ($data === null) {
            Log::warning('BillDesk reply could not be verified', ['path' => $path, 'http' => $res->status()]);
            throw new RuntimeException('BillDesk sent a reply that could not be verified.');
        }
        if (! $res->successful()) {
            Log::warning('BillDesk error', ['path' => $path, 'http' => $res->status(), 'reply' => $this->safe($data)]);
            throw new RuntimeException('BillDesk reported an error: '.($data['message'] ?? $data['error_code'] ?? $res->status()));
        }

        return $data;
    }

    private function safe(array $d): array
    {
        return array_intersect_key($d, array_flip(['status', 'error_type', 'error_code', 'message', 'orderid']));
    }
}
