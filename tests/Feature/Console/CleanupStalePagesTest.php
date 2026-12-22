<?php

namespace Tests\Feature\Console;

use App\Mail\StalePagesCleanupMail;
use App\Models\AiVoiceClip;
use App\Models\Book;
use App\Models\MediaChange;
use App\Models\Message;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\Song;
use App\Models\User;
use App\Support\AiVoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CleanupStalePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function createSuperAdmin(): User
    {
        $superAdmin = User::factory()->create(['email' => 'reports@example.com']);
        $superAdmin->givePermissionTo(Permission::findOrCreate('super admin'));

        return $superAdmin;
    }

    public function test_command_deletes_only_barely_read_pages_older_than_thirty_days(): void
    {
        Storage::fake('s3');

        $book = Book::factory()->create();
        $stalePage = Page::factory()->for($book)->create([
            'read_count' => 0.0,
            'created_at' => now()->subDays(31),
            'media_path' => 'https://example-bucket.s3.amazonaws.com/books/test/stale%20image.webp?versionId=123',
            'media_poster' => 'http://example-bucket.s3.amazonaws.com/books/test/stale-poster.webp?X-Amz-Signature=abc',
        ]);
        $recentUnreadPage = Page::factory()->for($book)->create([
            'read_count' => 0.0,
            'created_at' => now()->subDays(29),
        ]);
        $oldBarelyReadPage = Page::factory()->for($book)->create([
            'read_count' => 1.0,
            'created_at' => now()->subDays(45),
            'media_path' => null,
            'media_poster' => null,
        ]);
        $oldReadPage = Page::factory()->for($book)->create([
            'read_count' => 2.0,
            'created_at' => now()->subDays(45),
        ]);

        Storage::disk('s3')->put('books/test/stale image.webp', 'image');
        Storage::disk('s3')->put('books/test/stale-poster.webp', 'poster');

        $this->artisan('pages:cleanup-stale')
            ->expectsOutput('Deleted 2 stale page(s).')
            ->expectsOutput('Deleted 2 page asset(s) from s3.')
            ->expectsOutput('Deleted 0 empty book(s).')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('pages', ['id' => $stalePage->id]);
        $this->assertDatabaseMissing('pages', ['id' => $oldBarelyReadPage->id]);
        $this->assertDatabaseHas('pages', ['id' => $recentUnreadPage->id]);
        $this->assertDatabaseHas('pages', ['id' => $oldReadPage->id]);
        Storage::disk('s3')->assertMissing('books/test/stale image.webp');
        Storage::disk('s3')->assertMissing('books/test/stale-poster.webp');
    }

    public function test_command_deletes_book_when_all_pages_are_removed(): void
    {
        Storage::fake('s3');

        $staleBook = Book::factory()->create();
        Page::factory()->for($staleBook)->create([
            'read_count' => 0.0,
            'created_at' => now()->subDays(35),
            'media_path' => null,
            'media_poster' => null,
        ]);

        $activeBook = Book::factory()->create();
        Page::factory()->for($activeBook)->create([
            'read_count' => 3.0,
            'created_at' => now()->subDays(35),
        ]);

        $this->artisan('pages:cleanup-stale')
            ->expectsOutput('Deleted 1 stale page(s).')
            ->expectsOutput('Deleted 0 page asset(s) from s3.')
            ->expectsOutput('Deleted 1 empty book(s).')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('books', ['id' => $staleBook->id]);
        $this->assertDatabaseHas('books', ['id' => $activeBook->id]);
    }

    public function test_command_emails_a_report_to_super_admins(): void
    {
        Storage::fake('s3');
        $this->createSuperAdmin();
        User::factory()->create(['email' => 'nobody@example.com']);

        $book = Book::factory()->create();
        Page::factory()->for($book)->create([
            'read_count' => 1.0,
            'created_at' => now()->subDays(31),
            'media_path' => null,
            'media_poster' => null,
        ]);

        $this->artisan('pages:cleanup-stale')
            ->expectsOutput('Report emailed to reports@example.com.')
            ->assertExitCode(0);

        Mail::assertSent(
            StalePagesCleanupMail::class,
            function (StalePagesCleanupMail $mail) {
                return $mail->hasTo('reports@example.com')
                    && $mail->report['deletedPages'] === 1
                    && $mail->report['deletedBooks'] === 1
                    && $mail->report['readScoreThreshold'] === 2
                    && is_string($mail->report['cutoffDate'])
                    && is_numeric($mail->report['duration']);
            }
        );
        Mail::assertNotSent(
            StalePagesCleanupMail::class,
            fn (StalePagesCleanupMail $mail) => $mail->hasTo('nobody@example.com')
        );
    }

    public function test_command_skips_the_report_when_no_super_admin_exists(): void
    {
        Storage::fake('s3');
        User::factory()->create();

        $this->artisan('pages:cleanup-stale')
            ->expectsOutput('No super admin users found; skipping report email.')
            ->assertExitCode(0);

        Mail::assertNothingSent();
    }

    public function test_command_still_succeeds_when_the_report_email_fails(): void
    {
        Storage::fake('s3');
        $this->createSuperAdmin();

        $book = Book::factory()->create();
        $stalePage = Page::factory()->for($book)->create([
            'read_count' => 1.0,
            'created_at' => now()->subDays(31),
            'media_path' => null,
            'media_poster' => null,
        ]);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->artisan('pages:cleanup-stale')->assertExitCode(0);

        $this->assertDatabaseMissing('pages', ['id' => $stalePage->id]);
    }

    public function test_report_includes_this_weeks_ai_voice_usage(): void
    {
        Storage::fake('s3');
        $this->createSuperAdmin();
        SiteSetting::where('key', AiVoice::SETTING_KEY)->update(['value' => '1']);

        AiVoiceClip::factory()->create(['characters' => 300000, 'hits' => 1]);
        AiVoiceClip::factory()->create(['characters' => 200000, 'hits' => 3]);
        // Older than a week: counts toward the all-time hit rate only.
        AiVoiceClip::factory()->create(['characters' => 999, 'hits' => 5, 'created_at' => now()->subDays(10)]);

        $this->artisan('pages:cleanup-stale')->assertExitCode(0);

        Mail::assertSent(StalePagesCleanupMail::class, function (StalePagesCleanupMail $mail) {
            $usage = $mail->report['aiVoice'];
            $this->assertSame(2, $usage['clips']);
            $this->assertSame(500000, $usage['characters']);
            $this->assertEqualsWithDelta(0.50, $usage['cost'], 0.0001);
            // 9 plays across 3 clips: 6 of them came from the cache.
            $this->assertEqualsWithDelta(6 / 9, $usage['hitRate'], 0.0001);

            $mail->assertSeeInHtml(__('messages.ai_voice.usage_heading'));
            $mail->assertSeeInHtml('500,000');
            $mail->assertSeeInHtml('$0.50');
            $mail->assertSeeInHtml('66.7%');

            return true;
        });
    }

    public function test_report_omits_ai_voice_when_it_is_off_and_unused(): void
    {
        Storage::fake('s3');
        $this->createSuperAdmin();

        $this->artisan('pages:cleanup-stale')->assertExitCode(0);

        Mail::assertSent(StalePagesCleanupMail::class, function (StalePagesCleanupMail $mail) {
            $this->assertNull($mail->report['aiVoice']);
            $mail->assertDontSeeInHtml(__('messages.ai_voice.usage_heading'));

            return true;
        });
    }

    public function test_report_says_how_much_media_was_added_and_deleted(): void
    {
        Storage::fake('s3');
        $this->createSuperAdmin();

        $book = Book::factory()->create();
        Page::factory()->for($book)->create(['media_path' => 'books/a/photo.webp', 'video_link' => null, 'read_count' => 5]);
        // Stale, so this run deletes it: a YouTube link is a YouTube video.
        Page::factory()->for($book)->create([
            'media_path' => null,
            'media_poster' => null,
            'video_link' => 'https://youtu.be/abc',
            'read_count' => 0,
            'created_at' => now()->subDays(31),
        ]);
        Song::factory()->count(2)->create();
        Song::first()->delete();
        AiVoiceClip::factory()->create(['last_played_at' => now()]);
        AiVoiceClip::factory()->count(2)->create(['last_played_at' => now()->subDays(91)]);
        $this->artisan('ai-voice:prune')->assertExitCode(0);

        $this->artisan('pages:cleanup-stale')->assertExitCode(0);

        Mail::assertSent(StalePagesCleanupMail::class, function (StalePagesCleanupMail $mail) {
            $media = $mail->report['media'];
            $this->assertSame(['added' => 1, 'deleted' => 0], $media['picture']);
            $this->assertSame(['added' => 1, 'deleted' => 1], $media['youtube_video']);
            $this->assertSame(['added' => 2, 'deleted' => 1], $media['song']);
            $this->assertSame(['added' => 3, 'deleted' => 2], $media['ai_voice_clip']);

            $this->assertMatchesRegularExpression(
                '/'.preg_quote(__('messages.media_report.pruned_voice_clips'), '/').'<\/td>\s*<td[^>]*>2<\/td>/',
                $mail->render(),
            );

            // Told even though the AI voice itself is off.
            foreach (MediaChange::KINDS as $kind) {
                $this->assertNotSame("messages.media_report.{$kind}", __("messages.media_report.{$kind}"));
                $mail->assertSeeInHtml(__("messages.media_report.{$kind}"));
            }

            return true;
        });
    }

    public function test_each_change_is_reported_once(): void
    {
        Storage::fake('s3');
        $this->createSuperAdmin();
        Song::factory()->create();

        $this->artisan('pages:cleanup-stale');
        $this->artisan('pages:cleanup-stale');

        $added = Mail::sent(StalePagesCleanupMail::class)->map(fn ($mail) => $mail->report['media']['song']['added']);
        $this->assertSame([1, 0], $added->all());
        // Kept for the dashboard, which counts them for a week.
        $this->assertSame(1, MediaChange::lastWeek()['song']['added']);
    }

    public function test_changes_wait_for_the_next_report_when_the_email_fails(): void
    {
        Storage::fake('s3');
        $this->createSuperAdmin();
        Song::factory()->create();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->artisan('pages:cleanup-stale')->assertExitCode(0);

        $this->assertSame(1, MediaChange::totals(MediaChange::unreported())['song']['added']);
    }

    public function test_pages_deleted_with_their_book_are_counted(): void
    {
        Storage::fake('s3');
        $admin = User::factory()->create();
        $admin->givePermissionTo('edit pages');
        $book = Book::factory()->create();
        Page::factory()->for($book)->count(2)->create(['media_path' => 'books/a/photo.webp', 'media_poster' => null, 'video_link' => null]);

        $this->actingAs($admin)->delete(route('books.destroy', $book))->assertRedirect();

        $totals = MediaChange::totals(MediaChange::unreported());
        $this->assertSame(2, $totals['picture']['deleted']);
        $this->assertSame(1, $totals['book']['deleted']);
    }

    public function test_voice_messages_are_counted_when_deleted(): void
    {
        Storage::fake('s3');
        $message = Message::create([
            'user_id' => User::factory()->create()->id,
            'message' => '',
            'voice_clip_path' => 'voice-clips/a.m4a',
            'voice_clip_status' => Message::VOICE_CLIP_READY,
        ]);

        $message->delete();

        $this->assertSame(1, MediaChange::totals(MediaChange::unreported())['voice_message']['deleted']);
    }
}
