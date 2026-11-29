<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksClonedVoices;
use App\Services\ClonedVoiceClient;
use App\Support\ClonedVoices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Records each voice's reference from Kokoro, once: the files are committed
 * and a voice can only be made again from its recording, so an existing one
 * is kept unless --force.
 */
class RecordAiVoiceReferences extends Command
{
    use PicksClonedVoices;

    // The Kokoro voice each reference recording is made from.
    private const KOKORO_VOICES = [
        'woman' => 'af_heart',
        'man' => 'am_puck',
        'santa' => 'am_santa',
    ];

    // About 15 seconds of varied, friendly English each, which is what a
    // voice is learnt from.
    private const STORY = "Hello there! Let's read a story together. Look at this little red boat on the big blue lake. Can you see the duck swimming right next to it? I think he wants to come along for the ride. Shall we wave to him?";

    private const SCRIPTS = [
        'santa' => 'Ho ho ho! Merry Christmas, my friend! The reindeer are fed, the sleigh is packed, and the elves have wrapped every last present. Have you been good this year? Oh, I just know you have. Now, off to bed with you!',
    ];

    protected $signature = 'ai-voice:references
        {voice?* : woman, man and/or santa (default: all)}
        {--force : Record again over an existing reference}';

    protected $description = 'Record the reference recordings the cloned AI voices are made from';

    public function handle(ClonedVoiceClient $client): int
    {
        if (! $voices = $this->pickVoices()) {
            return Command::FAILURE;
        }

        foreach ($voices as $voice) {
            $path = ClonedVoices::referencePath($voice);
            $kokoroVoice = self::KOKORO_VOICES[$voice];

            if (File::exists($path) && ! $this->option('force')) {
                $this->line("{$voice}: kept {$path} (--force to record again)");

                continue;
            }

            File::ensureDirectoryExists(dirname($path));
            File::put($path, $client->kokoro(self::SCRIPTS[$voice] ?? self::STORY, $kokoroVoice));
            $this->info("{$voice}: recorded {$path} from {$kokoroVoice}");
        }

        return Command::SUCCESS;
    }
}
