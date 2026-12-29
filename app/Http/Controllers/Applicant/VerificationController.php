<?php

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\ValidCaptcha;
use App\Services\MathCaptcha;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class VerificationController extends Controller
{
    /** "Didn't get the verification email?" from the login page, without logging in. */
    public function resendForm(MathCaptcha $captcha)
    {
        return view('auth.resend-verification', ['captcha' => $captcha->generate('resend')]);
    }

    public function resendGuest(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'captcha' => ['required', new ValidCaptcha('resend')],
        ]);

        $user = User::where('email', strtolower(trim($request->email)))->first();
        // One email per account every 2 minutes, so the form cannot be used to flood an inbox.
        if ($user && ! $user->hasVerifiedEmail() && Cache::add('verify-resend:'.$user->id, true, now()->addMinutes(2))) {
            $user->sendEmailVerificationNotification();
        }

        // Same message whether or not the account exists or is already verified, so emails cannot be enumerated.
        return back()->with('status', 'If that email is registered and not yet verified, a new verification link has been sent. It is valid for 60 minutes. Check your spam or junk folder too.');
    }

    public function notice(Request $request)
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route('applicant.dashboard')
            : view('auth.verify-email');
    }

    public function verify(EmailVerificationRequest $request)
    {
        $request->fulfill();

        return redirect()->route('applicant.dashboard')->with('status', 'Your email has been verified.');
    }

    public function resend(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('applicant.dashboard');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'A new verification link has been sent to '.$request->user()->email.'.');
    }
}
