<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\EmailSuppression;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SesEmailTest extends TestCase
{
    use RefreshDatabase;

    private const TOPIC = 'arn:aws:sns:ap-south-1:123456789012:ses-events';

    private const CERT_URL = 'https://sns.ap-south-1.amazonaws.com/SimpleNotificationService-test.pem';

    private $key;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.ses_events.topic_arn' => self::TOPIC]);

        // A throwaway key pair standing in for Amazon's SNS signing certificate.
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $this->key);
        openssl_x509_export(openssl_csr_sign($csr, null, $this->key, 1), $pem);
        Http::fake([self::CERT_URL => Http::response($pem), 'https://sns.ap-south-1.amazonaws.com/?Action=ConfirmSubscription*' => Http::response('ok')]);
    }

    private function sns(string $type, array $fields): array
    {
        $m = ['Type' => $type, 'MessageId' => 'm-'.uniqid(), 'TopicArn' => self::TOPIC, 'Timestamp' => now()->toIso8601String(), 'SignatureVersion' => '2', 'SigningCertURL' => self::CERT_URL] + $fields;
        $keys = $type === 'Notification' ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'] : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
        $str = '';
        foreach ($keys as $k) {
            if (array_key_exists($k, $m)) {
                $str .= $k."\n".$m[$k]."\n";
            }
        }
        openssl_sign($str, $sig, $this->key, OPENSSL_ALGO_SHA256);

        return $m + ['Signature' => base64_encode($sig)];
    }

    private function postSns(array $m)
    {
        return $this->call('POST', '/webhooks/ses', [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode($m));
    }

    private function bounce(string $email, string $type = 'Permanent'): array
    {
        return $this->sns('Notification', ['Message' => json_encode([
            'notificationType' => 'Bounce',
            'bounce' => ['bounceType' => $type, 'bounceSubType' => 'General', 'bouncedRecipients' => [['emailAddress' => $email, 'diagnosticCode' => 'smtp; 550 5.1.1 user unknown']]],
            'mail' => ['messageId' => 'ses-1'],
        ])]);
    }

    public function test_signed_permanent_bounce_and_complaint_are_suppressed(): void
    {
        $this->postSns($this->bounce('Gone@Example.com'))->assertOk();
        $this->postSns($this->bounce('full@example.com', 'Transient'))->assertOk();
        $this->postSns($this->sns('Notification', ['Message' => json_encode([
            'eventType' => 'Complaint', 'complaint' => ['complainedRecipients' => [['emailAddress' => 'spam@example.com']], 'complaintFeedbackType' => 'abuse'],
        ])]))->assertOk();

        $this->assertTrue(EmailSuppression::isSuppressed('gone@example.com'));
        $this->assertTrue(EmailSuppression::isSuppressed('spam@example.com'));
        $this->assertFalse(EmailSuppression::isSuppressed('full@example.com'));
    }

    public function test_forged_or_foreign_messages_are_rejected(): void
    {
        $m = $this->bounce('victim@example.com');
        $m['Message'] = str_replace('victim', 'other', $m['Message']); // tampered after signing
        $this->postSns($m)->assertForbidden();

        $this->postSns(['SigningCertURL' => 'https://evil.example.com/cert.pem'] + $this->bounce('victim@example.com'))->assertForbidden();

        config(['mail.ses_events.topic_arn' => 'arn:aws:sns:ap-south-1:123456789012:other']);
        $this->postSns($this->bounce('victim@example.com'))->assertForbidden();

        $this->assertDatabaseCount('email_suppressions', 0);
    }

    public function test_subscription_is_confirmed_only_on_amazon_hosts(): void
    {
        $url = 'https://sns.ap-south-1.amazonaws.com/?Action=ConfirmSubscription&Token=abc';
        $this->postSns($this->sns('SubscriptionConfirmation', ['Message' => 'confirm', 'SubscribeURL' => $url, 'Token' => 'abc']))->assertOk();
        Http::assertSent(fn ($r) => $r->url() === $url);

        $this->postSns($this->sns('SubscriptionConfirmation', ['Message' => 'confirm', 'SubscribeURL' => 'https://evil.example.com/x', 'Token' => 'abc']))->assertOk();
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil.example.com'));
    }

    public function test_suppressed_addresses_are_not_emailed(): void
    {
        EmailSuppression::add('gone@example.com', 'bounce');

        Mail::raw('hello', fn ($m) => $m->to('gone@example.com')->subject('One'));
        Mail::raw('hello', fn ($m) => $m->to(['gone@example.com', 'ok@example.com'])->subject('Two'));

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $to = array_map(fn ($a) => $a->getAddress(), $sent[0]->getOriginalMessage()->getTo());
        $this->assertSame(['ok@example.com'], $to);
        $this->assertSame(2, EmailSuppression::first()->blocked_count);
    }

    public function test_super_admin_email_page_test_mail_and_suppression_list(): void
    {
        $base = '/'.config('admissions.admin_path').'/email';
        $make = fn ($role) => Admin::create(['name' => 'Staff', 'email' => $role.'@ststephens.edu', 'password' => 'Str0ng@Passw0rd', 'role' => $role, 'is_active' => true, 'must_change_password' => false]);
        $as = fn ($a) => $this->actingAs($a, 'admin')->withSession(['admin_otp_verified' => true, 'admin_last_activity' => time()]);
        $super = $make(Roles::SUPER_ADMIN);

        $as($make(Roles::ADMIN))->get($base)->assertForbidden();
        $as($super)->get($base)->assertOk()->assertSee('Suppression list')->assertSee(route('webhooks.ses'));

        $as($super)->post("$base/test")->assertSessionHas('status', fn ($s) => str_contains($s, 'Test email sent'));
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());

        $as($super)->post("$base/suppressions", ['email' => 'Someone@Example.com'])->assertSessionHas('status');
        $row = EmailSuppression::firstOrFail();
        $this->assertSame('someone@example.com', $row->email);
        $as($super)->delete("$base/suppressions/{$row->id}")->assertSessionHas('status');
        $this->assertFalse(EmailSuppression::isSuppressed('someone@example.com'));
    }
}
