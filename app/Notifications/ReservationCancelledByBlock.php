<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ReservationCancelledByBlock extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private string $resource,
        private string $startsAt,
        private string $endsAt,
        private string $reason,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'resource' => $this->resource,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'reason' => $this->reason,
        ];
    }
}
