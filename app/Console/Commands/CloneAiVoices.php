<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksClonedVoices;
use App\Services\ClonedVoiceClient;
use App\Support\ClonedVoices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Uploads each voice's reference recording to DeepInfra as a new voice and
 * prints the voice_ids to put in .env. Every run makes new voices: it does
 * not replace or delete the old ones.
 */
class CloneAiVoices extends Command
{
    use PicksClonedVoices;

    protected $signature = 'ai-voice:clone
        {voice?* : woman, man and/or santa (default: all)}
        {--file= : Upload this recording instead of the committed reference (one voice only)}';

    protected $description = 'Upload the AI voice reference recordings to DeepInfra and print their voice ids';

    public function handle(ClonedVoiceClient $client): int
    {
        if (! $voices = $this->pickVoices()) {
            return Command::FAILURE;
        }

        $file = $this->option('file');

        if ($file && count($voices) !== 1) {
            $this->error('--file needs exactly one voice.');

            return Command::FAILURE;
        }

        $paths = array_combine($voices, array_map(fn ($voice) => $file ?: ClonedVoices::referencePath($voice), $voices));
        $missing = array_filter($paths, fn ($path) => ! File::exists($path));

        foreach ($missing as $voice => $path) {
            $this->error("{$voice}: no recording at {$path}. Run ai-voice:references first.");
        }

        if ($missing) {
            return Command::FAILURE;
        }

        // Each id as soon as it is made, so a later failure loses none.
        $this->info('Put these in .env:');

        foreach ($paths as $voice => $path) {
            $id = $client->addVoice(ucfirst($voice), 'Reference: '.basename($path), $path);
            $this->line('AI_VOICE_'.strtoupper($voice)."={$id}");
        }

        return Command::SUCCESS;
    }
}
