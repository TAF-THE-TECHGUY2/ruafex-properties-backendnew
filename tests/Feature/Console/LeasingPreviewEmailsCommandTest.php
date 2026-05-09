<?php

namespace Tests\Feature\Console;

use App\Notifications\Leasing\DocumentUpdateRequestedNotification;
use App\Notifications\Leasing\LeasePacketSentNotification;
use App\Notifications\Leasing\MoveInCompletedNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LeasingPreviewEmailsCommandTest extends TestCase
{
    public function test_it_sends_all_three_preview_emails_to_the_target_inbox(): void
    {
        Notification::fake();

        $this->artisan('leasing:send-preview-emails', [
            'email' => 'preview@example.com',
        ])->assertSuccessful();

        Notification::assertSentOnDemand(
            DocumentUpdateRequestedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === 'preview@example.com',
        );

        Notification::assertSentOnDemand(
            LeasePacketSentNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === 'preview@example.com',
        );

        Notification::assertSentOnDemand(
            MoveInCompletedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === 'preview@example.com',
        );
    }
}
