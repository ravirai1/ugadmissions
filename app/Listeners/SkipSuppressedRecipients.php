<?php

namespace App\Listeners;

use App\Models\EmailSuppression;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * Removes bounced and complained addresses from every outgoing email, and cancels the email if nobody is left.
 * Repeated bounces get an SES account put under review, so this keeps the College's sending reputation safe.
 */
class SkipSuppressedRecipients
{
    public function handle(MessageSending $event): bool
    {
        $message = $event->message;
        $removed = [];

        foreach (['To', 'Cc', 'Bcc'] as $field) {
            $list = $message->{'get'.$field}();
            $keep = array_filter($list, function (Address $a) use (&$removed) {
                if (EmailSuppression::isSuppressed($a->getAddress())) {
                    $removed[] = EmailSuppression::normalise($a->getAddress());

                    return false;
                }

                return true;
            });
            if (count($keep) !== count($list)) {
                $message->getHeaders()->remove($field);
                if ($keep) {
                    $message->{strtolower($field)}(...array_values($keep));
                }
            }
        }

        if (! $removed) {
            return true;
        }

        EmailSuppression::whereIn('email', $removed)->update(['last_blocked_at' => now()]);
        EmailSuppression::whereIn('email', $removed)->increment('blocked_count');
        Log::info('Email not sent to suppressed address(es)', ['to' => $removed, 'subject' => $message->getSubject()]);

        return (bool) ($message->getTo() || $message->getCc() || $message->getBcc());
    }
}
