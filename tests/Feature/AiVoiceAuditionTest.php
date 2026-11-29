<?php

namespace Tests\Feature;

use App\Models\AiVoiceClip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 1 of issue #234: the commands that make, upload and audition the
 * cloned voices. Nothing here may touch the clip cache.
 */
class AiVoiceAuditionTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        $this->dir = sys_get_temp_dir().'/ai-voice-audition-'.uniqid();
        File::ensureDirectoryExists("{$this->dir}/references");
        config([
            'services.ai_voice.cloned.references' => "{$this->dir}/references",
            'services.ai_voice.cloned.base_url' => 'https://deepinfra.test/v1',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_references_are_recorded_from_each_voices_kokoro_voice(): void
    {
        Http::fake(['deepinfra.test/v1/audio/speech' => fn (Request $request) => Http::response('WAV:'.$request['voice'])]);

        $this->artisan('ai-voice:references')->assertSuccessful();

        $this->assertSame('WAV:af_heart', File::get("{$this->dir}/references/woman.wav"));
        $this->assertSame('WAV:am_puck', File::get("{$this->dir}/references/man.wav"));
        $this->assertSame('WAV:am_santa', File::get("{$this->dir}/references/santa.wav"));
        Http::assertSent(fn (Request $request) => $request['model'] === 'hexgrad/Kokoro-82M'
            && $request['response_format'] === 'wav'
            && $request['input'] !== '');
    }

    public function test_an_existing_reference_is_kept_unless_forced(): void
    {
        File::put("{$this->dir}/references/woman.wav", 'KEEP');
        Http::fake(['deepinfra.test/v1/audio/speech' => Http::response('NEW')]);

        $this->artisan('ai-voice:references', ['voice' => ['woman']])->assertSuccessful();
        $this->assertSame('KEEP', File::get("{$this->dir}/references/woman.wav"));
        Http::assertNothingSent();

        $this->artisan('ai-voice:references', ['voice' => ['woman'], '--force' => true])->assertSuccessful();
        $this->assertSame('NEW', File::get("{$this->dir}/references/woman.wav"));
    }

    public function test_clone_uploads_each_reference_and_prints_its_voice_id(): void
    {
        foreach (['woman', 'man', 'santa'] as $voice) {
            File::put("{$this->dir}/references/{$voice}.wav", "WAV:{$voice}");
        }
        Http::fake(['deepinfra.test/v1/voices/add' => fn (Request $request) => Http::response([
            'voice_id' => 'id-'.strtolower(collect($request->data())->firstWhere('name', 'name')['contents']),
        ])]);

        $this->artisan('ai-voice:clone')
            ->expectsOutputToContain('AI_VOICE_WOMAN=id-woman')
            ->expectsOutputToContain('AI_VOICE_MAN=id-man')
            ->expectsOutputToContain('AI_VOICE_SANTA=id-santa')
            ->assertSuccessful();

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => $request->isMultipart()
            && collect($request->data())->contains(fn ($part) => $part['name'] === 'files' && $part['contents'] === 'WAV:santa'));
    }

    public function test_clone_can_upload_another_recording_for_one_voice(): void
    {
        File::put("{$this->dir}/designed.wav", 'DESIGNED');
        Http::fake(['deepinfra.test/v1/voices/add' => Http::response(['voice_id' => 'id-designed'])]);

        $this->artisan('ai-voice:clone', ['voice' => ['man'], '--file' => "{$this->dir}/designed.wav"])
            ->expectsOutputToContain('AI_VOICE_MAN=id-designed')
            ->assertSuccessful();

        Http::assertSent(fn (Request $request) => collect($request->data())
            ->contains(fn ($part) => $part['name'] === 'files' && $part['contents'] === 'DESIGNED'));
    }

    public function test_clone_refuses_a_voice_with_no_recording(): void
    {
        Http::fake();

        $this->artisan('ai-voice:clone', ['voice' => ['woman']])->assertFailed();

        Http::assertNothingSent();
    }

    private function fakeChatterbox(): void
    {
        config(['services.ai_voice.cloned.voices' => ['woman' => 'id-w', 'man' => 'id-m', 'santa' => 'id-s']]);
        Http::fake(['deepinfra.test/v1/inference/*' => fn (Request $request) => Http::response([
            'audio' => 'data:audio/mpeg;base64,'.base64_encode("MP3:{$request['voice_id']}:{$request['language_id']}"),
        ])]);
    }

    public function test_audition_writes_every_voice_in_every_language_without_touching_the_cache(): void
    {
        $this->fakeChatterbox();

        $this->artisan('ai-voice:audition', ['--out' => "{$this->dir}/samples"])
            ->expectsOutputToContain('woman')
            ->assertSuccessful();

        $files = collect(File::files("{$this->dir}/samples"))->map->getFilename()->sort()->values()->all();
        $this->assertSame([
            'man-en.mp3', 'man-es.mp3', 'man-fr.mp3',
            'santa-en.mp3', 'santa-es.mp3', 'santa-fr.mp3',
            'woman-en.mp3', 'woman-es.mp3', 'woman-fr.mp3',
        ], $files);
        $this->assertSame('MP3:id-s:fr', File::get("{$this->dir}/samples/santa-fr.mp3"));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/inference/ResembleAI/chatterbox-multilingual')
            && $request['response_format'] === 'mp3'
            && $request['exaggeration'] === 0.5
            && $request['cfg'] === 0.5
            && $request['temperature'] === 0.8
            && $request['seed'] === 1234);
        $this->assertSame(0, AiVoiceClip::count());
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_audition_tries_other_rendition_settings_for_some_voices(): void
    {
        $this->fakeChatterbox();

        $this->artisan('ai-voice:audition', [
            'voice' => ['man'],
            '--locale' => ['es'],
            '--cfg' => '0',
            '--seed' => '7',
            '--out' => "{$this->dir}/samples",
        ])->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['voice_id'] === 'id-m'
            && $request['language_id'] === 'es'
            && $request['cfg'] === 0.0
            && $request['seed'] === 7
            && $request['exaggeration'] === 0.5);
    }

    public function test_audition_refuses_a_setting_outside_its_range(): void
    {
        $this->fakeChatterbox();

        foreach (['--cfg' => 'half', '--exaggeration' => '5', '--seed' => '1.5'] as $option => $value) {
            $this->artisan('ai-voice:audition', [$option => $value, '--out' => "{$this->dir}/samples"])->assertFailed();
        }

        Http::assertNothingSent();
    }

    public function test_audition_reports_a_failed_sample_and_still_writes_the_rest(): void
    {
        config(['services.ai_voice.cloned.voices' => ['woman' => 'id-w', 'man' => 'id-m', 'santa' => 'id-s']]);
        Http::fake(['deepinfra.test/v1/inference/*' => fn (Request $request) => $request['language_id'] === 'fr'
            ? Http::response('busy', 429)
            : Http::response(['audio' => base64_encode('MP3')])]);

        $this->artisan('ai-voice:audition', ['voice' => ['woman'], '--out' => "{$this->dir}/samples"])
            ->expectsOutputToContain('failed')
            ->assertFailed();

        $this->assertFileExists("{$this->dir}/samples/woman-en.mp3");
        $this->assertFileExists("{$this->dir}/samples/woman-es.mp3");
        $this->assertFileDoesNotExist("{$this->dir}/samples/woman-fr.mp3");
    }

    public function test_audition_refuses_a_voice_that_has_not_been_cloned(): void
    {
        Http::fake();
        config(['services.ai_voice.cloned.voices.santa' => '']);

        $this->artisan('ai-voice:audition', ['voice' => ['santa'], '--out' => "{$this->dir}/samples"])
            ->expectsOutputToContain('AI_VOICE_SANTA')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_an_unknown_voice_is_refused(): void
    {
        Http::fake();

        $this->artisan('ai-voice:references', ['voice' => ['robot']])->assertFailed();

        Http::assertNothingSent();
    }
}
