<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Rules\ValidCaptcha;
use App\Services\Helpdesk;
use App\Services\MathCaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Applicant side of the helpdesk: chat for logged-in applicants, and a query form for anyone.
 */
class HelpController extends Controller
{
    public function __construct(private Helpdesk $helpdesk) {}

    public function index(Request $request)
    {
        return $request->user()?->hasVerifiedEmail() ? redirect()->route('help.chat') : redirect()->route('help.query');
    }

    public function queryForm(Request $request, MathCaptcha $captcha)
    {
        return view('help.query', ['captcha' => $captcha->generate('help'), 'user' => $request->user()]);
    }

    public function submitQuery(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'mobile' => ['nullable', 'digits:10'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
            'attachment' => Helpdesk::attachmentRules(),
            'captcha' => ['required', new ValidCaptcha('help')],
        ], ['attachment.mimes' => 'The screenshot must be a JPG or PNG image.', 'attachment.mimetypes' => 'The screenshot must be a JPG or PNG image.']);

        $ticket = $this->helpdesk->openQuery($data + ['user_id' => $request->user()?->id], $request->file('attachment'), $request->ip());

        $msg = "Thank you. Your query number is {$ticket->ticket_no}. We will reply to {$ticket->email}.";

        return $ticket->user_id
            ? redirect()->route('help.mine.show', $ticket)->with('status', $msg)
            : redirect()->route('help.query')->with('status', $msg.' Keep the number: you can check the status under Track your query.');
    }

    public function chat(Request $request)
    {
        $ticket = $this->helpdesk->chatFor($request->user());
        $ticket?->update(['unread_for_user' => false]);

        return view('help.chat', [
            'ticket' => $ticket,
            'messages' => $ticket ? $ticket->messages()->get() : collect(),
            'past' => Ticket::where('user_id', $request->user()->id)->where('status', Ticket::CLOSED)->latest('id')->limit(5)->get(),
        ]);
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'attachment' => Helpdesk::attachmentRules(),
        ], ['attachment.mimes' => 'Screenshots must be JPG or PNG images.']);

        $msg = $this->helpdesk->userMessage($request->user(), $data['message'], $request->file('attachment'), $request->ip());

        return $request->expectsJson() ? response()->json(['ok' => true, 'id' => $msg->id]) : redirect()->route('help.chat');
    }

    /** New messages since ?after=id (polled by the chat page). */
    public function messages(Request $request)
    {
        $ticket = $this->helpdesk->chatFor($request->user());
        if (! $ticket) {
            return response()->json(['messages' => []]);
        }
        $ticket->update(['unread_for_user' => false]);

        return response()->json(['messages' => $ticket->messages()->where('id', '>', $request->integer('after'))->get()->map(fn (TicketMessage $m) => [
            'id' => $m->id,
            'mine' => $m->sender === 'user',
            'sender' => $m->senderLabel(),
            'body' => $m->body,
            'time' => $m->created_at->timezone('Asia/Kolkata')->format('d M, h:i A'),
            'attachment' => $m->attachment_path ? route('help.attachment', $m) : null,
        ])]);
    }

    public function attachment(Request $request, TicketMessage $message)
    {
        $t = $message->ticket;
        abort_unless($message->attachment_path && ($t->user_id === $request->user()->id || ($t->channel === 'query' && $t->email === strtolower($request->user()->email))), 404);

        return Storage::disk('documents')->response($message->attachment_path, null, [
            'Content-Type' => $message->attachment_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /* ---- Queries sent from the form: list, status and replies ---- */

    public function myQueries(Request $request)
    {
        $user = $request->user();

        return view('help.mine', [
            'tickets' => $this->mineQuery($request)->withCount('messages')->latest('id')->get(),
            'user' => $user,
        ]);
    }

    public function myQuery(Request $request, Ticket $ticket)
    {
        abort_unless($this->mineQuery($request)->whereKey($ticket->id)->exists(), 404);
        $ticket->update(['unread_for_user' => false]);

        return view('help.show', ['ticket' => $ticket->load('messages.ticket'), 'action' => $ticket->status === Ticket::CLOSED ? null : route('help.mine.reply', $ticket), 'attachmentRoute' => 'help.attachment']);
    }

    public function followUp(Request $request, Ticket $ticket)
    {
        abort_unless($this->mineQuery($request)->whereKey($ticket->id)->exists() && $ticket->status !== Ticket::CLOSED, 404);
        $data = $request->validate(['message' => ['required', 'string', 'min:2', 'max:3000'], 'attachment' => Helpdesk::attachmentRules()],
            ['attachment.mimes' => 'The screenshot must be a JPG or PNG image.', 'attachment.mimetypes' => 'The screenshot must be a JPG or PNG image.']);
        if (! $ticket->user_id) {
            $ticket->update(['user_id' => $request->user()->id]); // a query sent before logging in, with the same email
        }
        $this->helpdesk->followUp($ticket, $data['message'], $request->file('attachment'));

        return redirect()->route('help.mine.show', $ticket)->with('status', 'Message sent. The helpdesk will reply by email.');
    }

    public function trackForm()
    {
        return view('help.track');
    }

    /** Query number + the email it was sent from; opens a signed status link (no login needed). */
    public function track(Request $request)
    {
        $data = $request->validate(['ticket_no' => ['required', 'string', 'max:20'], 'email' => ['required', 'email']]);
        $ticket = Ticket::where('channel', 'query')->where('ticket_no', strtoupper(trim($data['ticket_no'])))
            ->where('email', strtolower(trim($data['email'])))->first();
        if (! $ticket) {
            return back()->withInput()->withErrors(['ticket_no' => 'No query matches this number and email address.']);
        }

        return redirect()->to(URL::temporarySignedRoute('help.track.show', now()->addHours(12), $ticket));
    }

    public function trackShow(Ticket $ticket)
    {
        abort_unless($ticket->channel === 'query', 404);

        return view('help.show', ['ticket' => $ticket->load('messages.ticket'), 'action' => null, 'attachmentRoute' => null]);
    }

    /** Queries sent from the form by this applicant: while logged in, or earlier from the same email address. */
    private function mineQuery(Request $request)
    {
        $u = $request->user();

        return Ticket::where('channel', 'query')->where(fn ($w) => $w->where('user_id', $u->id)->orWhere('email', strtolower($u->email)));
    }
}
