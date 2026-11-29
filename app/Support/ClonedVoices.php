<?php

namespace App\Support;

use App\Http\Middleware\HandleInertiaRequests;

/**
 * The AI voice's three voices (GLOSSARY.md), each made on DeepInfra from a
 * reference recording committed to the repo: the recording is the only way
 * to make that voice again (docs/adr/0001-one-cloned-voice-model.md).
 */
class ClonedVoices
{
    // In order: the first one available is the default outside Christmas.
    public const NAMES = ['woman', 'man', 'santa'];

    // A voice only offered, and then the default, while its theme
    // (HandleInertiaRequests::getCurrentTheme()) is on.
    public const THEMES = ['santa' => 'christmas'];

    public static function referencePath(string $voice): string
    {
        return config('services.ai_voice.references')."/{$voice}.wav";
    }

    /**
     * The DeepInfra voice_id for $voice, or null until ai-voice:clone has
     * made it and it is in .env.
     */
    public static function voiceId(string $voice): ?string
    {
        $id = trim((string) config("services.ai_voice.voices.{$voice}"));

        return $id === '' ? null : $id;
    }

    /**
     * The voices anyone may pick now: the Woman and the Man, and Santa
     * during Christmas, each only once it has a voice id.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        $theme = HandleInertiaRequests::getCurrentTheme();

        return array_values(array_filter(
            self::NAMES,
            fn (string $voice) => (self::THEMES[$voice] ?? $theme) === $theme && self::voiceId($voice) !== null,
        ));
    }

    /**
     * Who speaks for anyone who never picked a voice: a voice kept to the
     * current theme (Santa during Christmas), else the Woman, else whichever
     * voice there is. Null when no voice has an id, which keeps the AI voice off.
     */
    public static function default(): ?string
    {
        $available = self::available();
        $themed = array_values(array_intersect($available, array_keys(self::THEMES)));

        return $themed[0] ?? $available[0] ?? null;
    }

    /**
     * $voice while it may be picked, else the default. A Santa pick outside
     * Christmas, or an old Kokoro pick, gets the default.
     */
    public static function resolve(?string $voice): ?string
    {
        return in_array($voice, self::available(), true) ? $voice : self::default();
    }

    /**
     * The one set of rendition settings every clip is made with, part of
     * each clip's identity.
     *
     * @return array{exaggeration: float, cfg: float, temperature: float, seed: int}
     */
    public static function rendition(): array
    {
        $settings = config('services.ai_voice.rendition');

        return [
            'exaggeration' => (float) $settings['exaggeration'],
            'cfg' => (float) $settings['cfg'],
            'temperature' => (float) $settings['temperature'],
            'seed' => (int) $settings['seed'],
        ];
    }
}
