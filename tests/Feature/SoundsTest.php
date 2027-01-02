<?php

namespace Tests\Feature;

use App\Events\MessageCreated;
use App\Jobs\StoreSoundAudio;
use App\Models\SiteSetting;
use App\Models\Sound;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionObject;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SoundsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');

        SiteSetting::where('key', 'sounds_enabled')->update(['value' => '1']);
    }

    // ── Access / gating ────────────────────────────────────────────────────────

    public function test_sounds_page_requires_authentication(): void
    {
        $response = $this->get(route('sounds.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_legacy_sounds_url_redirects_to_exhibit_when_disabled(): void
    {
        SiteSetting::where('key', 'sounds_enabled')->update(['value' => '0']);

        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('sounds.index'));
        $response->assertRedirect(route('games.index', ['scene' => 'guster-house.exhibit']));
    }

    public function test_legacy_sounds_url_redirects_to_exhibit_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Sound::factory()->count(3)->create();

        $response = $this->get(route('sounds.index'));
        $response->assertRedirect(route('games.index', ['scene' => 'guster-house.exhibit']));
    }

    public function test_soundboard_sounds_default_to_newly_added(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Sound::factory()->create([
            'title' => 'Middle',
            'created_at' => now()->subDay(),
        ]);
        Sound::factory()->create([
            'title' => 'Oldest',
            'created_at' => now()->subDays(3),
        ]);
        Sound::factory()->create([
            'title' => 'Newest',
            'created_at' => now(),
        ]);

        $this->get(route('games.index'))->assertInertia(
            fn ($page) => $page
                ->component('Games/Index')
                ->where('soundboardSort', 'newest')
                ->where('soundboardSounds.0.title', 'Newest')
                ->where('soundboardSounds.1.title', 'Middle')
                ->where('soundboardSounds.2.title', 'Oldest')
        );

        $this->get(route('games.index', ['sound_sort' => 'nope']))->assertInertia(
            fn ($page) => $page
                ->where('soundboardSort', 'newest')
                ->where('soundboardSounds.0.title', 'Newest')
        );
    }

    public function test_soundboard_sounds_can_be_ordered_alphabetically(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Sound::factory()->create([
            'title' => 'Middle',
            'created_at' => now()->subDay(),
        ]);
        Sound::factory()->create([
            'title' => 'Oldest',
            'created_at' => now()->subDays(3),
        ]);
        Sound::factory()->create([
            'title' => 'Newest',
            'created_at' => now(),
        ]);

        $this->get(route('games.index', ['sound_sort' => 'alphabetical']))->assertInertia(
            fn ($page) => $page
                ->component('Games/Index')
                ->where('soundboardSort', 'alphabetical')
                ->where('soundboardSounds.0.title', 'Middle')
                ->where('soundboardSounds.1.title', 'Newest')
                ->where('soundboardSounds.2.title', 'Oldest')
        );
    }

    // ── Store ─────────────────────────────────────────────────────────────────

    public function test_admin_can_upload_a_sound(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $file = UploadedFile::fake()->create('clip.m4a', 100, 'audio/mp4');

        $response = $this->post(route('sounds.store'), [
            'title' => 'Test Fart',
            'emoji' => '💨',
            'audio' => $file,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseCount('sounds', 0);

        Bus::assertDispatched(StoreSoundAudio::class, function (StoreSoundAudio $job): bool {
            $r = new ReflectionObject($job);
            $pathProp = $r->getProperty('localRelativePath');
            $pathProp->setAccessible(true);
            $titleProp = $r->getProperty('title');
            $titleProp->setAccessible(true);
            $emojiProp = $r->getProperty('emoji');
            $emojiProp->setAccessible(true);

            $path = $pathProp->getValue($job);
            $title = $titleProp->getValue($job);
            $emoji = $emojiProp->getValue($job);

            if ($title !== 'Test Fart' || $emoji !== '💨' || ! is_string($path) || ! str_starts_with($path, 'tmp/sounds/')) {
                return false;
            }

            return Storage::disk('local')->exists($path);
        });
    }

    public function test_m4a_upload_job_skips_transcode_and_stores_on_s3(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $fixturePath = base_path('tests/fixtures/silence.m4a');
        $this->assertFileExists($fixturePath);

        Storage::disk('local')->put(
            'tmp/sounds/clip.m4a',
            file_get_contents($fixturePath)
        );

        StoreSoundAudio::dispatchSync('tmp/sounds/clip.m4a', 'Silence', '🔇');

        $this->assertDatabaseHas('sounds', ['title' => 'Silence', 'emoji' => '🔇']);
        $sound = Sound::query()->first();
        $this->assertNotNull($sound);
        $this->assertSame(
            file_get_contents($fixturePath),
            Storage::disk('s3')->get($sound->getRawOriginal('audio_path'))
        );
        Storage::disk('local')->assertMissing('tmp/sounds/clip.m4a');
    }

    /** @return array<string, array{string, list<string>}> */
    public static function recordings(): array
    {
        return [
            'an MP4 with a picture' => ['clip.mp4', ['-f', 'lavfi', '-i', 'testsrc=d=1:s=64x64', '-shortest']],
            'a fragmented MP4, as Safari records' => ['clip.m4a', ['-f', 'mp4', '-movflags', 'frag_keyframe+empty_moov']],
            'a WebM, as Chrome and Firefox record' => ['clip.webm', ['-c:a', 'libopus']],
        ];
    }

    /** @param  list<string>  $options */
    #[DataProvider('recordings')]
    public function test_upload_job_makes_a_plain_m4a_of(string $name, array $options): void
    {
        if (! (new ExecutableFinder)->find(config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg'))) {
            $this->markTestSkipped('ffmpeg is not installed.');
        }

        $disk = Storage::fake('local');
        $disk->makeDirectory('tmp/sounds');
        (new Process([
            config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg'), '-loglevel', 'error',
            '-f', 'lavfi', '-i', 'sine=d=1', ...$options, $disk->path("tmp/sounds/{$name}"),
        ]))->mustRun();
        $this->assertStringStartsWith('video/', mime_content_type($disk->path("tmp/sounds/{$name}")));

        StoreSoundAudio::dispatchSync("tmp/sounds/{$name}", 'Recorded', null);

        $key = Sound::query()->firstOrFail()->getRawOriginal('audio_path');
        $this->assertSame('audio/x-m4a', mime_content_type(Storage::disk('s3')->path($key)));
        $disk->assertMissing("tmp/sounds/{$name}");
    }

    public function test_regular_user_cannot_upload_a_sound(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $file = UploadedFile::fake()->create('fart.m4a', 100, 'audio/mp4');

        $response = $this->post(route('sounds.store'), [
            'title' => 'Test Fart',
            'emoji' => '💨',
            'audio' => $file,
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseCount('sounds', 0);
    }

    public function test_store_validates_required_fields(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $response = $this->post(route('sounds.store'), []);

        $response->assertSessionHasErrors(['title', 'audio']);
    }

    public function test_store_rejects_non_audio_files(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $file = UploadedFile::fake()->image('photo.jpg');

        $response = $this->post(route('sounds.store'), [
            'title' => 'Bad File',
            'audio' => $file,
        ]);

        $response->assertSessionHasErrors(['audio']);
        $this->assertDatabaseCount('sounds', 0);
    }

    public function test_store_accepts_m4a_when_detected_as_video_mp4(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $file = UploadedFile::fake()->create('clip.m4a', 100, 'video/mp4');

        $response = $this->post(route('sounds.store'), [
            'title' => 'M4A Clip',
            'audio' => $file,
        ]);

        $response->assertRedirect();
        Bus::assertDispatched(StoreSoundAudio::class);
    }

    public function test_store_accepts_m4a_when_mime_is_octet_stream(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $file = UploadedFile::fake()->create('clip.m4a', 100, 'application/octet-stream');

        $response = $this->post(route('sounds.store'), [
            'title' => 'M4A Clip',
            'audio' => $file,
        ]);

        $response->assertRedirect();
        Bus::assertDispatched(StoreSoundAudio::class);
    }

    #[DataProvider('webmTypes')]
    public function test_store_accepts_webm(string $type): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');

        $this->actingAs($user)->post(route('sounds.store'), [
            'title' => 'Recorded',
            'audio' => UploadedFile::fake()->create('sound.webm', 100, $type),
        ])->assertSessionHasNoErrors();

        Bus::assertDispatched(StoreSoundAudio::class);
    }

    /** @return array<string, array{string}> */
    public static function webmTypes(): array
    {
        return [
            'audio' => ['audio/webm'],
            'sniffed as video' => ['video/webm'],
            'type unknown' => ['application/octet-stream'],
        ];
    }

    public function test_store_says_why_in_the_users_language(): void
    {
        $user = User::factory()->create(['locale' => 'es']);
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $refused = fn (UploadedFile $file) => $this->post(route('sounds.store'), ['title' => 'Bad', 'audio' => $file]);

        $refused(UploadedFile::fake()->create('big.webm', 20481, 'audio/webm'))
            ->assertSessionHasErrors(['audio' => __('messages.soundboard.audio_big', ['max' => 20], 'es')]);
        $refused(UploadedFile::fake()->image('photo.jpg'))
            ->assertSessionHasErrors(['audio' => __('messages.soundboard.audio_unreadable', [], 'es')]);
    }

    public function test_page_has_the_limits_sounds_are_checked_against(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $this->get(route('games.index'))->assertInertia(
            fn ($page) => $page->where('soundboardLimits', [
                'maxTitleLength' => 100,
                'maxEmojiLength' => 10,
                'maxSeconds' => 60,
                'maxKilobytes' => 20480,
            ])
        );

        $this->post(route('sounds.store'), ['title' => str_repeat('a', 101), 'emoji' => str_repeat('a', 11)])
            ->assertSessionHasErrors(['title', 'emoji']);
    }

    public function test_store_rejects_octet_stream_with_disallowed_extension(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $file = UploadedFile::fake()->create('clip.exe', 100, 'application/octet-stream');

        $response = $this->post(route('sounds.store'), [
            'title' => 'Bad',
            'audio' => $file,
        ]);

        $response->assertSessionHasErrors(['audio']);
    }

    public function test_store_returns_404_when_sounds_disabled(): void
    {
        SiteSetting::where('key', 'sounds_enabled')->update(['value' => '0']);

        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $file = UploadedFile::fake()->create('fart.m4a', 100, 'audio/mp4');

        $response = $this->post(route('sounds.store'), [
            'title' => 'Test Fart',
            'audio' => $file,
        ]);

        $response->assertStatus(404);
    }

    // ── Update ────────────────────────────────────────────────────────────────

    public function test_admin_can_update_a_sound(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $sound = Sound::factory()->create(['title' => 'Old Title', 'emoji' => '🔊']);

        $response = $this->put(route('sounds.update', $sound->id), [
            'title' => 'New Title',
            'emoji' => '💨',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('sounds', ['id' => $sound->id, 'title' => 'New Title', 'emoji' => '💨']);
    }

    public function test_update_stores_null_emoji_when_cleared(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $sound = Sound::factory()->create(['title' => 'Labeled', 'emoji' => '🔊']);

        $this->put(route('sounds.update', $sound->id), [
            'title' => 'Labeled',
            'emoji' => '',
        ])->assertRedirect();

        $sound->refresh();
        $this->assertNull($sound->getAttributes()['emoji']);
    }

    public function test_regular_user_cannot_update_a_sound(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $sound = Sound::factory()->create(['title' => 'Old Title']);

        $response = $this->put(route('sounds.update', $sound->id), [
            'title' => 'New Title',
            'emoji' => '💨',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseHas('sounds', ['id' => $sound->id, 'title' => 'Old Title']);
    }

    // ── Destroy ───────────────────────────────────────────────────────────────

    public function test_admin_can_delete_a_sound(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $sound = Sound::factory()->create(['audio_path' => 'sounds/test.m4a']);

        $response = $this->delete(route('sounds.destroy', $sound->id));

        $response->assertRedirect();
        $this->assertDatabaseMissing('sounds', ['id' => $sound->id]);
    }

    public function test_admin_can_delete_sound_when_audio_path_is_stored_as_https_url(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $key = 'sounds/legacy.m4a';
        Storage::disk('s3')->put($key, 'audio-data');

        $sound = Sound::factory()->create([
            'audio_path' => 'https://cdn.example.com/'.$key,
        ]);

        $this->delete(route('sounds.destroy', $sound->id))->assertRedirect();

        $this->assertDatabaseMissing('sounds', ['id' => $sound->id]);
        Storage::disk('s3')->assertMissing($key);
    }

    public function test_regular_user_cannot_delete_a_sound(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $sound = Sound::factory()->create();

        $response = $this->delete(route('sounds.destroy', $sound->id));

        $response->assertStatus(403);
        $this->assertDatabaseHas('sounds', ['id' => $sound->id]);
    }

    // ── Settings ──────────────────────────────────────────────────────────────

    public function test_sounds_enabled_setting_exists_in_database(): void
    {
        $this->assertTrue(
            SiteSetting::where('key', 'sounds_enabled')->exists()
        );

        $setting = SiteSetting::where('key', 'sounds_enabled')->first();
        $this->assertEquals('boolean', $setting->type);
    }

    public function test_sounds_enabled_setting_is_included_in_inertia_shared_props(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('games.index'));

        $response->assertInertia(
            fn ($page) => $page
                ->has('soundboardSounds')
                ->where('settings.sounds_enabled', '1')
        );
    }

    // ── Sharing ───────────────────────────────────────────────────────────────

    public function test_guest_cannot_share_sound(): void
    {
        $sound = Sound::factory()->create();

        $this->post(route('sounds.share', $sound))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_share_sound_to_chat(): void
    {
        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $sound = Sound::factory()->create(['title' => 'Squeaky Fart']);

        Event::fake(MessageCreated::class);

        $response = $this->post(route('sounds.share', $sound));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('messages', [
            'user_id' => $user->id,
            'sound_id' => $sound->id,
            'message' => __('messages.sound_shared', ['title' => 'Squeaky Fart']),
        ]);

        Event::assertDispatched(MessageCreated::class);
    }

    public function test_cannot_share_blocked_sound(): void
    {
        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $sound = Sound::factory()->create(['blocked' => true]);

        $this->post(route('sounds.share', $sound))->assertNotFound();
    }
}
