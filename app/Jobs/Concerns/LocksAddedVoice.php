<?php

namespace App\Jobs\Concerns;

use DateTimeInterface;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * One job at a time for an added voice: removing one waits for a take still
 * being made, so a voice DeepInfra makes late always has a row to be deleted
 * through. A job that had to wait is put back on the queue, which counts as
 * an attempt, so attempts are limited by time instead.
 *
 * On SQS the queue's visibility timeout must be at least $timeout, or a job
 * still running is delivered again (and only put back, as it holds the lock).
 */
trait LocksAddedVoice
{
    // Five DeepInfra calls at ClonedVoiceClient's timeout, ffmpeg and storage:
    // a worker killed before they give up would keep the lock.
    public int $timeout = 900;

    public bool $failOnTimeout = true;

    public int $maxExceptions = 1;

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("added-voice:{$this->voiceRowId}"))
                ->shared()
                ->releaseAfter(30)
                ->expireAfter($this->timeout + 60),
        ];
    }

    // Counted from when it was queued, so it has to outlast a busy queue.
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }
}
