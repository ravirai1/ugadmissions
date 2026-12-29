<?php

namespace App\Notifications;

use App\Models\CallLetter;
use App\Support\InterviewInstructions;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CallLetterIssued extends Notification
{
    public function __construct(public CallLetter $letter) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->letter;

        $mail = (new MailMessage)
            ->subject(($l->isOnline() ? 'Online interview' : 'Interview')." call letter: {$l->course->name} – St. Stephen's College")
            ->greeting('Dear '.$notifiable->name.',')
            ->line('You are called for the '.($l->isOnline() ? 'online ' : '')."interview for **{$l->course->name}**.");

        if ($l->isOnline()) {
            $mail->line('Date: **'.$l->interview_date->format('l, d M Y')."**  \nTime: **{$l->reporting_time}**  \nPlatform: {$l->venue}".($l->meeting_link ? "  \nMeeting link: {$l->meeting_link}" : ''));
        } else {
            $mail->line('Date: **'.$l->interview_date->format('l, d M Y')."**  \nReporting time: **{$l->reporting_time}**  \nVenue: {$l->venue}")
                ->line('Print your call letter (it has a QR code for the attendance desk) and bring it with your original documents and a photo ID.');
        }

        $mail->line('**Instructions**');
        foreach (InterviewInstructions::lines($l->mode) as $i => $line) {
            $mail->line(($i + 1).'. '.$line);
        }

        return $mail->action('Open call letter', route('applicant.call-letter', $l))
            ->line("Call letter no.: {$l->letter_no}");
    }
}
