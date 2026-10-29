<?php

namespace App\Listeners;

use App\Enums\EmailLogStatus;
use App\Models\EmailLog;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Symfony\Component\Mime\Address;

/**
 * Records every outgoing email into `email_logs` so the admin panel can show
 * delivery status and resend a failed one. Each `handle*` method below is
 * auto-discovered by Laravel's zero-config event discovery (on by default —
 * see `Illuminate\Foundation\Application::configure()`, which calls
 * `withEvents()`) purely from its name and typed parameter; nothing needs to
 * register this class anywhere.
 *
 * Correlates a message's `MessageSending` with whatever happens next —
 * `MessageSent` (success), or the enclosing queue job's `JobFailed` — via a
 * FIFO queue of "currently open" log ids, scoped to the current job (or, for
 * mail sent outside a queue — not `ShouldQueue` — the current request;
 * `handleJobProcessing` only resets it per queued job, so it just keeps
 * growing in that case, but nothing in this app sends more than one
 * unqueued message per request today).
 *
 * This used to track a single scalar id, on the assumption a job never
 * sends more than one message. That happens to hold for every mailable and
 * notification in this app today — each is `ShouldQueue`, and Laravel
 * dispatches a `ShouldQueue` send as its own separate job rather than
 * running it inline, so no two sends ever share a job. But that's an
 * invariant of today's code, not of this listener, and a single scalar
 * would silently break the moment it stopped holding (a job that loops
 * sending several messages, or a future non-queued mailable sent alongside
 * another): every log but the last would stay stuck on "Sending" forever,
 * since only the most recently opened id would ever get closed. Mail sends
 * complete synchronously in the order they start, so the oldest open log is
 * always the one the next `MessageSent`/`JobProcessed`/`JobFailed` belongs
 * to — a queue, not a single value, so each one is closed correctly
 * regardless of how many fire per job.
 *
 * A synchronous (non-queued) failure has no `JobFailed` event to catch it —
 * it will stay "Sending"; check the application log for those.
 */
class LogOutgoingMail
{
    /** @var array<int, int> */
    protected static array $openLogIds = [];

    public function handleJobProcessing(JobProcessing $event): void
    {
        static::$openLogIds = [];
    }

    public function handleMessageSending(MessageSending $event): void
    {
        $type = $event->data['__laravel_notification'] ?? $event->data['__laravel_mailable'] ?? null;

        if (! $type) {
            return;
        }

        static::$openLogIds[] = EmailLog::create([
            'type' => $type,
            'to' => $this->addressesFrom($event->message->getTo()),
            'subject' => $event->message->getSubject(),
            'status' => EmailLogStatus::Sending,
        ])->id;
    }

    public function handleMessageSent(MessageSent $event): void
    {
        $this->markSent(array_shift(static::$openLogIds));
    }

    public function handleJobProcessed(JobProcessed $event): void
    {
        // Safety net for a send that completed without MessageSent firing —
        // shouldn't normally happen, but closes out anything still open
        // rather than leaving it stuck on "Sending" forever.
        foreach (static::$openLogIds as $id) {
            $this->markSent($id);
        }

        static::$openLogIds = [];
    }

    public function handleJobFailed(JobFailed $event): void
    {
        foreach (static::$openLogIds as $id) {
            EmailLog::whereKey($id)->update([
                'status' => EmailLogStatus::Failed,
                'error' => $event->exception->getMessage(),
                'failed_at' => now(),
                'failed_job_uuid' => $event->job->uuid(),
            ]);
        }

        static::$openLogIds = [];
    }

    protected function markSent(?int $id): void
    {
        if (! $id) {
            return;
        }

        EmailLog::whereKey($id)->update([
            'status' => EmailLogStatus::Sent,
            'sent_at' => now(),
        ]);
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, string>
     */
    protected function addressesFrom(array $addresses): array
    {
        return collect($addresses)->map(fn ($address) => $address->getAddress())->all();
    }
}
