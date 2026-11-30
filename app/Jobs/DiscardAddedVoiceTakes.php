<?php

namespace App\Jobs;

use App\Jobs\Concerns\LocksAddedVoice;
use App\Models\AddedVoice;
use App\Services\ClonedVoiceClient;
use App\Support\ClonedVoices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Deletes an added voice's discarded takes, at DeepInfra and from storage,
 * and then the row when the whole voice is being removed. One that can't be
 * deleted stays on the list, with the row saying so, to be tried again.
 */
class DiscardAddedVoiceTakes implements ShouldQueue
{
    use LocksAddedVoice, Queueable;

    public function __construct(public int $voiceRowId) {}

    public function handle(ClonedVoiceClient $client): void
    {
        if (! $voice = AddedVoice::find($this->voiceRowId)) {
            return;
        }

        $failed = false;

        foreach ($voice->discarded ?? [] as $entry) {
            try {
                $this->deleteTake($voice, $entry['take'], $entry['voice_id'], $client);
            } catch (Throwable $exception) {
                Log::error('Discarding a take of an added voice failed', [
                    'added_voice' => $this->voiceRowId,
                    'error' => $exception->getMessage(),
                ]);
                $failed = true;

                continue;
            }

            AddedVoice::change($this->voiceRowId, function (AddedVoice $voice) use ($entry) {
                // Loose: MySQL may hand the keys back in another order.
                $voice->discarded = array_values(array_filter($voice->discarded ?? [], fn (array $other) => $other != $entry));
            });
        }

        $voice = AddedVoice::change($this->voiceRowId, fn (AddedVoice $voice) => $voice->discard_failed = $failed);

        if ($voice?->status === AddedVoice::REMOVING && ! $voice->discarded) {
            $voice->delete();
        }
    }

    public function failed(?Throwable $exception): void
    {
        AddedVoice::change($this->voiceRowId, fn (AddedVoice $voice) => $voice->discard_failed = true);
    }

    private function deleteTake(AddedVoice $voice, string $take, ?string $voiceId, ClonedVoiceClient $client): void
    {
        // Without an id the upload may still have got through, its answer lost.
        $voiceId ??= $client->voiceIdNamed($voice->providerName($take));

        if ($voiceId !== null) {
            $client->deleteVoice($voiceId);
        }

        $deleted = Storage::disk('s3')->delete([
            AddedVoice::uploadPath($voice->key, $take),
            AddedVoice::samplePath($voice->key, $take),
            ...array_map(
                fn (string $locale) => AddedVoice::auditionPath($voice->key, $take, $locale),
                array_keys(ClonedVoices::AUDITION_LINES),
            ),
        ]);

        if (! $deleted) {
            throw new RuntimeException("Could not delete the files of take {$take}");
        }
    }
}
