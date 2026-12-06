<?php

namespace App\Jobs;

use App\Services\JellyfinClientService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReportJellyfinProgressJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $jellyfinItemId,
        public int $positionTicks,
        public bool $completed,
        public bool $isPaused,
        public ?string $playSessionId = null,
    ) {}

    public function handle(JellyfinClientService $jellyfin): void
    {
        if ($this->completed) {
            $jellyfin->reportPlaybackStopped(
                $this->jellyfinItemId,
                $this->positionTicks,
                $this->playSessionId
            );
        } else {
            $jellyfin->reportPlaybackProgress(
                $this->jellyfinItemId,
                $this->positionTicks,
                $this->isPaused,
                $this->playSessionId
            );
        }
    }
}
