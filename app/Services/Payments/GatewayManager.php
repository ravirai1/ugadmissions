<?php

namespace App\Services\Payments;

use App\Models\Setting;
use RuntimeException;

/**
 * The payment gateways the College uses (SBI ePay and BillDesk). Each payment remembers its gateway,
 * so status checks and callbacks always go back to the one the applicant paid through.
 */
class GatewayManager
{
    public const LABELS = [
        'sbi_epay' => 'SBI ePay',
        'billdesk' => 'BillDesk',
    ];

    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public static function label(?string $name): string
    {
        return self::LABELS[$name] ?? 'Payment gateway';
    }

    /** Gateways configured on this server (PAYMENT_GATEWAYS). */
    public function available(): array
    {
        return array_values(array_intersect(config('payment.gateways', []), array_keys(self::LABELS)));
    }

    /** Gateways applicants can choose now: configured and not switched off by the super admin. */
    public function enabled(): array
    {
        $off = (array) Setting::get('payment.disabled_gateways', []);

        return array_values(array_diff($this->available(), $off));
    }

    public function isEnabled(?string $name): bool
    {
        return in_array($name, $this->enabled(), true);
    }

    public function default(): ?string
    {
        return $this->enabled()[0] ?? null;
    }

    public function isFake(string $name): bool
    {
        return config("payment.$name.driver") === 'fake';
    }

    public function for(string $name): PaymentGateway
    {
        if (! isset(self::LABELS[$name])) {
            throw new RuntimeException("Unknown payment gateway [$name].");
        }

        return $this->resolved[$name] ??= $this->make($name);
    }

    private function make(string $name): PaymentGateway
    {
        $cfg = config("payment.$name");

        if ($cfg['driver'] === 'fake') {
            if (app()->environment('production')) {
                $env = $name === 'billdesk' ? 'BILLDESK_DRIVER=billdesk' : 'SBI_EPAY_DRIVER=sbi';
                throw new RuntimeException("The fake payment gateway cannot be used in production. Set $env.");
            }

            return new FakeGateway($name);
        }

        return match ($name) {
            'sbi_epay' => new SbiEpayGateway($cfg, new SbiEpayCrypto((string) $cfg['key'], (string) $cfg['cipher'])),
            'billdesk' => new BillDeskGateway($cfg, new BillDeskJws((string) $cfg['secret'], (string) $cfg['client_id'])),
        };
    }

    /** Where the gateway sends the applicant's browser back. */
    public static function returnRoute(string $name): string
    {
        return $name === 'billdesk' ? 'payment.billdesk.response' : 'payment.sbi.response';
    }

    /** Hosts our payment pages post forms to (for the Content-Security-Policy form-action). */
    public function formHosts(): array
    {
        $urls = [];
        foreach ($this->available() as $name) {
            if (! $this->isFake($name)) {
                $urls[] = $name === 'billdesk' ? config('payment.billdesk.redirect_url') : config('payment.sbi_epay.transaction_url');
            }
        }

        return array_values(array_unique(array_filter(array_map(function ($u) {
            $p = parse_url((string) $u);

            return isset($p['scheme'], $p['host']) ? $p['scheme'].'://'.$p['host'] : null;
        }, $urls))));
    }
}
