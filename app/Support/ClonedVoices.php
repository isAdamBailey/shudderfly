<?php

namespace App\Support;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AddedVoice;
use Illuminate\Support\Collection;

/**
 * Who the AI voice can speak as (GLOSSARY.md), each made on DeepInfra from a
 * recording, which is the only way to make that voice again. The built-in
 * voices' recordings are committed to the repo and their ids are in .env
 * (docs/adr/0001-one-cloned-voice-model.md). Added voices are rows of
 * AddedVoice, their recordings in private storage (docs/adr/0002).
 */
class ClonedVoices
{
    // The built-in voices, in order: the first one available is the default
    // outside Christmas.
    public const NAMES = ['woman', 'man', 'santa'];

    // A voice only offered, and then the default, while its theme
    // (HandleInertiaRequests::getCurrentTheme()) is on.
    public const THEMES = ['santa' => 'christmas'];

    // The same story line in each language: a statement, an exclamation and
    // a question, so flat delivery or a foreign accent is easy to hear.
    public const AUDITION_LINES = [
        'en' => 'Once upon a time, a little dog found a giant cookie under the kitchen table. Wow! Do you think he can carry it all the way home?',
        'es' => 'Había una vez un perrito que encontró una galleta gigante debajo de la mesa de la cocina. ¡Guau! ¿Crees que podrá llevarla hasta su casa?',
        'fr' => "Il était une fois un petit chien qui trouva un biscuit géant sous la table de la cuisine. Ouah ! Penses-tu qu'il pourra le rapporter jusqu'à la maison ?",
    ];

    public static function referencePath(string $voice): string
    {
        return config('services.ai_voice.references')."/{$voice}.wav";
    }

    /**
     * The DeepInfra voice_id for $voice. Null for a built-in voice until
     * ai-voice:clone has made it and it is in .env, and for an added voice
     * that isn't offered.
     */
    public static function voiceId(string $voice): ?string
    {
        if (! in_array($voice, self::NAMES, true)) {
            return self::added()->firstWhere('key', $voice)?->voice_id;
        }

        $id = trim((string) config("services.ai_voice.voices.{$voice}"));

        return $id === '' ? null : $id;
    }

    /**
     * The voices anyone may pick now: the Woman and the Man, and Santa
     * during Christmas, each only once it has a voice id, then the added
     * voices on offer.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        return [...self::builtIn(), ...self::added()->pluck('key')];
    }

    /**
     * @return list<string>
     */
    private static function builtIn(): array
    {
        $theme = HandleInertiaRequests::getCurrentTheme();

        return array_values(array_filter(
            self::NAMES,
            fn (string $voice) => (self::THEMES[$voice] ?? $theme) === $theme && self::voiceId($voice) !== null,
        ));
    }

    /**
     * What each added voice on offer is called, by its key. Built-in voices
     * are labelled by translation instead.
     *
     * @return array<string, string>
     */
    public static function addedNames(): array
    {
        return self::added()->pluck('name', 'key')->all();
    }

    /**
     * The added voices on offer, asked for once per request or job.
     *
     * @return Collection<int, AddedVoice>
     */
    private static function added(): Collection
    {
        return app(AddedVoice::OFFERED);
    }

    /**
     * Who speaks for anyone who never picked a voice: a voice kept to the
     * current theme (Santa during Christmas), else the Woman, else whichever
     * voice there is. Null when no voice has an id, which keeps the AI voice off.
     */
    public static function default(): ?string
    {
        $builtIn = self::builtIn();
        $themed = array_values(array_intersect($builtIn, array_keys(self::THEMES)));

        return $themed[0] ?? $builtIn[0] ?? self::added()->first()?->key;
    }

    /**
     * $voice while it may be picked, else the default. A Santa pick outside
     * Christmas, or an old Kokoro pick, gets the default.
     */
    public static function resolve(?string $voice): ?string
    {
        $default = self::default();

        // Asks for the added voices only when the pick could be one.
        $pickable = $voice === null || $voice === $default
            || in_array($voice, in_array($voice, self::NAMES, true) ? self::builtIn() : self::available(), true);

        return $pickable ? $voice ?? $default : $default;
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
