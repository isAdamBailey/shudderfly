<?php

namespace Tests\Feature;

use App\Jobs\GenerateAiVoiceClip;
use App\Mail\AiProviderQuotaAlertMail;
use App\Models\AiVoiceClip;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\AiVoiceService;
use App\Support\AiVoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AiVoiceTest extends TestCase
{
    use RefreshDatabase;

    private const AUDIO = 'ID3-fake-mp3-bytes';

    // DeepInfra's reply when the model is overloaded, verbatim from production.
    private const BUSY = ['detail' => 'Model busy, retry later'];

    protected function setUp(): void
    {
        parent::setUp();

        // Not December, when Santa is the default voice.
        $this->travelTo('2026-11-15 12:00:00');
        Storage::fake('s3');
        SiteSetting::where('key', AiVoice::SETTING_KEY)->update(['value' => '1']);

        $this->actingAs(User::factory()->create());
    }

    private function fakeProvider(int $status = 200): void
    {
        Http::fake([
            'ai-voice.test/*' => Http::response(
                $status === 200 ? self::AUDIO : ['error' => 'boom'],
                $status,
                $status === 200 ? ['Content-Type' => 'audio/mpeg'] : [],
            ),
        ]);
    }

    private function speak(array $overrides = [])
    {
        return $this->postJson(route('ai-voice.speak'), array_merge([
            'text' => 'Hello  there @friend',
            'locale' => 'en',
            'voice' => 'man',
        ], $overrides));
    }

    public function test_a_miss_generates_stores_and_indexes_the_clip(): void
    {
        $this->fakeProvider();

        $response = $this->speak(['locale' => 'es'])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://ai-voice.test/v1/inference/ResembleAI/chatterbox-multilingual'
            && $request['text'] === 'Hello there friend'
            && $request['voice_id'] === 'man-id'
            && $request['language_id'] === 'es'
            && $request['response_format'] === 'mp3'
            && $request['exaggeration'] == 0.65
            && $request['cfg'] == 0.4
            && $request['temperature'] == 0.8
            && $request['seed'] === 1234
            && ! isset($request['speed'])
            && $request->hasHeader('Authorization', 'Bearer testing'));

        $clip = AiVoiceClip::sole();
        $this->assertSame('es', $clip->locale);
        $this->assertSame('man', $clip->voice);
        $this->assertSame('ResembleAI/chatterbox-multilingual', $clip->model);
        $this->assertSame(18, $clip->characters);
        $this->assertSame(1, $clip->hits);
        $this->assertSame("ai-voice/es/{$clip->hash}.mp3", $clip->path);
        Storage::disk('s3')->assertExists($clip->path);
        $this->assertSame(self::AUDIO, Storage::disk('s3')->get($clip->path));
        $response->assertJson(['url' => $clip->url]);
    }

    public function test_a_repeat_request_is_served_from_the_cache(): void
    {
        $this->fakeProvider();

        $first = $this->speak()->assertOk()->json('url');
        // Same words after normalization hit the same clip.
        $second = $this->speak(['text' => ' Hello there friend '])->assertOk()->json('url');

        $this->assertSame($first, $second);
        Http::assertSentCount(1);
        $clip = AiVoiceClip::sole();
        $this->assertSame(2, $clip->hits);
        $this->assertNotNull($clip->last_played_at);
    }

    public function test_a_requested_speed_is_ignored_so_one_clip_serves_every_rate(): void
    {
        $this->fakeProvider();

        $first = $this->speak(['speed' => 1.25])->assertOk()->json('url');
        $second = $this->speak()->assertOk()->json('url');
        $this->postJson(route('ai-voice.prefetch'), [
            'text' => 'Hello there friend', 'locale' => 'en', 'voice' => 'man', 'speed' => 3,
        ])->assertOk()->assertJson(['url' => $first]);

        $this->assertSame($first, $second);
        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $request) => ! isset($request['speed']));
        $this->assertSame(2, AiVoiceClip::sole()->hits);
    }

    public static function clipIdentity(): array
    {
        return [
            'the voice id' => [[], ['services.ai_voice.voices.man' => 'man-id-2']],
            'a rendition setting' => [[], ['services.ai_voice.rendition.exaggeration' => 0.7]],
            'the seed' => [[], ['services.ai_voice.rendition.seed' => 99]],
            'the language' => [['locale' => 'fr'], []],
            'the voice' => [['voice' => 'woman'], []],
            'the text' => [['text' => 'Hello there'], []],
        ];
    }

    #[DataProvider('clipIdentity')]
    public function test_a_clip_is_remade_when_anything_that_changes_its_sound_changes(array $request, array $config): void
    {
        $this->fakeProvider();
        $this->speak()->assertOk();

        config($config);
        $this->speak($request)->assertOk();

        Http::assertSentCount(2);
        $this->assertSame(2, AiVoiceClip::count());
    }

    public static function voiceChoices(): array
    {
        return [
            'the man' => [null, 'man', 'man'],
            'the woman' => [null, 'woman', 'woman'],
            'no pick' => [null, null, 'woman'],
            'an old kokoro pick' => [null, 'af_heart', 'woman'],
            'santa outside christmas' => [null, 'santa', 'woman'],
            'no pick at christmas' => ['christmas', null, 'santa'],
            'santa at christmas' => ['christmas', 'santa', 'santa'],
            'the man at christmas' => ['christmas', 'man', 'man'],
            'an unknown voice at christmas' => ['christmas', 'nope', 'santa'],
        ];
    }

    #[DataProvider('voiceChoices')]
    public function test_the_voice_spoken_in_follows_the_pick_and_the_season(?string $theme, ?string $voice, string $expected): void
    {
        config(['app.force_theme' => $theme]);
        $this->fakeProvider();

        $this->speak(['voice' => $voice])->assertOk();

        Http::assertSent(fn (ClientRequest $request) => $request['voice_id'] === "{$expected}-id");
        $this->assertSame($expected, AiVoiceClip::sole()->voice);
    }

    public function test_a_voice_without_a_voice_id_is_never_spoken_in(): void
    {
        config(['app.force_theme' => 'christmas', 'services.ai_voice.voices.santa' => '']);
        $this->fakeProvider();

        $this->speak(['voice' => 'santa'])->assertOk();

        Http::assertSent(fn (ClientRequest $request) => $request['voice_id'] === 'woman-id');
    }

    public function test_is_off_when_no_voice_has_a_voice_id(): void
    {
        config(['services.ai_voice.voices' => ['woman' => '', 'man' => null, 'santa' => '']]);
        $this->fakeProvider();

        $this->speak()->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_the_native_json_response_shape_is_accepted(): void
    {
        Http::fake([
            'ai-voice.test/*' => Http::response([
                'audio' => 'data:audio/mp3;base64,'.base64_encode(self::AUDIO),
            ]),
        ]);

        $this->speak()->assertOk();

        $this->assertSame(self::AUDIO, Storage::disk('s3')->get(AiVoiceClip::sole()->path));
    }

    public function test_returns_404_when_the_flag_is_off(): void
    {
        SiteSetting::where('key', AiVoice::SETTING_KEY)->update(['value' => '0']);
        $this->fakeProvider();

        $this->speak()->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_returns_503_when_the_provider_fails(): void
    {
        $this->fakeProvider(500);

        $this->speak()->assertStatus(503);

        // One retry on a server error, then give up.
        Http::assertSentCount(2);

        $this->assertSame(0, AiVoiceClip::count());
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_a_live_play_waits_on_the_provider_as_long_as_a_prefetch(): void
    {
        // The client has fallen back by then either way; a shorter live wait
        // only threw away slow page clips and paused the provider.
        config(['services.ai_voice.timeout' => 20]);
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[$request['text']] = $options['timeout'];

            return Http::response(self::AUDIO, 200, ['Content-Type' => 'audio/mpeg']);
        });

        $this->speak(['text' => 'live'])->assertOk();
        $this->postJson(route('ai-voice.prefetch'), ['text' => 'ahead', 'locale' => 'en'])->assertOk();

        $this->assertSame(['live' => 20, 'ahead' => 20], $timeouts);
    }

    public function test_a_queued_clip_waits_on_the_provider_for_the_job_timeout(): void
    {
        // Nobody is waiting on a queued clip, so a long one may finish.
        config(['services.ai_voice.timeout' => 20, 'services.ai_voice.job_timeout' => 30]);
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return Http::response(self::AUDIO, 200, ['Content-Type' => 'audio/mpeg']);
        });

        $this->assertTrue((new GenerateAiVoiceClip('queued', 'en'))->handle(app(AiVoiceService::class)));
        $this->speak(['text' => 'live'])->assertOk();

        $this->assertSame([30, 20], $timeouts);
    }

    public function test_a_queued_clip_finishes_inside_the_job_timeout(): void
    {
        // Two attempts (3 s connect each), the retry sleep and the upload.
        $this->assertGreaterThanOrEqual(
            2 * (3 + config('services.ai_voice.job_timeout')) + 10,
            (new GenerateAiVoiceClip('x', 'en'))->timeout,
        );
        $this->assertLessThan(config('queue.connections.database.retry_after'), (new GenerateAiVoiceClip('x', 'en'))->timeout);
    }

    public function test_a_timeout_is_not_retried(): void
    {
        // A retry here could bill the same clip twice.
        Http::fake(['ai-voice.test/*' => Http::failedConnection()]);

        $this->speak()->assertStatus(503);

        Http::assertSentCount(1);
    }

    public function test_a_provider_timeout_is_not_logged(): void
    {
        $logged = $this->recordLogs();
        Http::fake(['ai-voice.test/*' => Http::failedConnection()]);

        foreach (['one', 'two'] as $text) {
            $this->speak(['text' => $text])->assertStatus(503);
        }

        $this->assertSame([], $logged->filter(fn ($log) => str_starts_with($log->message, 'AI voice'))->all());
    }

    public function test_a_pause_is_logged_once_as_a_warning(): void
    {
        $logged = $this->recordLogs();
        $this->pauseProvider();

        foreach (['four', 'five'] as $text) {
            $this->speak(['text' => $text])->assertStatus(503);
        }

        $voice = $logged->filter(fn ($log) => str_starts_with($log->message, 'AI voice'));
        $this->assertCount(1, $voice);
        $this->assertSame('warning', $voice->sole()->level);
        $this->assertStringContainsString('paused', $voice->sole()->message);
    }

    public function test_a_pause_logs_the_failure_that_started_it(): void
    {
        $logged = $this->recordLogs();
        $this->pauseProvider();

        $context = $logged->sole(fn ($log) => str_contains($log->message, 'paused'))->context;
        $this->assertSame(3, $context['failures']);
        $this->assertSame(config('services.ai_voice.timeout'), $context['timeout_seconds']);
        $this->assertSame(mb_strlen('three'), $context['characters']);
        $this->assertNotSame('', $context['error']);
    }

    public function test_a_provider_error_is_logged_as_an_error(): void
    {
        $logged = $this->recordLogs();
        $this->fakeProvider(500);

        $this->speak()->assertStatus(503);

        $this->assertTrue($logged->contains(fn ($log) => $log->level === 'error'
            && str_contains($log->message, 'generation failed')
            && $log->context['status'] === 500));
    }

    private function fakeBusyProvider(): void
    {
        Http::fake(['ai-voice.test/*' => Http::response(self::BUSY, 429)]);
    }

    public function test_a_busy_provider_is_logged_as_a_warning_without_a_credits_alert(): void
    {
        Mail::fake();
        Permission::findOrCreate('super admin');
        User::factory()->create()->givePermissionTo('super admin');
        $logged = $this->recordLogs();
        $this->fakeBusyProvider();

        $this->speak()->assertStatus(503);

        $voice = $logged->filter(fn ($log) => str_starts_with($log->message, 'AI voice'));
        $this->assertSame(['warning'], $voice->pluck('level')->unique()->values()->all());
        Mail::assertNothingSent();
        // Not retried: it is asking us to back off.
        Http::assertSentCount(1);
    }

    public function test_repeated_busy_replies_pause_the_provider(): void
    {
        $logged = $this->recordLogs();
        $this->fakeBusyProvider();

        foreach (['one', 'two', 'three', 'four'] as $text) {
            $this->speak(['text' => $text])->assertStatus(503);
        }

        Http::assertSentCount(3);
        $pause = $logged->sole(fn ($log) => str_contains($log->message, 'paused'));
        $this->assertSame('warning', $pause->level);
        $this->assertStringContainsString('Model busy', $pause->context['error']);
    }

    public function test_a_busy_reply_gives_the_reserved_characters_back(): void
    {
        // Unlike a timeout, a busy reply made no audio and was not billed.
        $this->fakeBusyProvider();

        $this->speak()->assertStatus(503);

        $this->assertSame(0, AiVoiceService::charactersUsedToday());
    }

    public function test_a_busy_reply_does_not_reset_the_failure_count(): void
    {
        Http::fake(['ai-voice.test/*' => Http::sequence()
            ->pushFailedConnection()
            ->pushFailedConnection()
            ->push(self::BUSY, 429),
        ]);

        foreach (['one', 'two', 'three'] as $text) {
            $this->speak(['text' => $text])->assertStatus(503);
        }

        $this->assertTrue(AiVoiceService::paused());
    }

    /**
     * @return Collection<int, MessageLogged>
     */
    private function recordLogs(): Collection
    {
        $logged = collect();
        Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logged) {
            $logged->push($event);
        });

        return $logged;
    }

    /** Times out enough requests in a row to pause the provider. */
    private function pauseProvider(): void
    {
        Http::fake(['ai-voice.test/*' => Http::failedConnection()]);
        foreach (['one', 'two', 'three'] as $text) {
            $this->speak(['text' => $text])->assertStatus(503);
        }
    }

    public function test_repeated_timeouts_pause_the_provider(): void
    {
        $this->pauseProvider();
        $charged = AiVoiceService::charactersUsedToday();

        $this->speak(['text' => 'four'])->assertStatus(503);

        // Refused without waiting on the provider or charging the budget.
        Http::assertSentCount(3);
        $this->assertSame($charged, AiVoiceService::charactersUsedToday());
    }

    public function test_cached_clips_still_play_while_the_provider_is_paused(): void
    {
        $this->fakeProvider();
        $this->speak()->assertOk();

        $this->pauseProvider();

        $this->speak()->assertOk()->assertJsonPath('url', AiVoiceClip::sole()->url);
    }

    public function test_an_answer_from_the_provider_resets_the_failure_count(): void
    {
        Http::fake(['ai-voice.test/*' => Http::sequence()
            ->pushFailedConnection()
            ->pushFailedConnection()
            ->push(self::AUDIO, 200, ['Content-Type' => 'audio/mpeg'])
            ->pushFailedConnection()
            ->pushFailedConnection()
            ->push(self::AUDIO, 200, ['Content-Type' => 'audio/mpeg']),
        ]);

        foreach (['one', 'two', 'three', 'four', 'five'] as $text) {
            $this->speak(['text' => $text]);
        }

        $this->speak(['text' => 'six'])->assertOk();
        Http::assertSentCount(6);
    }

    public function test_after_a_pause_one_more_failure_pauses_again(): void
    {
        $this->pauseProvider();

        $this->travel(301)->seconds();

        $this->speak(['text' => 'four'])->assertStatus(503);
        $this->speak(['text' => 'five'])->assertStatus(503);

        // 'four' probed the provider; 'five' was refused without trying.
        Http::assertSentCount(4);
    }

    public function test_each_failure_keeps_the_count_alive_through_a_long_outage(): void
    {
        Http::fake(['ai-voice.test/*' => Http::failedConnection()]);

        // Sparse failures still add up, and the count outlives the pause.
        foreach (['one' => 0, 'two' => 500, 'three' => 300] as $text => $wait) {
            $this->travel($wait)->seconds();
            $this->speak(['text' => $text]);
        }
        $this->travel(301)->seconds();

        $this->speak(['text' => 'four'])->assertStatus(503);
        $this->speak(['text' => 'five'])->assertStatus(503);

        Http::assertSentCount(4);
    }

    private function setDailyLimit(string $value): void
    {
        SiteSetting::where('key', AiVoice::LIMIT_SETTING_KEY)->update(['value' => $value]);
    }

    public function test_returns_429_without_calling_the_provider_once_the_daily_limit_is_spent(): void
    {
        $this->fakeProvider();
        $this->setDailyLimit('100');
        AiVoiceClip::factory()->create(['characters' => 90]);

        // "Hello there friend" is 18 characters: 90 + 18 > 100.
        $this->speak()->assertStatus(429);

        Http::assertNothingSent();
        $this->assertSame(1, AiVoiceClip::count());
    }

    public function test_a_clip_that_fits_the_remaining_budget_is_generated(): void
    {
        $this->fakeProvider();
        $this->setDailyLimit('100');
        AiVoiceClip::factory()->create(['characters' => 82]);

        $this->speak()->assertOk();

        Http::assertSentCount(1);
    }

    public function test_cached_clips_still_play_once_the_daily_limit_is_spent(): void
    {
        $this->fakeProvider();
        $url = $this->speak()->assertOk()->json('url');
        $this->setDailyLimit('0');

        $this->speak()->assertOk()->assertJson(['url' => $url]);

        Http::assertSentCount(1);
        $this->assertSame(2, AiVoiceClip::sole()->hits);
    }

    public function test_the_budget_day_starts_at_local_midnight_not_utc(): void
    {
        // 06:00 UTC on Oct 7 is still 23:00 on Oct 6 in Los Angeles.
        $this->travelTo(Carbon::parse('2026-10-07 06:00:00', 'UTC'));
        $this->fakeProvider();
        $this->setDailyLimit('100');
        // 01:00 Oct 6 in Los Angeles: the same local day, a different UTC day.
        AiVoiceClip::factory()->create(['characters' => 90, 'created_at' => Carbon::parse('2026-10-06 08:00:00', 'UTC')]);

        $this->speak()->assertStatus(429);
    }

    public function test_clips_made_before_the_local_day_do_not_count_against_the_limit(): void
    {
        $this->travelTo(Carbon::parse('2026-10-07 06:00:00', 'UTC'));
        $this->fakeProvider();
        $this->setDailyLimit('100');
        // 23:00 Oct 5 in Los Angeles.
        AiVoiceClip::factory()->create(['characters' => 100, 'created_at' => Carbon::parse('2026-10-06 06:00:00', 'UTC')]);

        $this->speak()->assertOk();
    }

    public function test_a_provider_error_gives_the_reserved_characters_back(): void
    {
        $this->setDailyLimit('100');
        AiVoiceClip::factory()->create(['characters' => 82]);
        Http::fake(['ai-voice.test/*' => Http::sequence()
            ->push(['error' => 'boom'], 500)
            ->push(['error' => 'boom'], 500)
            ->push(self::AUDIO, 200, ['Content-Type' => 'audio/mpeg'])]);

        $this->speak()->assertStatus(503);
        // 82 + 18 still fits, so the failed attempt was not charged.
        $this->speak()->assertOk();
    }

    public function test_a_timed_out_request_stays_charged_because_it_may_have_been_billed(): void
    {
        $this->setDailyLimit('100');
        AiVoiceClip::factory()->create(['characters' => 64]);
        Http::fake(['ai-voice.test/*' => Http::sequence()
            ->pushFailedConnection()
            ->push(self::AUDIO, 200, ['Content-Type' => 'audio/mpeg'])]);

        $this->speak()->assertStatus(503);
        // 64 + 18 charged for the timeout, + 18 more = 100: still fits.
        $this->speak()->assertOk();
        // Now 118 of 100 would be needed.
        $this->speak(['text' => 'Something new to say'])->assertStatus(429);

        Http::assertSentCount(2);
    }

    #[DataProvider('invalidLimits')]
    public function test_a_blank_or_non_numeric_limit_falls_back_to_the_default(string $value): void
    {
        $this->setDailyLimit($value);

        $this->assertSame(AiVoice::DEFAULT_DAILY_CHARACTER_LIMIT, AiVoice::dailyCharacterLimit());
    }

    public static function invalidLimits(): array
    {
        return [
            'blank' => [''],
            'words' => ['lots'],
        ];
    }

    public function test_is_off_when_no_api_key_is_configured(): void
    {
        config(['services.ai_voice.api_key' => null]);
        $this->fakeProvider();

        $this->speak()->assertNotFound();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('aiVoice', null));

        Http::assertNothingSent();
    }

    public function test_a_quota_failure_alerts_super_admins_about_the_ai_voice(): void
    {
        Mail::fake();
        Permission::findOrCreate('super admin');
        User::factory()->create()->givePermissionTo('super admin');
        $this->fakeProvider(402);

        $this->speak()->assertStatus(503);

        Mail::assertSent(AiProviderQuotaAlertMail::class, fn (AiProviderQuotaAlertMail $mail) => $mail->provider === 'deepinfra'
            && str_contains($mail->context, 'AI voice')
            && str_contains($mail->render(), $mail->context));
    }

    public function test_a_row_stored_by_a_racing_request_is_reused_instead_of_failing(): void
    {
        $hash = AiVoiceService::hashFor('Hello there friend', 'en', 'man-id');

        // Another host (no shared lock) finishes the same clip while this
        // request is still waiting on the provider.
        Http::fake(function () use ($hash) {
            AiVoiceClip::create([
                'hash' => $hash, 'locale' => 'en', 'voice' => 'man', 'model' => 'ResembleAI/chatterbox-multilingual',
                'speed' => 1, 'characters' => 18, 'path' => "ai-voice/en/{$hash}.mp3",
            ]);

            return Http::response(self::AUDIO, 200, ['Content-Type' => 'audio/mpeg']);
        });

        $this->speak()->assertOk()->assertJson(['url' => AiVoiceClip::sole()->url]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        auth()->logout();

        $this->post(route('ai-voice.speak'), ['text' => 'Hi', 'locale' => 'en'])
            ->assertRedirect(route('login'));
    }

    public function test_input_is_validated(): void
    {
        $this->fakeProvider();

        $this->speak(['text' => ''])->assertJsonValidationErrors('text');
        $this->speak(['text' => str_repeat('a', AiVoiceService::MAX_CHARACTERS + 1)])->assertJsonValidationErrors('text');
        $this->speak(['locale' => 'de'])->assertJsonValidationErrors('locale');
        $this->speak(['text' => ' @@ '])->assertJsonValidationErrors('text');
        $this->speak(['text' => '... — !!!'])->assertJsonValidationErrors('text');

        Http::assertNothingSent();
    }

    public function test_requests_are_throttled(): void
    {
        $this->fakeProvider();

        for ($i = 0; $i < 60; $i++) {
            $this->speak()->assertOk();
        }

        $this->speak()->assertTooManyRequests();
        Http::assertSentCount(1);
    }

    public function test_ai_voice_prop_is_shared_only_when_enabled(): void
    {
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('aiVoice.voices', ['woman', 'man'])
            ->where('aiVoice.default', 'woman')
        );

        config(['app.force_theme' => 'christmas']);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('aiVoice.voices', ['woman', 'man', 'santa'])
            ->where('aiVoice.default', 'santa')
        );

        SiteSetting::where('key', AiVoice::SETTING_KEY)->update(['value' => '0']);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('aiVoice', null)
        );
    }

    public function test_ai_voice_prop_is_not_shared_with_guests(): void
    {
        auth()->logout();

        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
            ->where('aiVoice', null)
        );
    }

    public function test_the_service_rejects_text_that_normalizes_to_nothing(): void
    {
        foreach ([' @ ', '... — !!!'] as $text) {
            try {
                app(AiVoiceService::class)->clipFor($text, 'en', null);
                $this->fail('Expected empty or punctuation-only text to be rejected.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_normalize_matches_the_client_cleanup(): void
    {
        $this->assertSame('Hi there friend', AiVoiceService::normalize("  Hi\n\tthere  @friend "));
    }
}
