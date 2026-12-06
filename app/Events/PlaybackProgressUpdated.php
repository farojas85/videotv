<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PlaybackProgressUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $profileId,
        public string $jellyfinItemId,
        public int $positionSeconds,
        public float $percentage,
        public bool $completed,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel("profile.{$this->profileId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'playback.progress';
    }
}
