<?php

namespace App\Jobs;

use App\Exceptions\AiVoiceUnavailable;
use App\Exceptions\VoiceSampleUnreadable;
use App\Jobs\Concerns\LocksAddedVoice;
use App\Models\AddedVoice;
use App\Services\AiProviderAlertService;
use App\Services\ClonedVoiceClient;
use App\Services\VoiceSampleAudio;
use App\Support\ClonedVoices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Makes an added voice's pending take: transcodes the sample, clones it at
 * DeepInfra, and makes the audition clips. Each finished step is kept, so a
 * retry goes on from the last one and never makes a second voice.
 *
 * Nobody is waiting on it, and the admin screen says what failed, so a
 * failure is recorded on the row rather than thrown.
 */
class MakeAddedVoice implements ShouldQueue
{
    use LocksAddedVoice, Queueable;

    /**
     * Ids, not the model, so a voice removed while this waits in the queue
     * still runs (and does nothing) instead of failing.
     */
    public function __construct(
        public int $voiceRowId,
        public string $take,
    ) {}

    public function handle(VoiceSampleAudio $audio, ClonedVoiceClient $client): void
    {
        if (! $voice = $this->voice()) {
            return;
        }

        try {
            if ($voice->pending_voice_id === null) {
                $this->cloneSample($voice, $audio, $client);
            }

            if ($this->audition($client)) {
                $this->finish();
            }
        } catch (Throwable $exception) {
            $this->giveUp($exception);
        }
    }

    /** A crash or a timeout: anything handle() could not record itself. */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed(AddedVoice::FAILURE_OTHER);
    }

    /** The row, while this take is still wanted. */
    private function voice(): ?AddedVoice
    {
        $voice = AddedVoice::find($this->voiceRowId);

        return $voice?->isMaking($this->take) ? $voice : null;
    }

    private function cloneSample(AddedVoice $voice, VoiceSampleAudio $audio, ClonedVoiceClient $client): void
    {
        // DeepInfra is sent the file's name, which says what it is.
        $temp = sys_get_temp_dir().'/added-voice-'.Str::uuid();
        $upload = "{$temp}.upload";
        $wav = "{$temp}.wav";

        try {
            $this->sample($voice, $audio, $upload, $wav);

            // Already there when an earlier attempt's answer never arrived.
            $name = $voice->providerName($this->take);
            $voiceId = $client->voiceIdNamed($name) ?? $client->addVoice($name, 'Added voice', $wav);
        } finally {
            @unlink($upload);
            @unlink($wav);
        }

        AddedVoice::change($this->voiceRowId, function (AddedVoice $voice) use ($voiceId) {
            if ($voice->isMaking($this->take)) {
                $voice->pending_voice_id = $voiceId;
            } else {
                // Removed meanwhile.
                $voice->discard($this->take, $voiceId);
            }
        });
    }

    /**
     * Puts the sample in the local file $wav, transcoding it into storage
     * (by way of the local file $upload) the first time.
     */
    private function sample(AddedVoice $voice, VoiceSampleAudio $audio, string $upload, string $wav): void
    {
        $disk = Storage::disk('s3');
        $samplePath = AddedVoice::samplePath($voice->key, $this->take);
        $uploadPath = AddedVoice::uploadPath($voice->key, $this->take);

        if ($disk->exists($samplePath)) {
            file_put_contents($wav, $disk->get($samplePath) ?? throw new RuntimeException('Added voice sample is missing'));

            return;
        }

        file_put_contents($upload, $disk->get($uploadPath) ?? throw new RuntimeException('Added voice upload is missing'));
        $audio->toWav($upload, $wav);

        $this->store($samplePath, file_get_contents($wav));
        $disk->delete($uploadPath);
    }

    /** False when the take stopped being wanted. */
    private function audition(ClonedVoiceClient $client): bool
    {
        foreach (array_keys(ClonedVoices::AUDITION_LINES) as $locale) {
            if (! $voice = $this->voice()) {
                return false;
            }

            $path = AddedVoice::auditionPath($voice->key, $this->take, $locale);

            if (Storage::disk('s3')->exists($path)) {
                continue;
            }

            $this->store($path, $client->audition($locale, $voice->pending_voice_id, ClonedVoices::rendition()));
        }

        return true;
    }

    private function finish(): void
    {
        AddedVoice::change($this->voiceRowId, function (AddedVoice $voice) {
            if (! $voice->isMaking($this->take)) {
                return;
            }

            $voice->status = AddedVoice::READY;

            // The first take has nothing to replace.
            if ($voice->voice_id === null) {
                $voice->acceptPending();
            }
        });
    }

    private function giveUp(Throwable $exception): void
    {
        Log::error('Making an added voice failed', [
            'added_voice' => $this->voiceRowId,
            'error' => $exception->getMessage(),
            'body' => $exception instanceof RequestException ? mb_substr($exception->response->body(), 0, 500) : null,
        ]);

        $this->markFailed($this->failureFor($exception));
    }

    private function failureFor(Throwable $exception): string
    {
        if ($exception instanceof VoiceSampleUnreadable) {
            return AddedVoice::FAILURE_SAMPLE;
        }

        if ($exception instanceof ConnectionException || $exception instanceof AiVoiceUnavailable) {
            return AddedVoice::FAILURE_PROVIDER;
        }

        if (! $exception instanceof RequestException) {
            return AddedVoice::FAILURE_OTHER;
        }

        $response = $exception->response;

        // It understood the request and didn't like the recording. First, as
        // a complaint like "insufficient speech" reads as one about credit.
        if (in_array($response->status(), [400, 413, 415, 422], true) && $this->voice()?->pending_voice_id === null) {
            return AddedVoice::FAILURE_REJECTED;
        }

        $provider = (string) config('services.ai_voice.provider');

        if (app(AiProviderAlertService::class)->alertIfQuotaExceeded(
            $provider,
            $response,
            __('messages.ai_voice.added.provider_alert', ['provider' => ucfirst($provider)]),
        )) {
            return AddedVoice::FAILURE_QUOTA;
        }

        return AddedVoice::FAILURE_PROVIDER;
    }

    private function markFailed(string $failure): void
    {
        AddedVoice::change($this->voiceRowId, function (AddedVoice $voice) use ($failure) {
            if ($voice->isMaking($this->take)) {
                $voice->status = AddedVoice::FAILED;
                $voice->failure = $failure;
            }
        });
    }

    private function store(string $path, string $contents): void
    {
        if (! Storage::disk('s3')->put($path, $contents, 'private')) {
            throw new RuntimeException("Could not store {$path}");
        }
    }
}
