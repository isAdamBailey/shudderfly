<?php

namespace Tests\Feature;

use App\Exceptions\VoiceSampleUnreadable;
use App\Http\Middleware\SetLocale;
use App\Jobs\DiscardAddedVoiceTakes;
use App\Jobs\MakeAddedVoice;
use App\Mail\AiProviderQuotaAlertMail;
use App\Models\AddedVoice;
use App\Models\AiVoiceClip;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\AiVoiceService;
use App\Services\VoiceSampleAudio;
use App\Support\AiVoice;
use App\Support\ClonedVoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/** Phase 1 of issue #237: adding, offering and removing a voice, on the server. */
class AddedVoicesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var array<string, string> name by id, the voices at the fake DeepInfra */
    private array $provider = [];

    private ?float $sampleSeconds = 12.0;

    private bool $down = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Not December, when Santa is the default voice.
        $this->travelTo('2026-11-15 12:00:00');
        Storage::fake('s3');
        SiteSetting::where('key', AiVoice::SETTING_KEY)->update(['value' => '1']);
        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo(['admin', 'super admin']);
        $this->actingAs($this->admin);
        $this->fakeAudio();
    }

    private function fakeAudio(): void
    {
        $this->mock(VoiceSampleAudio::class, function ($mock) {
            $mock->shouldReceive('seconds')->andReturnUsing(fn () => $this->sampleSeconds);
            $mock->shouldReceive('toWav')->andReturnUsing(fn ($from, $to) => file_put_contents($to, 'WAV:'.file_get_contents($from)));
        });
    }

    /**
     * A DeepInfra that keeps voices. $override answers a request first,
     * unless it returns null.
     */
    private function fakeProvider(?\Closure $override = null): void
    {
        Http::swap(new Factory);
        Http::fake(function (ClientRequest $request) use ($override) {
            if ($override && ($answer = $override($request))) {
                return $answer;
            }

            $path = str_replace('https://ai-voice.test/v1/', '', $request->url());

            if ($request->method() === 'GET') {
                return Http::response(['voices' => collect($this->provider)->map(fn ($name, $id) => ['voice_id' => $id, 'name' => $name])->values()->all()]);
            }

            if ($request->method() === 'DELETE') {
                $id = basename($path);
                $known = isset($this->provider[$id]);
                unset($this->provider[$id]);

                return Http::response([], $known ? 200 : 404);
            }

            if ($path === 'voices/add') {
                $id = 'made-'.(count($this->added()) + 1);
                $this->provider[$id] = collect($request->data())->firstWhere('name', 'name')['contents'];

                return Http::response(['voice_id' => $id]);
            }

            return Http::response(['audio' => base64_encode("MP3:{$request['voice_id']}:{$request['language_id']}")]);
        });
    }

    /** @return list<ClientRequest> */
    private function added(): array
    {
        return Http::recorded(fn (ClientRequest $request) => str_ends_with($request->url(), 'voices/add'))->pluck(0)->all();
    }

    private function spoken(): int
    {
        return Http::recorded(fn (ClientRequest $request) => str_contains($request->url(), '/inference/'))->count();
    }

    private function sample(string $name = 'sample.m4a'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, file_get_contents(base_path('tests/fixtures/silence.m4a')));
    }

    private function add(array $overrides = [])
    {
        return $this->postJson(route('admin.added-voices.store'), [
            'name' => 'Grandma',
            'consent' => true,
            'sample' => $this->sample(),
            ...$overrides,
        ]);
    }

    private function replace(AddedVoice $voice)
    {
        return $this->postJson(route('admin.added-voices.replace', $voice), ['consent' => true, 'sample' => $this->sample()]);
    }

    private function accept(AddedVoice $voice, ?string $take = null)
    {
        return $this->postJson(route('admin.added-voices.accept', $voice), ['take' => $take ?? $voice->fresh()->pending_take ?? 'none']);
    }

    private function speak(string $voice, string $text = 'Hello there')
    {
        return $this->postJson(route('ai-voice.speak'), ['text' => $text, 'locale' => 'en', 'voice' => $voice]);
    }

    private function audio(AddedVoice $voice, ?string $take, string $clip = 'en')
    {
        return $this->get(route('admin.added-voices.audio', [$voice, $take, $clip]));
    }

    // Who may

    public function test_only_super_admins_can_reach_any_of_it(): void
    {
        $this->fakeProvider();
        $voice = AddedVoice::factory()->create();
        Storage::disk('s3')->put(AddedVoice::auditionPath($voice->key, $voice->take, 'en'), 'MP3');
        $editor = User::factory()->create();
        $editor->givePermissionTo('edit pages');
        $admin = User::factory()->create();
        $admin->givePermissionTo('admin');

        $requests = [
            ['get', route('admin.added-voices.index')],
            ['post', route('admin.added-voices.store')],
            ['post', route('admin.added-voices.replace', $voice)],
            ['post', route('admin.added-voices.retry', $voice)],
            ['post', route('admin.added-voices.accept', $voice)],
            ['patch', route('admin.added-voices.rename', $voice)],
            ['put', route('admin.added-voices.offer', $voice)],
            ['delete', route('admin.added-voices.stop-offering', $voice)],
            ['delete', route('admin.added-voices.destroy', $voice)],
            ['get', route('admin.added-voices.audio', [$voice, $voice->take, 'en'])],
            ['get', route('admin.added-voices.audio', [$voice, $voice->take, 'sample'])],
        ];

        foreach ($requests as [$method, $url]) {
            $this->actingAs($editor)->json($method, $url)->assertForbidden();
            $this->actingAs($admin)->json($method, $url)->assertForbidden();
        }

        auth()->logout();
        foreach ($requests as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized();
        }

        $this->assertFalse($voice->refresh()->offered);
        Http::assertNothingSent();
    }

    public function test_it_is_refused_without_a_provider_key_but_works_while_the_ai_voice_is_off(): void
    {
        $this->fakeProvider();
        SiteSetting::where('key', AiVoice::SETTING_KEY)->update(['value' => '0']);
        $this->getJson(route('admin.added-voices.index'))->assertOk();
        $this->add()->assertCreated();

        config(['services.ai_voice.api_key' => ' ']);
        $this->getJson(route('admin.added-voices.index'))->assertNotFound();
        $this->add(['name' => 'Grandpa'])->assertNotFound();
        $this->deleteJson(route('admin.added-voices.destroy', AddedVoice::sole()))->assertNotFound();
        $this->assertSame(1, AddedVoice::count());
    }

    // What may be added

    public function test_the_list_shares_the_limits(): void
    {
        $this->getJson(route('admin.added-voices.index'))->assertOk()->assertExactJson([
            'voices' => [],
            'limits' => [
                'maxVoices' => 6, 'maxNameLength' => 40, 'minSeconds' => 6, 'maxSeconds' => 30,
                'recommendedSeconds' => [10, 15], 'maxKilobytes' => 10240,
            ],
        ]);
    }

    public static function badNames(): array
    {
        return [
            'none' => ['  '],
            'too long' => [str_repeat('a', 41)],
            'taken, in another case' => ['uNCLE joe'],
            'taken, without its accent' => ['Unclé Joe'],
            'a built-in voice' => ['woman'],
            'a built-in voice in another language' => ['Père Noël'],
        ];
    }

    #[DataProvider('badNames')]
    public function test_a_name_must_be_given_short_and_free(string $name): void
    {
        Queue::fake();
        AddedVoice::factory()->create(['name' => 'Uncle Joe']);

        $this->add(['name' => $name])->assertJsonValidationErrors('name');

        $this->assertSame(1, AddedVoice::count());
        $this->assertSame([], Storage::disk('s3')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_a_name_that_differs_by_more_than_accents_is_free(): void
    {
        Queue::fake();
        AddedVoice::factory()->create(['name' => 'Mom']);

        $this->add(['name' => 'Mom🎄'])->assertCreated();
        $this->add(['name' => '妈妈'])->assertCreated();
    }

    public function test_consent_is_required_and_recorded(): void
    {
        Queue::fake();

        $this->add(['consent' => false])->assertJsonValidationErrors('consent');
        $this->add(['consent' => null])->assertJsonValidationErrors('consent');
        $this->assertSame(0, AddedVoice::count());

        $this->freezeSecond();
        $this->add()->assertCreated();
        $voice = AddedVoice::sole();
        $this->assertTrue($voice->pending_consented_at->equalTo(now()));
        $this->assertTrue($voice->addedBy->is($this->admin));

        $voice->update(['status' => AddedVoice::READY]);
        $this->postJson(route('admin.added-voices.replace', $voice), ['sample' => $this->sample()])->assertJsonValidationErrors('consent');
    }

    public function test_a_sample_must_be_audio_long_enough_and_not_too_big(): void
    {
        Queue::fake();

        $this->add(['sample' => null])->assertJsonValidationErrors('sample');
        $this->add(['sample' => UploadedFile::fake()->createWithContent('a.txt', 'not audio at all')])->assertJsonValidationErrors('sample');
        $this->add(['sample' => UploadedFile::fake()->create('a.m4a', 10241, 'audio/mp4')])->assertJsonValidationErrors('sample');

        $this->sampleSeconds = 5.9;
        $this->add()->assertJsonValidationErrors(['sample' => 'at least 6 seconds']);
        $this->sampleSeconds = null;
        $this->add()->assertJsonValidationErrors('sample');

        $this->assertSame(0, AddedVoice::count());
        $this->assertSame([], Storage::disk('s3')->allFiles());

        // Longer than is kept is trimmed, not refused.
        $this->sampleSeconds = 31.0;
        $this->add()->assertCreated();
    }

    public function test_only_so_many_voices_may_be_added(): void
    {
        Queue::fake();
        config(['added_voices.max_voices' => 2]);
        AddedVoice::factory()->create();

        $this->add()->assertCreated();
        $this->add(['name' => 'Grandpa'])->assertJsonValidationErrors(['name' => 'up to 2']);

        $this->assertSame(2, AddedVoice::count());
    }

    public function test_messages_are_in_the_admins_language(): void
    {
        $this->admin->update(['locale' => 'fr']);

        $this->add(['name' => ''])->assertJsonValidationErrors(['name' => 'Donnez un nom à la voix.']);
    }

    // Making

    public function test_adding_a_voice_clones_the_sample_and_makes_audition_clips(): void
    {
        $this->fakeProvider();

        $answer = $this->add()->assertCreated()->json('voice');

        $voice = AddedVoice::sole();
        $this->assertSame(AddedVoice::READY, $voice->status);
        $this->assertSame('made-1', $voice->voice_id);
        $this->assertFalse($voice->offered);
        $this->assertSame($voice->key, $answer['key']);
        $this->assertTrue($answer['canOffer']);
        $this->assertNull($answer['replacement']);
        $this->assertStringStartsWith('added-', $voice->key);
        $this->assertLessThanOrEqual(64, strlen($voice->key));

        // The transcoded sample goes to DeepInfra, under no one's name.
        $parts = collect($this->added()[0]->data());
        $this->assertStringStartsWith('WAV:', $parts->firstWhere('name', 'files')['contents']);
        $this->assertStringEndsWith('.wav', $parts->firstWhere('name', 'files')['filename']);
        $this->assertStringNotContainsString('Grandma', $parts->pluck('contents')->implode(' '));

        // The site's rendition settings, in all three languages.
        $this->assertSame(3, $this->spoken());
        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), '/inference/')
            && $request['voice_id'] === 'made-1'
            && $request['language_id'] === 'fr'
            && $request['text'] === ClonedVoices::AUDITION_LINES['fr']
            && $request['exaggeration'] == ClonedVoices::rendition()['exaggeration']);

        $disk = Storage::disk('s3');
        $this->assertSame(['en.mp3', 'es.mp3', 'fr.mp3', 'sample.wav'], collect($disk->allFiles())->map(fn ($path) => basename($path))->sort()->values()->all());

        foreach ($disk->allFiles() as $path) {
            $this->assertSame('private', $disk->getVisibility($path));
        }
    }

    public function test_audition_clips_are_made_for_every_language(): void
    {
        $this->assertEqualsCanonicalizing(SetLocale::SUPPORTED_LOCALES, array_keys(ClonedVoices::AUDITION_LINES));
    }

    public function test_audition_clips_are_not_clips_and_spend_no_budget(): void
    {
        $this->fakeProvider();

        $this->add()->assertCreated();

        $this->assertSame(0, AiVoiceClip::count());
        $this->assertSame(0, AiVoiceService::charactersUsedToday());
    }

    public function test_adding_answers_before_the_voice_is_made(): void
    {
        Queue::fake();

        $this->add()->assertCreated()
            ->assertJsonPath('voice.status', AddedVoice::MAKING)
            ->assertJsonPath('voice.canOffer', false)
            ->assertJsonPath('voice.audio.live', null);

        Queue::assertPushed(MakeAddedVoice::class, 1);
        $this->assertSame('private', Storage::disk('s3')->getVisibility(AddedVoice::uploadPath(AddedVoice::sole()->key, AddedVoice::sole()->pending_take)));
    }

    public function test_a_retry_goes_on_from_the_last_finished_step(): void
    {
        // Clones, and speaks English, then breaks.
        $this->fakeProvider(function (ClientRequest $request) {
            return $this->down && str_contains($request->url(), '/inference/') && $request['language_id'] !== 'en'
                ? Http::response('secret provider detail', 500) : null;
        });

        $this->add()->assertCreated()
            ->assertJsonPath('voice.status', AddedVoice::FAILED)
            ->assertJsonPath('voice.failure', __('messages.ai_voice.added.failure.provider'))
            ->assertDontSee('secret provider detail');
        $voice = AddedVoice::sole();
        $this->assertSame('made-1', $voice->pending_voice_id);
        $this->putJson(route('admin.added-voices.offer', $voice))->assertConflict();

        $this->down = false;
        $this->postJson(route('admin.added-voices.retry', $voice))->assertOk()->assertJsonPath('voice.status', AddedVoice::READY);

        $this->assertCount(1, $this->added());
        $this->assertSame('made-1', $voice->refresh()->voice_id);
        // en and es (failed), then es and fr.
        $this->assertSame(4, $this->spoken());
        $this->postJson(route('admin.added-voices.retry', $voice))->assertConflict();
    }

    public function test_a_failed_upload_keeps_the_sample_for_the_retry(): void
    {
        $this->fakeProvider(fn (ClientRequest $request) => $this->down && str_ends_with($request->url(), 'voices/add') ? Http::response([], 503) : null);
        $this->add()->assertJsonPath('voice.status', AddedVoice::FAILED);
        $voice = AddedVoice::sole();
        Storage::disk('s3')->assertExists(AddedVoice::samplePath($voice->key, $voice->pending_take));

        $this->down = false;
        $this->postJson(route('admin.added-voices.retry', $voice))->assertJsonPath('voice.status', AddedVoice::READY);
        $this->assertCount(1, $this->provider);
    }

    public function test_a_voice_whose_answer_was_lost_is_found_again_not_made_twice(): void
    {
        $this->fakeProvider(function (ClientRequest $request) {
            if ($this->down && str_ends_with($request->url(), 'voices/add')) {
                $this->provider['made-silently'] = collect($request->data())->firstWhere('name', 'name')['contents'];
                throw new ConnectionException('timed out');
            }
        });
        $this->add()->assertJsonPath('voice.failure', __('messages.ai_voice.added.failure.provider'));

        $this->down = false;
        $this->postJson(route('admin.added-voices.retry', AddedVoice::sole()))->assertJsonPath('voice.status', AddedVoice::READY);

        $this->assertSame('made-silently', AddedVoice::sole()->voice_id);
        $this->assertCount(1, $this->provider);
    }

    public function test_each_kind_of_failure_says_what_to_do(): void
    {
        $this->fakeProvider(fn (ClientRequest $request) => str_ends_with($request->url(), 'voices/add') ? Http::response('insufficient speech', 422) : null);
        $this->add(['name' => 'Rejected'])->assertJsonPath('voice.failure', __('messages.ai_voice.added.failure.rejected'));

        $this->mock(VoiceSampleAudio::class, function ($mock) {
            $mock->shouldReceive('seconds')->andReturn(12.0);
            $mock->shouldReceive('toWav')->andThrow(new VoiceSampleUnreadable('no'));
        });
        $this->add(['name' => 'Unreadable'])->assertJsonPath('voice.failure', __('messages.ai_voice.added.failure.sample'));
        // Kept for the retry.
        $voice = AddedVoice::where('name', 'Unreadable')->sole();
        Storage::disk('s3')->assertExists(AddedVoice::uploadPath($voice->key, $voice->pending_take));
    }

    public function test_running_out_of_credit_raises_the_provider_alert(): void
    {
        Mail::fake();
        $this->admin->givePermissionTo('super admin');
        $this->fakeProvider(fn (ClientRequest $request) => str_ends_with($request->url(), 'voices/add') ? Http::response('no balance', 402) : null);

        $this->add()->assertJsonPath('voice.failure', __('messages.ai_voice.added.failure.quota'));

        Mail::assertSent(AiProviderQuotaAlertMail::class);
    }

    public function test_a_job_that_crashes_leaves_the_voice_failed(): void
    {
        $voice = AddedVoice::factory()->making()->create();

        (new MakeAddedVoice($voice->id, $voice->pending_take))->failed(new \RuntimeException('killed'));
        $this->assertSame(AddedVoice::FAILED, $voice->refresh()->status);

        // A late one, for a take since replaced, changes nothing.
        $voice->update(['status' => AddedVoice::MAKING, 'pending_take' => AddedVoice::newTake()]);
        (new MakeAddedVoice($voice->id, 'an-old-take'))->failed(null);
        $this->assertSame(AddedVoice::MAKING, $voice->refresh()->status);
    }

    public function test_a_queue_that_cannot_be_reached_leaves_everything_retryable(): void
    {
        $this->fakeProvider();
        $voice = AddedVoice::factory()->withReplacement()->create();
        config(['queue.connections.broken' => ['driver' => 'nonesuch'], 'queue.default' => 'broken']);

        $this->add()->assertCreated()->assertJsonPath('voice.status', AddedVoice::FAILED);
        $this->replace($voice)->assertOk()->assertJsonPath('voice.status', AddedVoice::FAILED)->assertJsonPath('voice.notRemoved', true);
        $this->assertCount(2, Storage::disk('s3')->allFiles());

        config(['queue.default' => 'sync']);
        foreach (AddedVoice::all() as $each) {
            $this->postJson(route('admin.added-voices.retry', $each))->assertOk()
                ->assertJsonPath('voice.status', AddedVoice::READY)
                ->assertJsonPath('voice.notRemoved', false);
        }
    }

    public function test_a_voice_whose_job_was_lost_can_be_retried_after_a_while(): void
    {
        Queue::fake();
        $this->add();
        $voice = AddedVoice::sole();
        $this->postJson(route('admin.added-voices.retry', $voice))->assertConflict();

        $this->getJson(route('admin.added-voices.index'))->assertJsonPath('voices.0.canRetry', false)->assertJsonPath('voices.0.canReplace', false);

        $this->travel(61)->minutes();
        $this->getJson(route('admin.added-voices.index'))->assertJsonPath('voices.0.canRetry', true);
        $this->postJson(route('admin.added-voices.retry', $voice))->assertOk()->assertJsonPath('voice.canRetry', false);
        $this->postJson(route('admin.added-voices.retry', $voice))->assertConflict();

        Queue::assertPushed(MakeAddedVoice::class, 2);

        $this->deleteJson(route('admin.added-voices.destroy', $voice))->assertJsonPath('voice.canRetry', false)->assertJsonPath('voice.inProgress', true);
        $this->travel(61)->minutes();
        $this->getJson(route('admin.added-voices.index'))->assertJsonPath('voices.0.canRetry', true)->assertJsonPath('voices.0.inProgress', false);
        $this->postJson(route('admin.added-voices.retry', $voice))->assertJsonPath('voice.canRetry', false)->assertJsonPath('voice.inProgress', true);
    }

    public function test_only_a_voice_with_something_left_to_delete_says_so(): void
    {
        Queue::fake();
        $left = ['discarded' => [['take' => 'old', 'voice_id' => 'old-id']]];
        $voice = AddedVoice::factory()->create(['discard_failed' => true]);
        $shown = fn () => $this->getJson(route('admin.added-voices.index'))->json('voices.0');

        $this->assertSame([false, false, false], [$shown()['notRemoved'], $shown()['canRetry'], $shown()['inProgress']]);

        $voice->update($left);
        $this->assertSame([true, true, false], [$shown()['notRemoved'], $shown()['canRetry'], $shown()['inProgress']]);

        // Being made as well: still worth watching.
        $this->replace($voice)->assertJsonPath('voice.inProgress', true);

        $voice->refresh()->update(['status' => AddedVoice::READY]);
        $this->postJson(route('admin.added-voices.retry', $voice))
            ->assertJsonPath('voice.notRemoved', false)
            ->assertJsonPath('voice.inProgress', true);
    }

    public function test_a_voice_removed_before_its_job_runs_is_not_made(): void
    {
        Queue::fake();
        $this->fakeProvider();
        $this->add();
        $voice = AddedVoice::sole();
        $job = new MakeAddedVoice($voice->id, $voice->pending_take);

        $this->deleteJson(route('admin.added-voices.destroy', $voice))->assertOk();
        app()->call([$job, 'handle']);
        $this->assertSame([], $this->added());

        $voice->delete();
        app()->call([$job, 'handle']);
        $this->assertSame([], $this->added());
    }

    public function test_a_voice_removed_while_it_is_cloned_is_deleted_at_the_provider(): void
    {
        Queue::fake();
        $this->add();
        $voice = AddedVoice::sole();
        $this->fakeProvider(function (ClientRequest $request) use ($voice) {
            if (str_ends_with($request->url(), 'voices/add')) {
                $this->deleteJson(route('admin.added-voices.destroy', $voice))->assertOk();
            }
        });

        app()->call([new MakeAddedVoice($voice->id, $voice->pending_take), 'handle']);
        $this->assertCount(1, $this->provider);
        $this->assertSame(0, $this->spoken());

        app()->call([new DiscardAddedVoiceTakes($voice->id), 'handle']);
        $this->assertSame([], $this->provider);
        $this->assertModelMissing($voice);
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    // Offering, and who hears it

    public function test_a_voice_is_picked_and_spoken_in_only_while_offered(): void
    {
        $this->fakeProvider();
        $this->add();
        $voice = AddedVoice::sole();
        $reader = User::factory()->create();

        $this->actingAs($reader)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('aiVoice.voices', ['woman', 'man'])->where('aiVoice.names', []));
        $this->speak($voice->key)->assertOk();
        $this->assertSame('woman', AiVoiceClip::sole()->voice);

        $this->actingAs($this->admin)->putJson(route('admin.added-voices.offer', $voice))->assertOk()->assertJsonPath('voice.offered', true);

        $this->actingAs($reader)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('aiVoice.voices', ['woman', 'man', $voice->key])
            ->where('aiVoice.default', 'woman')
            ->where('aiVoice.names', [$voice->key => 'Grandma']));
        $this->speak($voice->key)->assertOk();
        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), '/inference/')
            && $request['voice_id'] === 'made-1' && $request['text'] === 'Hello there');

        $this->actingAs($this->admin)->deleteJson(route('admin.added-voices.stop-offering', $voice))->assertOk();
        $this->actingAs($reader)->speak($voice->key, 'Goodbye')->assertOk();
        $this->assertSame('woman', AiVoiceClip::latest('id')->first()->voice);

        // Back again, the saved pick works, from the clip already made.
        $this->actingAs($this->admin)->putJson(route('admin.added-voices.offer', $voice));
        $this->assertSame(2, AiVoiceClip::where('voice', 'woman')->count());
        $this->actingAs($reader)->speak($voice->key)->assertOk();
        $this->assertSame(2, AiVoiceClip::where('voice', $voice->key)->sole()->hits);
    }

    public function test_adding_a_voice_never_changes_the_default(): void
    {
        AddedVoice::factory()->offered()->create();
        $first = AddedVoice::first();

        $this->assertSame('woman', ClonedVoices::default());
        config(['app.force_theme' => 'christmas']);
        $this->assertSame('santa', ClonedVoices::default());
        // A pick outlasts Christmas.
        $this->assertSame($first->key, ClonedVoices::resolve($first->key));

        // Unless there is no built-in voice to be it.
        config(['app.force_theme' => '', 'services.ai_voice.voices' => ['woman' => '', 'man' => '', 'santa' => '']]);
        $this->assertSame($first->key, ClonedVoices::default());
    }

    public function test_added_voices_come_after_the_built_in_ones_in_the_order_added(): void
    {
        [$b, $a] = [AddedVoice::factory()->offered()->create(['name' => 'B']), AddedVoice::factory()->offered()->create(['name' => 'A'])];

        $this->assertSame(['woman', 'man', $b->key, $a->key], ClonedVoices::available());
    }

    public function test_one_query_for_added_voices_per_request(): void
    {
        AddedVoice::factory()->count(3)->offered()->create();
        app()->forgetInstance(AddedVoice::OFFERED);
        DB::enableQueryLog();

        $this->get(route('dashboard'))->assertOk();

        $this->assertCount(1, array_filter(DB::getQueryLog(), fn ($query) => str_contains($query['query'], 'added_voices')));
    }

    public function test_no_query_for_added_voices_when_a_built_in_one_speaks(): void
    {
        $this->fakeProvider();
        DB::enableQueryLog();

        $this->speak('woman')->assertOk();

        $this->assertSame([], array_filter(DB::getQueryLog(), fn ($query) => str_contains($query['query'], 'added_voices')));
    }

    public function test_a_queue_worker_asks_again_for_each_job(): void
    {
        $this->assertSame(['woman', 'man'], ClonedVoices::available());
        // Another process offers a voice, so no model event here.
        AddedVoice::withoutEvents(fn () => AddedVoice::factory()->offered()->create());
        $this->assertCount(2, ClonedVoices::available());

        app()->forgetScopedInstances();

        $this->assertCount(3, ClonedVoices::available());
    }

    public function test_an_added_voices_clips_count_against_the_daily_limit(): void
    {
        $this->fakeProvider();
        $voice = AddedVoice::factory()->offered()->create();
        SiteSetting::where('key', AiVoice::LIMIT_SETTING_KEY)->update(['value' => '15']);

        $this->speak($voice->key)->assertOk();
        $this->speak($voice->key, 'Something else')->assertStatus(429);
    }

    // Looking after one

    public function test_renaming_remakes_nothing_and_keeps_picks(): void
    {
        $this->fakeProvider();
        $voice = AddedVoice::factory()->offered()->create(['name' => 'Granma']);
        $this->speak($voice->key);

        $this->patchJson(route('admin.added-voices.rename', $voice), ['name' => 'Grandma'])->assertOk()->assertJsonPath('voice.name', 'Grandma');
        // Its own name, in another case, isn't taken.
        $this->patchJson(route('admin.added-voices.rename', $voice), ['name' => 'GRANDMA'])->assertOk();
        AddedVoice::factory()->create(['name' => 'Grandpa']);
        $this->patchJson(route('admin.added-voices.rename', $voice), ['name' => 'grandpa'])->assertJsonValidationErrors('name');

        $this->speak($voice->key);
        $this->assertSame(2, AiVoiceClip::sole()->hits);
        $this->assertSame([$voice->key => 'GRANDMA'], ClonedVoices::addedNames());
    }

    public function test_a_replacement_waits_to_be_accepted_then_remakes_clips(): void
    {
        $this->fakeProvider();
        $this->add();
        $voice = AddedVoice::sole();
        $oldTake = $voice->take;
        $this->putJson(route('admin.added-voices.offer', $voice));
        $this->speak($voice->key);

        $this->replace($voice)->assertOk()
            ->assertJsonPath('voice.replacement', AddedVoice::sole()->pending_take)
            ->assertJsonPath('voice.offered', true);
        $this->speak($voice->key);
        $this->assertSame(1, AiVoiceClip::count());
        $this->audio($voice->refresh(), $voice->pending_take)->assertRedirect();
        $this->audio($voice, $voice->take)->assertRedirect();

        $this->accept($voice)->assertOk()->assertJsonPath('voice.replacement', null);
        $this->speak($voice->key);
        $this->assertSame(2, AiVoiceClip::count());
        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), '/inference/')
            && $request['voice_id'] === 'made-2' && $request['text'] === 'Hello there');

        // The old take is gone, everywhere.
        $this->assertSame(['made-2'], array_keys($this->provider));
        $this->assertSame([], array_filter(Storage::disk('s3')->allFiles(), fn ($path) => str_contains($path, $oldTake)));
        $this->assertSame([], $voice->refresh()->discarded);
        $this->accept($voice)->assertConflict();
    }

    public function test_only_the_replacement_that_was_listened_to_can_be_accepted(): void
    {
        Queue::fake();
        $voice = AddedVoice::factory()->withReplacement()->create();

        $this->accept($voice, 'the-one-before')->assertConflict();
        $this->postJson(route('admin.added-voices.accept', $voice))->assertJsonValidationErrors('take');
        $this->accept($voice, $voice->pending_take)->assertOk();
    }

    public function test_a_second_replacement_discards_the_first(): void
    {
        $this->fakeProvider();
        $this->add();
        $voice = AddedVoice::sole();

        $this->replace($voice);
        $this->replace($voice->refresh());

        $this->assertSame(['made-1', 'made-3'], array_keys($this->provider));
        $this->assertSame('made-1', $voice->refresh()->voice_id);
        $this->assertSame('made-3', $voice->pending_voice_id);
    }

    public function test_replacing_the_sample_of_a_voice_that_never_worked_needs_no_accepting(): void
    {
        $this->fakeProvider(fn (ClientRequest $request) => $this->down && str_ends_with($request->url(), 'voices/add') ? Http::response([], 422) : null);
        $this->add();
        $voice = AddedVoice::sole();

        $this->down = false;
        $this->replace($voice)->assertJsonPath('voice.status', AddedVoice::READY)->assertJsonPath('voice.replacement', null);

        $this->assertNotNull($voice->refresh()->voice_id);
        $this->assertCount(4, Storage::disk('s3')->allFiles());
    }

    public function test_a_failed_replacement_leaves_the_live_voice_speaking(): void
    {
        $this->fakeProvider(fn (ClientRequest $request) => str_ends_with($request->url(), 'voices/add') ? Http::response([], 500) : null);
        $voice = AddedVoice::factory()->offered()->create();

        $this->replace($voice)->assertJsonPath('voice.status', AddedVoice::FAILED)->assertJsonPath('voice.offered', true);

        $this->assertSame($voice->voice_id, ClonedVoices::voiceId($voice->key));
        $this->accept($voice)->assertConflict();
    }

    public function test_a_sample_cannot_be_replaced_while_one_is_being_made_or_removed(): void
    {
        Queue::fake();
        $voice = AddedVoice::factory()->making()->create();

        $this->replace($voice)->assertConflict();
        $voice->update(['status' => AddedVoice::REMOVING]);
        $this->replace($voice)->assertConflict();
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_a_replacements_consent_is_kept_apart_until_it_is_accepted(): void
    {
        Queue::fake();
        $this->freezeSecond();
        $agreed = now()->subYear()->startOfSecond();
        $voice = AddedVoice::factory()->create(['consented_at' => $agreed]);

        $this->replace($voice)->assertOk();
        $this->assertTrue($voice->refresh()->consented_at->equalTo($agreed));

        $voice->update(['status' => AddedVoice::READY, 'pending_voice_id' => 'new-id']);
        $this->accept($voice)->assertOk();
        $this->assertTrue($voice->refresh()->consented_at->equalTo(now()));
    }

    // Removing

    public function test_removing_a_voice_deletes_everything(): void
    {
        $this->fakeProvider();
        $this->add();
        $voice = AddedVoice::sole();
        $this->putJson(route('admin.added-voices.offer', $voice));
        $this->replace($voice->refresh());

        $this->deleteJson(route('admin.added-voices.destroy', $voice))->assertOk()->assertJsonPath('voice', null);

        $this->assertModelMissing($voice);
        $this->assertSame([], $this->provider);
        $this->assertSame([], Storage::disk('s3')->allFiles());
        $this->speak($voice->key)->assertOk();
        $this->assertSame('woman', AiVoiceClip::sole()->voice);
    }

    public function test_removing_stops_offering_at_once(): void
    {
        Queue::fake();
        $voice = AddedVoice::factory()->offered()->create();

        $this->deleteJson(route('admin.added-voices.destroy', $voice))->assertJsonPath('voice.status', AddedVoice::REMOVING);

        $this->assertSame(['woman', 'man'], ClonedVoices::available());
        $this->putJson(route('admin.added-voices.offer', $voice))->assertConflict();
        Queue::assertPushed(DiscardAddedVoiceTakes::class);
    }

    public function test_a_voice_already_gone_at_the_provider_counts_as_deleted(): void
    {
        $this->fakeProvider();
        $voice = AddedVoice::factory()->create();

        $this->deleteJson(route('admin.added-voices.destroy', $voice));

        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), $voice->voice_id));
        $this->assertModelMissing($voice);
    }

    public function test_a_removal_the_provider_refuses_is_marked_and_can_be_retried(): void
    {
        $this->fakeProvider(fn (ClientRequest $request) => $this->down && $request->method() === 'DELETE' ? Http::response([], 500) : null);
        $this->add();
        $voice = AddedVoice::sole();

        $this->deleteJson(route('admin.added-voices.destroy', $voice))
            ->assertJsonPath('voice.status', AddedVoice::REMOVING)
            ->assertJsonPath('voice.notRemoved', true);
        $this->assertCount(1, $this->provider);

        $this->down = false;
        $this->postJson(route('admin.added-voices.retry', $voice))->assertOk()->assertJsonPath('voice', null);
        $this->assertModelMissing($voice);
        $this->assertSame([], $this->provider);
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_an_old_take_the_provider_refuses_to_delete_is_marked_and_can_be_retried(): void
    {
        $this->fakeProvider(fn (ClientRequest $request) => $this->down && $request->method() === 'DELETE' ? Http::response([], 500) : null);
        $voice = AddedVoice::factory()->offered()->withReplacement()->create();

        $this->accept($voice)
            ->assertJsonPath('voice.status', AddedVoice::READY)
            ->assertJsonPath('voice.offered', true)
            ->assertJsonPath('voice.notRemoved', true);

        $this->down = false;
        $this->postJson(route('admin.added-voices.retry', $voice))->assertJsonPath('voice.notRemoved', false);
        $this->assertSame([], $voice->refresh()->discarded);
        $this->assertSame(AddedVoice::READY, $voice->status);
    }

    public function test_removing_finds_a_voice_whose_answer_was_lost(): void
    {
        $this->fakeProvider();
        $voice = AddedVoice::factory()->making()->create(['status' => AddedVoice::FAILED]);
        $this->provider = ['made-silently' => $voice->providerName($voice->pending_take), 'woman-id' => 'Woman'];

        $this->deleteJson(route('admin.added-voices.destroy', $voice));

        $this->assertSame(['woman-id'], array_keys($this->provider));
        $this->assertModelMissing($voice);
    }

    // Listening

    public function test_samples_and_audition_clips_play_through_a_short_lived_url(): void
    {
        $this->freezeSecond();
        $this->fakeProvider();
        $this->add();
        $voice = AddedVoice::sole();

        foreach (['sample', 'en', 'es', 'fr'] as $clip) {
            $location = $this->audio($voice, $voice->take, $clip)->assertRedirect()->headers->get('Location');
            $this->assertStringEndsWith('expiration='.now()->addMinutes(5)->getTimestamp(), $location);
        }

        $this->audio($voice, 'another-take')->assertNotFound();
        Storage::disk('s3')->delete(AddedVoice::auditionPath($voice->key, $voice->take, 'es'));
        $this->audio($voice, $voice->take, 'es')->assertNotFound();
    }

    // The real ffmpeg

    public function test_ffmpeg_measures_and_trims_a_real_sample(): void
    {
        if (! (new ExecutableFinder)->find(config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg'))) {
            $this->markTestSkipped('ffmpeg is not installed.');
        }

        $audio = new VoiceSampleAudio;
        $recording = resource_path('ai-voice/voices/man.wav');
        $seconds = $audio->seconds($recording);
        $this->assertEqualsWithDelta((filesize($recording) - 44) / 48000, $seconds, 0.1);

        config(['added_voices.max_seconds' => 8]);
        $out = tempnam(sys_get_temp_dir(), 'sample-');
        $audio->toWav($recording, $out);
        $this->assertEqualsWithDelta(8.0, $audio->seconds($out), 0.05);
        $this->assertSame(24000, unpack('V', file_get_contents($out, false, null, 24, 4))[1]);

        config(['laravel-ffmpeg.ffmpeg.binaries' => '/nonexistent/ffmpeg']);
        $this->assertThrows(fn () => $audio->seconds($recording), \RuntimeException::class);
        config(['laravel-ffmpeg.ffmpeg.binaries' => 'ffmpeg']);

        file_put_contents($out, 'not audio');
        $this->assertNull($audio->seconds($out));
        unlink($out);
    }
}
