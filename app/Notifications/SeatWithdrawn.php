<?php

namespace App\Notifications;

use App\Models\SeatOffer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirms to the candidate that their seat was withdrawn (by them, or by the admissions office on their request). */
class SeatWithdrawn extends Notification
{
    public function __construct(public SeatOffer $offer) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->offer;
        $when = $o->withdrawn_at->timezone('Asia/Kolkata')->format('d M Y, h:i A');

        return (new MailMessage)
            ->subject("Seat withdrawn: {$o->course->name} – St. Stephen's College")
            ->greeting('Dear '.$notifiable->name.',')
            ->line("Your seat in **{$o->course->name}** (offer no. {$o->offer_no}) was withdrawn on {$when} IST"
                .($o->withdrawn_by ? ' by the admissions office on your request.' : ' from your account.'))
            ->line('The seat will be offered to the next candidate. A withdrawn seat cannot be restored, and you will not be considered again in later rounds.')
            ->line('If you did not ask for this, contact the admissions office at once at '.config('admissions.contact.email').'.')
            ->action('Open your dashboard', route('applicant.dashboard'));
    }
}
