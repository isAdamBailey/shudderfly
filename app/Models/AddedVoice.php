<?php

namespace App\Models;

use App\Jobs\DiscardAddedVoiceTakes;
use App\Jobs\MakeAddedVoice;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * A voice an admin added from a sample (GLOSSARY.md, docs/adr/0002).
 * App\Support\ClonedVoices decides when it may be picked and spoken in.
 *
 * Each recording is a take. A new one is the pending take until MakeAddedVoice
 * finishes it: a voice's first take then goes live, and a replacement waits to
 * be accepted while the live one keeps speaking. A take no longer wanted goes
 * on the discarded list until DiscardAddedVoiceTakes has deleted its files and
 * its voice at DeepInfra.
 */
class AddedVoice extends Model
{
    use HasFactory;

    /** The pending take is being made. */
    public const MAKING = 'making';

    /** Nothing is being made: ready to listen to, offer or accept. */
    public const READY = 'ready';

    /** Making the pending take failed; `failure` says why. */
    public const FAILED = 'failed';

    /** Being removed: the row goes once every take has been discarded. */
    public const REMOVING = 'removing';

    /** Why a take failed, as messages.ai_voice.added.failure.<code>. */
    public const FAILURE_SAMPLE = 'sample';

    public const FAILURE_REJECTED = 'rejected';

    public const FAILURE_QUOTA = 'quota';

    public const FAILURE_PROVIDER = 'provider';

    public const FAILURE_OTHER = 'other';

    private const STUCK_MINUTES = 60;

    /** The container key of this request's (or job's) offered voices. */
    public const OFFERED = 'added-voices.offered';

    protected $guarded = ['id'];

    protected $attributes = ['offered' => false, 'discard_failed' => false];

    protected $casts = [
        'offered' => 'boolean',
        'discarded' => 'array',
        'discard_failed' => 'boolean',
        'consented_at' => 'datetime',
        'pending_consented_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // After the commit, so nothing keeps a list read before it.
        $forget = fn () => DB::afterCommit(fn () => app()->forgetInstance(self::OFFERED));
        static::saved($forget);
        static::deleted($forget);
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /** A key that no built-in voice has and that a rename never changes. */
    public static function newKey(): string
    {
        return 'added-'.Str::lower((string) Str::ulid());
    }

    public static function newTake(): string
    {
        return (string) Str::uuid();
    }

    /**
     * Voices anyone may pick, in the order they were added. Read them through
     * app(self::OFFERED), which asks once per request.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOffered(Builder $query): void
    {
        $query->where('offered', true)->whereNotNull('voice_id')->orderBy('id');
    }

    /**
     * Changes the latest version of row $id under a lock, so a request and a
     * job can't overwrite each other, and saves it. Null when it is gone.
     * Whatever it discards, or a removal it starts, is queued to be deleted.
     *
     * @param  Closure(self): mixed  $change
     */
    public static function change(int $id, Closure $change): ?self
    {
        $toDelete = false;

        $voice = DB::transaction(function () use ($id, $change, &$toDelete) {
            $voice = self::lockForUpdate()->find($id);

            if ($voice) {
                $discarded = count($voice->discarded ?? []);
                $change($voice);
                $toDelete = count($voice->discarded ?? []) > $discarded
                    || ($voice->status === self::REMOVING && $voice->isDirty('status'));
                $voice->save();
            }

            return $voice;
        });

        if ($toDelete) {
            $voice->dispatchDiscard();
        }

        return $voice;
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** Whether the pending take is being made, and is still $take. */
    public function isMaking(string $take): bool
    {
        return $this->status === self::MAKING && $this->pending_take === $take;
    }

    /**
     * Being made for so long that its job must have been lost. Making it
     * again is harmless if not: one job at a time, from the last finished step.
     */
    public function isStuck(): bool
    {
        return $this->status === self::MAKING && $this->unchangedForLong();
    }

    private function unchangedForLong(): bool
    {
        return $this->updated_at->lt(now()->subMinutes(self::STUCK_MINUTES));
    }

    /** Whether there is anything still to delete: a take, or the whole voice. */
    private function hasToDelete(): bool
    {
        return $this->discarded || $this->status === self::REMOVING;
    }

    /** Whether something couldn't be deleted, and waits to be tried again. */
    public function notRemoved(): bool
    {
        return $this->discard_failed && $this->hasToDelete();
    }

    /** Whether a job is expected to change this voice soon. */
    public function inProgress(): bool
    {
        return ($this->status === self::MAKING || ($this->hasToDelete() && ! $this->discard_failed))
            && ! $this->unchangedForLong();
    }

    /** Whether retrying would go on with something: making it, or deleting. */
    public function canRetry(): bool
    {
        return $this->status === self::FAILED || $this->isStuck()
            || ($this->hasToDelete() && ($this->discard_failed || $this->unchangedForLong()));
    }

    public function canReplace(): bool
    {
        return in_array($this->status, [self::READY, self::FAILED], true);
    }

    public function hasReplacement(): bool
    {
        return $this->status === self::READY && $this->pending_voice_id !== null;
    }

    /** A new take, whose speaker agreed to it just now. */
    public function startTake(string $take): void
    {
        $this->discard($this->pending_take, $this->pending_voice_id);
        $this->pending_take = $take;
        $this->pending_voice_id = null;
        $this->pending_consented_at = now();
        $this->status = self::MAKING;
        $this->failure = null;
    }

    /** The pending take becomes the live one. */
    public function acceptPending(): void
    {
        $this->discard($this->take, $this->voice_id);
        $this->take = $this->pending_take;
        $this->voice_id = $this->pending_voice_id;
        $this->consented_at = $this->pending_consented_at;
        $this->pending_take = null;
        $this->pending_voice_id = null;
        $this->pending_consented_at = null;
    }

    public function startRemoving(): void
    {
        $this->discard($this->take, $this->voice_id);
        $this->discard($this->pending_take, $this->pending_voice_id);
        $this->take = $this->voice_id = $this->pending_take = $this->pending_voice_id = null;
        $this->offered = false;
        $this->failure = null;
        $this->status = self::REMOVING;
    }

    public function discard(?string $take, ?string $voiceId): void
    {
        if ($take !== null) {
            $this->discarded = [...($this->discarded ?? []), ['take' => $take, 'voice_id' => $voiceId]];
            $this->discard_failed = false;
        }
    }

    /**
     * Queues making the pending take. If the queue can't be reached the row
     * says so, rather than waiting on a job that will never come.
     */
    public function dispatchMake(): void
    {
        $job = new MakeAddedVoice($this->id, (string) $this->pending_take);

        try {
            dispatch($job);
        } catch (Throwable $exception) {
            report($exception);
            $job->failed($exception);
        }
    }

    /** The same for deleting what has been discarded. */
    public function dispatchDiscard(): void
    {
        $job = new DiscardAddedVoiceTakes($this->id);

        try {
            dispatch($job);
        } catch (Throwable $exception) {
            report($exception);
            $job->failed($exception);
        }
    }

    /**
     * What the take's voice is called at DeepInfra: unique to it, so an
     * upload whose answer never came can be found again, and not the
     * speaker's name.
     */
    public function providerName(string $take): string
    {
        return "{$this->key}-{$take}";
    }

    private static function takePath(string $key, string $take, string $file): string
    {
        return "added-voices/{$key}/{$take}/{$file}";
    }

    /** The recording as it was sent, until it is transcoded. */
    public static function uploadPath(string $key, string $take): string
    {
        return self::takePath($key, $take, 'upload');
    }

    public static function samplePath(string $key, string $take): string
    {
        return self::takePath($key, $take, 'sample.wav');
    }

    public static function auditionPath(string $key, string $take, string $locale): string
    {
        return self::takePath($key, $take, "{$locale}.mp3");
    }
}
