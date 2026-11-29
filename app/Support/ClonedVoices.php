<?php

namespace App\Support;

/**
 * The AI voice's three voices (GLOSSARY.md), each made on DeepInfra from a
 * reference recording committed to the repo: the recording is the only way
 * to make that voice again (docs/adr/0001-one-cloned-voice-model.md).
 */
class ClonedVoices
{
    public const NAMES = ['woman', 'man', 'santa'];

    public static function referencePath(string $voice): string
    {
        return config('services.ai_voice.cloned.references')."/{$voice}.wav";
    }

    /**
     * The DeepInfra voice_id for $voice, or null until ai-voice:clone has
     * made it and it is in .env.
     */
    public static function voiceId(string $voice): ?string
    {
        $id = trim((string) config("services.ai_voice.cloned.voices.{$voice}"));

        return $id === '' ? null : $id;
    }

    /**
     * The one set of rendition settings every clip is made with, which a
     * clip's identity is to cover once the site speaks in these voices.
     *
     * @return array{exaggeration: float, cfg: float, temperature: float, seed: int}
     */
    public static function rendition(): array
    {
        $settings = config('services.ai_voice.cloned.rendition');

        return [
            'exaggeration' => (float) $settings['exaggeration'],
            'cfg' => (float) $settings['cfg'],
            'temperature' => (float) $settings['temperature'],
            'seed' => (int) $settings['seed'],
        ];
    }
}
