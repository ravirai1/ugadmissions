<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ApplicantVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ResendVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_links_to_resend_and_link_is_sent_without_logging_in(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'new@example.com']);

        $this->get('/login')->assertOk()->assertSee(route('verification.resend'), false);
        $this->get('/email/resend')->assertOk()->assertSee('Resend Verification Link');

        $this->post('/email/resend', ['email' => 'New@Example.com', 'captcha' => 'test-pass'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'new verification link has been sent'));
        Notification::assertSentToTimes($user, ApplicantVerifyEmail::class, 1);

        // a second request within 2 minutes does not send another email
        $this->post('/email/resend', ['email' => 'new@example.com', 'captcha' => 'test-pass'])->assertSessionHas('status');
        Notification::assertSentToTimes($user, ApplicantVerifyEmail::class, 1);
    }

    public function test_unknown_or_verified_emails_get_the_same_message_and_no_email(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'done@example.com']);

        $this->post('/email/resend', ['email' => 'nobody@example.com', 'captcha' => 'test-pass'])->assertSessionHas('status');
        $a = session('status');
        $this->post('/email/resend', ['email' => 'done@example.com', 'captcha' => 'test-pass'])->assertSessionHas('status', $a);
        Notification::assertNothingSent();

        $this->post('/email/resend', ['email' => 'done@example.com', 'captcha' => '999'])->assertSessionHasErrors('captcha');
    }
}
