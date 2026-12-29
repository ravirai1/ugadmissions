<?php

use App\Http\Middleware\AdminSession;
use App\Http\Middleware\DetectAttacks;
use App\Http\Middleware\EnsureIpNotBlocked;
use App\Http\Middleware\LogActivity;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(DetectAttacks::class); // before routing, so probes of unknown paths are caught too
        // AuthenticateSession: changing or resetting a password signs that account out on every other device.
        $middleware->web(append: [AuthenticateSession::class, SecurityHeaders::class, LogActivity::class]);

        $middleware->alias([
            'ip.allowed' => EnsureIpNotBlocked::class,
            'admin.session' => AdminSession::class,
            'role' => RequireRole::class,
        ]);

        // Unauthenticated users go to the right login page for their area.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is(config('admissions.admin_path').'*')
            ? route('admin.login')
            : route('login'));

        $middleware->redirectUsersTo(fn (Request $request) => $request->is(config('admissions.admin_path').'*')
            ? route('admin.dashboard')
            : route('applicant.dashboard'));

        // SBI ePay and BillDesk post back to these from the bank; verified by decrypting the gateway response instead.
        // The local test gateway page is reached the same way (an auto-posted form from the payment page).
        $middleware->validateCsrfTokens(except: ['payment/sbi/response', 'payment/sbi/push', 'payment/billdesk/response', 'payment/billdesk/webhook', 'payment/fake', 'webhooks/ses']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // a forged or expired form is saved on the threats page; the visitor still gets the normal 419 page
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            app(DetectAttacks::class)->noteCsrf($request);

            return null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
