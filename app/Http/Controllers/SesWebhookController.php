<?php

namespace App\Http\Controllers;

use App\Models\EmailSuppression;
use App\Services\Mail\SnsMessageVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Amazon SES bounce and complaint notifications, delivered through an SNS topic.
 * Permanent bounces and complaints go on the suppression list so the portal stops emailing them.
 */
class SesWebhookController extends Controller
{
    public function __invoke(Request $request, SnsMessageVerifier $verifier)
    {
        $m = json_decode($request->getContent(), true);
        if (! is_array($m) || ! $verifier->verify($m)) {
            Log::warning('Rejected SES/SNS webhook: bad signature', ['ip' => $request->ip()]);

            return response('Invalid', 403);
        }

        $topic = (string) config('mail.ses_events.topic_arn');
        if ($topic === '' || ! hash_equals($topic, (string) ($m['TopicArn'] ?? ''))) {
            Log::warning('Rejected SES/SNS webhook: unknown topic', ['topic' => $m['TopicArn'] ?? null]);

            return response('Unknown topic', 403);
        }

        if ($m['Type'] === 'SubscriptionConfirmation') {
            if (SnsMessageVerifier::isAmazonUrl($m['SubscribeURL'] ?? null)) {
                Http::timeout(10)->get($m['SubscribeURL']);
                Log::info('Confirmed SES/SNS subscription', ['topic' => $topic]);
            }

            return response('OK');
        }

        if ($m['Type'] === 'Notification') {
            $this->handle(json_decode((string) $m['Message'], true) ?: []);
        }

        return response('OK');
    }

    private function handle(array $n): void
    {
        $type = $n['notificationType'] ?? $n['eventType'] ?? null;
        $msgId = $n['mail']['messageId'] ?? null;

        if ($type === 'Bounce' && ($n['bounce']['bounceType'] ?? '') === 'Permanent') {
            foreach ($n['bounce']['bouncedRecipients'] ?? [] as $r) {
                if (filter_var($r['emailAddress'] ?? null, FILTER_VALIDATE_EMAIL)) {
                    EmailSuppression::add($r['emailAddress'], 'bounce', trim(($n['bounce']['bounceSubType'] ?? '').' '.($r['diagnosticCode'] ?? '')), $msgId);
                }
            }
        } elseif ($type === 'Complaint') {
            foreach ($n['complaint']['complainedRecipients'] ?? [] as $r) {
                if (filter_var($r['emailAddress'] ?? null, FILTER_VALIDATE_EMAIL)) {
                    EmailSuppression::add($r['emailAddress'], 'complaint', $n['complaint']['complaintFeedbackType'] ?? null, $msgId);
                }
            }
        }
        // Transient bounces (mailbox full and the like) and deliveries are not acted on.
    }
}
