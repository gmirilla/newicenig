<?php

use App\Enums\EmailLogStatus;
use App\Listeners\LogOutgoingMail;
use App\Models\EmailLog;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

uses(RefreshDatabase::class);

function fakeOutgoingEmail(string $to, string $subject): Email
{
    return (new Email)
        ->from('from@example.com')
        ->to($to)
        ->subject($subject)
        ->text('body');
}

function fakeSentMessage(Email $email): SentMessage
{
    $envelope = new Envelope(new Address('from@example.com'), [new Address($email->getTo()[0]->getAddress())]);

    return new SentMessage(new SymfonySentMessage($email, $envelope));
}

function fakeQueueJob(): MockInterface
{
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('uuid')->andReturn((string) Str::uuid());

    return $job;
}

it('marks a single queued send sent, matching the existing one-message-per-job behavior', function () {
    $listener = new LogOutgoingMail;
    $job = fakeQueueJob();

    $listener->handleJobProcessing(new JobProcessing('database', $job));

    $email = fakeOutgoingEmail('a@example.com', 'Hello A');
    $listener->handleMessageSending(new MessageSending($email, ['__laravel_mailable' => 'App\Mail\Fake']));

    $listener->handleMessageSent(new MessageSent(fakeSentMessage($email), []));
    $listener->handleJobProcessed(new JobProcessed('database', $job));

    $log = EmailLog::first();
    expect($log->status)->toBe(EmailLogStatus::Sent);
    expect($log->to)->toBe(['a@example.com']);
});

it('closes each log correctly when a single job sends more than one message', function () {
    $listener = new LogOutgoingMail;
    $job = fakeQueueJob();

    $listener->handleJobProcessing(new JobProcessing('database', $job));

    $emailA = fakeOutgoingEmail('a@example.com', 'Hello A');
    $listener->handleMessageSending(new MessageSending($emailA, ['__laravel_mailable' => 'App\Mail\Fake']));
    $listener->handleMessageSent(new MessageSent(fakeSentMessage($emailA), []));

    $emailB = fakeOutgoingEmail('b@example.com', 'Hello B');
    $listener->handleMessageSending(new MessageSending($emailB, ['__laravel_mailable' => 'App\Mail\Fake']));
    $listener->handleMessageSent(new MessageSent(fakeSentMessage($emailB), []));

    $listener->handleJobProcessed(new JobProcessed('database', $job));

    $logA = EmailLog::where('to', 'like', '%a@example.com%')->first();
    $logB = EmailLog::where('to', 'like', '%b@example.com%')->first();

    // Before the fix, only the most-recently-opened log (B) would ever be
    // closed by MessageSent/JobProcessed — A would stay stuck on "Sending"
    // forever, since the single scalar id would already point at B's log
    // id by the time A's MessageSent fired.
    expect($logA->status)->toBe(EmailLogStatus::Sent);
    expect($logB->status)->toBe(EmailLogStatus::Sent);
});

it('fails every message still open when the job throws partway through sending several', function () {
    $listener = new LogOutgoingMail;
    $job = fakeQueueJob();

    $listener->handleJobProcessing(new JobProcessing('database', $job));

    $emailA = fakeOutgoingEmail('a@example.com', 'Hello A');
    $listener->handleMessageSending(new MessageSending($emailA, ['__laravel_mailable' => 'App\Mail\Fake']));
    $listener->handleMessageSent(new MessageSent(fakeSentMessage($emailA), []));

    // B starts sending, but the job throws before MessageSent fires for it.
    $emailB = fakeOutgoingEmail('b@example.com', 'Hello B');
    $listener->handleMessageSending(new MessageSending($emailB, ['__laravel_mailable' => 'App\Mail\Fake']));

    $listener->handleJobFailed(new JobFailed('database', $job, new Exception('SMTP connection refused')));

    $logA = EmailLog::where('to', 'like', '%a@example.com%')->first();
    $logB = EmailLog::where('to', 'like', '%b@example.com%')->first();

    expect($logA->status)->toBe(EmailLogStatus::Sent);
    expect($logB->status)->toBe(EmailLogStatus::Failed);
    expect($logB->error)->toBe('SMTP connection refused');
});

it("resets open logs at the start of each job, so a leftover open log from one job can't be closed by a later job's events", function () {
    $listener = new LogOutgoingMail;

    // Job one opens a log but — for whatever reason — never fires
    // MessageSent/JobProcessed/JobFailed for it (e.g. the worker crashed).
    $jobOne = fakeQueueJob();
    $listener->handleJobProcessing(new JobProcessing('database', $jobOne));
    $emailA = fakeOutgoingEmail('a@example.com', 'Hello A');
    $listener->handleMessageSending(new MessageSending($emailA, ['__laravel_mailable' => 'App\Mail\Fake']));

    // Job two starts — its own JobProcessing must reset the tracked state,
    // not inherit job one's still-open id.
    $jobTwo = fakeQueueJob();
    $listener->handleJobProcessing(new JobProcessing('database', $jobTwo));
    $emailB = fakeOutgoingEmail('b@example.com', 'Hello B');
    $listener->handleMessageSending(new MessageSending($emailB, ['__laravel_mailable' => 'App\Mail\Fake']));
    $listener->handleMessageSent(new MessageSent(fakeSentMessage($emailB), []));
    $listener->handleJobProcessed(new JobProcessed('database', $jobTwo));

    $logA = EmailLog::where('to', 'like', '%a@example.com%')->first();
    $logB = EmailLog::where('to', 'like', '%b@example.com%')->first();

    // A is correctly left stranded on "Sending" (a genuine gap noted in the
    // class docblock — a crashed worker has no event to catch) rather than
    // being wrongly marked Sent by job two's completion.
    expect($logA->status)->toBe(EmailLogStatus::Sending);
    expect($logB->status)->toBe(EmailLogStatus::Sent);
});
