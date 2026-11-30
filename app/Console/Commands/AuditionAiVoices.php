<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksClonedVoices;
use App\Services\ClonedVoiceClient;
use App\Support\ClonedVoices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes a sample of each cloned voice in each language to a folder, to
 * listen to and to tune the rendition settings by. It calls the provider
 * directly and never touches the clip cache, S3 or the daily budget.
 */
class AuditionAiVoices extends Command
{
    use PicksClonedVoices;

    // What DeepInfra accepts for each rendition setting.
    private const RANGES = [
        'exaggeration' => [0, 1],
        'cfg' => [0, 1],
        'temperature' => [0, 2],
        'seed' => [0, 2147483647],
    ];

    protected $signature = 'ai-voice:audition
        {voice?* : woman, man and/or santa (default: all)}
        {--locale=* : en, es and/or fr (default: all)}
        {--exaggeration= : 0 to 1 (default: the configured setting)}
        {--cfg= : 0 to 1 (default: the configured setting)}
        {--temperature= : 0 to 2 (default: the configured setting)}
        {--seed= : Seed (default: the configured setting)}
        {--out= : Folder to write the samples to (default: storage/app/ai-voice-audition)}';

    protected $description = 'Write a sample of each cloned AI voice in each language, to listen to';

    public function handle(ClonedVoiceClient $client): int
    {
        if (! $voices = $this->pickVoices()) {
            return Command::FAILURE;
        }

        $locales = $this->option('locale') ?: array_keys(ClonedVoices::AUDITION_LINES);

        if ($badLocales = array_diff($locales, array_keys(ClonedVoices::AUDITION_LINES))) {
            $this->error('No sample for locale: '.implode(', ', $badLocales).'.');

            return Command::FAILURE;
        }

        $uncloned = array_filter($voices, fn ($voice) => ! ClonedVoices::voiceId($voice));

        foreach ($uncloned as $voice) {
            $this->error("{$voice}: set AI_VOICE_".strtoupper($voice).' (run ai-voice:clone).');
        }

        if ($uncloned) {
            return Command::FAILURE;
        }

        if (! $rendition = $this->rendition()) {
            return Command::FAILURE;
        }

        $out = $this->option('out') ?: storage_path('app/ai-voice-audition');
        File::ensureDirectoryExists($out);

        $this->line('Settings: '.json_encode($rendition));
        $rows = [];
        $failed = false;

        // One at a time, so each sample's time is its own.
        foreach ($voices as $voice) {
            foreach ($locales as $locale) {
                $path = "{$out}/{$voice}-{$locale}.mp3";
                $started = microtime(true);

                try {
                    File::put($path, $client->audition($locale, ClonedVoices::voiceId($voice), $rendition));
                } catch (\Exception $exception) {
                    $failed = true;
                    $path = 'failed: '.mb_substr($exception->getMessage(), 0, 120);
                }

                $rows[] = [$voice, $locale, number_format(microtime(true) - $started, 1).' s', $path];
            }
        }

        $this->table(['Voice', 'Language', 'Took', 'File'], $rows);

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * The configured settings, with any given as options in their place,
     * or null after reporting one that is not a number in its range.
     *
     * @return array{exaggeration: float, cfg: float, temperature: float, seed: int}|null
     */
    private function rendition(): ?array
    {
        $settings = ClonedVoices::rendition();

        foreach ($settings as $name => $default) {
            $value = $this->option($name);

            if ($value === null) {
                continue;
            }

            [$min, $max] = self::RANGES[$name];

            if (! is_numeric($value) || $value < $min || $value > $max || (is_int($default) && (string) (int) $value !== (string) $value)) {
                $this->error("--{$name} must be ".(is_int($default) ? 'a whole number' : 'a number')." from {$min} to {$max}.");

                return null;
            }

            $settings[$name] = is_int($default) ? (int) $value : (float) $value;
        }

        return $settings;
    }
}
