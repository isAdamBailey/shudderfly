<?php

namespace App\Support;

use App\Http\Middleware\SetLocale;
use App\Models\AddedVoice;
use App\Services\VoiceSampleAudio;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** The rules for adding a voice: its name, its sample and how many there may be. */
class AddedVoices
{
    public const NAME_MAX = 40;

    /** WAV, MP3, M4A, WebM and Ogg. A browser's WebM and MP4 sniff as video. */
    private const MIMES = [
        'audio/wav',
        'audio/x-wav',
        'audio/wave',
        'audio/vnd.wave',
        'audio/mpeg',
        'audio/mp4',
        'audio/x-m4a',
        'audio/m4a',
        'video/mp4',
        'audio/webm',
        'video/webm',
        'audio/ogg',
        'application/ogg',
    ];

    public static function full(): bool
    {
        return AddedVoice::count() >= (int) config('added_voices.max_voices');
    }

    /**
     * The limits the client shows and checks before it sends anything.
     *
     * @return array<string, mixed>
     */
    public static function limits(): array
    {
        return [
            'maxVoices' => (int) config('added_voices.max_voices'),
            'maxNameLength' => self::NAME_MAX,
            'minSeconds' => (int) config('added_voices.min_seconds'),
            'maxSeconds' => (int) config('added_voices.max_seconds'),
            'recommendedSeconds' => config('added_voices.recommended_seconds'),
            'maxKilobytes' => (int) config('added_voices.max_kilobytes'),
        ];
    }

    /**
     * @param  AddedVoice|null  $except  the voice being renamed
     * @return array<string, array<int, mixed>>
     */
    public static function nameRules(?AddedVoice $except = null): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:'.self::NAME_MAX, function (string $attribute, string $value, Closure $fail) use ($except) {
                if (self::nameTaken($value, $except)) {
                    $fail(__('messages.ai_voice.added.name_taken'));
                }
            }],
        ];
    }

    /**
     * Whether another added voice has the name, or a built-in one does in
     * any language, whatever its case.
     */
    private static function nameTaken(string $name, ?AddedVoice $except): bool
    {
        $taken = AddedVoice::query()
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->pluck('name')
            ->all();

        foreach (SetLocale::SUPPORTED_LOCALES as $locale) {
            foreach (ClonedVoices::NAMES as $voice) {
                $taken[] = __("messages.speech.ai_voice.{$voice}", [], $locale);
            }
        }

        // Accents too, as the database's unique index ignores them, unless
        // that would drop characters (an emoji, another alphabet).
        $fold = function (string $name) {
            $ascii = Str::ascii($name);

            return Str::lower(mb_strlen($ascii) < mb_strlen($name) ? $name : $ascii);
        };

        return in_array($fold($name), array_map($fold, $taken), true);
    }

    /**
     * A sample and the speaker's consent, for a new voice and for a
     * replacement, which may be of somebody else.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function sampleRules(): array
    {
        return [
            'consent' => ['accepted'],
            'sample' => [
                'bail',
                'required',
                'file',
                'max:'.(int) config('added_voices.max_kilobytes'),
                'mimetypes:'.implode(',', self::MIMES),
                // Measured here: what a browser claims isn't to be trusted.
                function (string $attribute, UploadedFile $value, Closure $fail) {
                    $seconds = app(VoiceSampleAudio::class)->seconds($value->getRealPath());

                    if ($seconds === null) {
                        $fail(__('messages.ai_voice.added.sample_unreadable'));
                    } elseif ($seconds < (int) config('added_voices.min_seconds')) {
                        $fail(__('messages.ai_voice.added.sample_short', ['seconds' => (int) config('added_voices.min_seconds')]));
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $megabytes = (int) floor(config('added_voices.max_kilobytes') / 1024);

        return [
            'name.required' => __('messages.ai_voice.added.name_required'),
            'name.max' => __('messages.ai_voice.added.name_long', ['max' => self::NAME_MAX]),
            'consent.accepted' => __('messages.ai_voice.added.consent_required'),
            'sample.required' => __('messages.ai_voice.added.sample_required'),
            'sample.uploaded' => __('messages.ai_voice.added.sample_big', ['max' => $megabytes]),
            'sample.max' => __('messages.ai_voice.added.sample_big', ['max' => $megabytes]),
            'sample.mimetypes' => __('messages.ai_voice.added.sample_unreadable'),
        ];
    }
}
