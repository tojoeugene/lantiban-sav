<?php

use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Database\Factories\AttachmentFactory;
use Illuminate\Support\Facades\Queue;

it('queues one fetch job per pending attachment, and only those, however often it runs', function () {
    Queue::fake();
    $message = Message::factory()->create();
    $pending = AttachmentFactory::new()->pending()->count(3)->create(['message_id' => $message->id]);
    AttachmentFactory::new()->stored('2026/12/x')->create(['message_id' => $message->id]);
    AttachmentFactory::new()->failed()->create(['message_id' => $message->id]);

    foreach ([1, 2] as $run) {
        $this->artisan('sav:fetch-pending-attachments')
            ->expectsOutput('3 pièce(s) jointe(s) en attente mise(s) en file.')
            ->assertSuccessful();
    }

    Queue::assertPushed(FetchTelegramAttachment::class, 3);
    Queue::assertPushedOn('default', FetchTelegramAttachment::class, fn (FetchTelegramAttachment $job): bool => $pending->pluck('id')->contains($job->attachmentId));
    expect(Attachment::query()->count())->toBe(5);
});

it('has nothing to queue when no attachment is pending', function () {
    Queue::fake();

    $this->artisan('sav:fetch-pending-attachments')
        ->expectsOutput('0 pièce(s) jointe(s) en attente mise(s) en file.')
        ->assertSuccessful();

    Queue::assertNothingPushed();
});
