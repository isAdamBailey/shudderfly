<?php

namespace App\Services;

use App\Exceptions\AiVoiceUnavailable;
use App\Support\ClonedVoices;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * DeepInfra calls for the cloned voices: recording a reference from
 * Kokoro, uploading a recording as a voice, finding and deleting one, and
 * speaking with it through the one expressive model. No caching, budget or failure handling:
 * callers (AiVoiceService, ai-voice:audition) decide that.
 */
class ClonedVoiceClient
{
    private const TIMEOUT_SECONDS = 120;

    // Pinned: the site no longer speaks through Kokoro, but the references
    // are recorded from it.
    private const KOKORO_MODEL = 'hexgrad/Kokoro-82M';

    /**
     * WAV bytes of $text in the Kokoro voice $kokoroVoice.
     */
    public function kokoro(string $text, string $kokoroVoice): string
    {
        return $this->http()
            ->post($this->url('audio/speech'), [
                'model' => self::KOKORO_MODEL,
                'input' => $text,
                'voice' => $kokoroVoice,
                'response_format' => 'wav',
            ])
            ->throw()
            ->body();
    }

    /**
     * Uploads the recording at $path as a new voice and returns its voice_id.
     * The file goes in `files`, as the API requires, not the `audio` its
     * curl example shows.
     */
    public function addVoice(string $name, string $description, string $path): string
    {
        $id = $this->http()
            ->attach('files', file_get_contents($path), basename($path))
            ->post($this->url('voices/add'), ['name' => $name, 'description' => $description])
            ->throw()
            ->json('voice_id');

        if (! is_string($id) || $id === '') {
            throw new \RuntimeException('DeepInfra returned no voice_id');
        }

        return $id;
    }

    /**
     * The voice_id of the account's voice called $name, if it has one.
     */
    public function voiceIdNamed(string $name): ?string
    {
        $voices = $this->http()->get($this->url('voices'))->throw()->json('voices');

        if (! is_array($voices)) {
            throw new \RuntimeException('DeepInfra returned no list of voices');
        }

        return collect($voices)->firstWhere('name', $name)['voice_id'] ?? null;
    }

    /**
     * Deletes a voice. One that is already gone counts as deleted.
     */
    public function deleteVoice(string $voiceId): void
    {
        $response = $this->http()->delete($this->url('voices/'.rawurlencode($voiceId)));

        if (! $response->notFound()) {
            $response->throw();
        }
    }

    /**
     * The provider's answer to speaking $text in $locale with the voice
     * $voiceId, as MP3, unchecked: AiVoiceService::extractAudio() reads it.
     * $http is for a caller with its own timeouts and retries.
     *
     * @param  array{exaggeration: float, cfg: float, temperature: float, seed: int}  $rendition
     */
    public function speak(string $text, string $locale, string $voiceId, array $rendition, ?PendingRequest $http = null): Response
    {
        return ($http ?? $this->http())->withToken($this->apiKey())
            ->post($this->url('inference/'.config('services.ai_voice.model')), [
                'text' => $text,
                'voice_id' => $voiceId,
                'language_id' => $locale,
                'response_format' => 'mp3',
                ...$rendition,
            ]);
    }

    /**
     * MP3 bytes of the audition line for $locale in the voice $voiceId.
     *
     * @param  array{exaggeration: float, cfg: float, temperature: float, seed: int}  $rendition
     */
    public function audition(string $locale, string $voiceId, array $rendition): string
    {
        $response = $this->speak(ClonedVoices::AUDITION_LINES[$locale], $locale, $voiceId, $rendition)->throw();

        return AiVoiceService::extractAudio($response) ?: throw new AiVoiceUnavailable('No audio in the reply');
    }

    private function url(string $path): string
    {
        return config('services.ai_voice.base_url')."/{$path}";
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->apiKey())->timeout(self::TIMEOUT_SECONDS);
    }

    private function apiKey(): string
    {
        return (string) config('services.ai_voice.api_key');
    }
}
