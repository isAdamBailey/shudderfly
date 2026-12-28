<?php

namespace Tests\Feature\Console;

use App\Mail\WeeklyStatsMail;
use App\Models\Book;
use App\Models\Message;
use App\Models\MessageComment;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendWeeklyStatsMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_stats_mail_is_sent_when_email_notifications_enabled(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email_notifications_enabled' => true]);
        $user->givePermissionTo('edit pages');

        $this->artisan('send:weekly-stats-mail');

        Mail::assertSent(WeeklyStatsMail::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_weekly_stats_mail_is_sent_even_when_email_notifications_disabled(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email_notifications_enabled' => false]);
        $user->givePermissionTo('edit pages');

        $this->artisan('send:weekly-stats-mail');

        Mail::assertSent(WeeklyStatsMail::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_weekly_stats_mail_is_not_sent_to_users_without_edit_pages_permission(): void
    {
        Mail::fake();

        User::factory()->create(['email_notifications_enabled' => true]);

        $this->artisan('send:weekly-stats-mail');

        Mail::assertNothingSent();
    }

    public function test_weekly_stats_mail_contains_only_recipients_summary_and_links_to_other_users(): void
    {
        Mail::fake();

        $recipient = User::factory()->create(['name' => 'Alice']);
        $recipient->givePermissionTo('edit pages');

        $otherUser = User::factory()->create(['name' => 'Bob']);
        $otherUser->givePermissionTo('edit pages');

        $this->fakeOverviewGeneration([
            'Alice' => 'Alice is a curious storyteller this week.',
            'Bob' => 'Bob is busy in messages this week.',
        ]);

        $this->artisan('send:weekly-stats-mail');

        Mail::assertSent(WeeklyStatsMail::class, function (WeeklyStatsMail $mail) use ($recipient, $otherUser) {
            if (! $mail->hasTo($recipient->email)) {
                return false;
            }

            $rendered = $mail->render();
            $otherProfileUrl = url('/users/'.urlencode($otherUser->email));

            return str_contains($rendered, 'Alice is a curious storyteller this week.')
                && ! str_contains($rendered, 'Bob is busy in messages this week.')
                && str_contains($rendered, $otherProfileUrl);
        });
    }

    public function test_weekly_stats_mail_links_to_users_without_edit_pages_permission(): void
    {
        Mail::fake();

        $recipient = User::factory()->create(['name' => 'Alice']);
        $recipient->givePermissionTo('edit pages');

        $viewer = User::factory()->create(['name' => 'Casey']);

        $this->artisan('send:weekly-stats-mail');

        Mail::assertSent(WeeklyStatsMail::class, function (WeeklyStatsMail $mail) use ($recipient, $viewer) {
            $this->assertTrue($mail->hasTo($recipient->email));

            $names = collect($mail->otherUserSummaryLinks)->pluck('name');

            $this->assertTrue($names->contains('Casey'));
            $this->assertFalse($names->contains('Alice'));

            return str_contains($mail->render(), url('/users/'.urlencode($viewer->email)));
        });
    }

    public function test_weekly_stats_mail_tells_the_recipient_only_their_own_contributions(): void
    {
        Mail::fake();

        $alice = User::factory()->create(['name' => 'Alice']);
        $alice->givePermissionTo('edit pages');
        $bob = User::factory()->create(['name' => 'Bob']);

        Book::factory()->count(2)->create(['author' => 'Alice']);
        Book::factory()->create(['author' => 'Alice', 'created_at' => now()->subDays(8)]);
        Book::factory()->create(['author' => 'Bob']);
        $bobsMessage = Message::create(['user_id' => $bob->id, 'message' => 'Hi']);
        MessageComment::create(['message_id' => $bobsMessage->id, 'user_id' => $alice->id, 'comment' => 'Hello']);

        $this->artisan('send:weekly-stats-mail');

        Mail::assertSent(WeeklyStatsMail::class, function (WeeklyStatsMail $mail) {
            $this->assertSame([
                'books_last_week' => 2,
                'messages_last_week' => 0,
                'comments_made' => 1,
                'reactions_last_week' => 0,
            ], $mail->contributions);

            $mail->assertSeeInHtml(__('messages.weekly_email.books_last_week'));
            $mail->assertDontSeeInHtml(__('messages.weekly_email.messages_last_week'));
            $mail->assertSeeInHtml('href="'.route('dashboard').'"', false);
            $mail->assertDontSeeInHtml('Site stats');

            return true;
        });
    }

    public function test_weekly_stats_mail_says_so_when_the_recipient_added_nothing(): void
    {
        $user = User::factory()->create(['name' => 'Alice']);

        $mail = new WeeklyStatsMail($user, 'Alice had a good week.', []);

        $mail->assertSeeInHtml('Alice had a good week.');
        $mail->assertSeeInHtml(__('messages.weekly_email.no_contributions'), false);
    }

    /**
     * The command generates the AI overviews itself, so stub the Hugging Face
     * call and return each user's line based on the name in the prompt.
     *
     * @param  array<string, string>  $overviewsByName
     */
    private function fakeOverviewGeneration(array $overviewsByName): void
    {
        config([
            'services.huggingface.api_token' => 'test-token',
            'services.huggingface.user_overview_endpoint' => 'https://router.huggingface.co/featherless-ai/v1/chat/completions',
            'services.huggingface.user_overview_model' => 'Qwen/Qwen2.5-1.5B-Instruct',
        ]);

        SiteSetting::updateOrCreate(
            ['key' => 'ai_descriptions_enabled'],
            ['value' => '1', 'type' => 'boolean']
        );

        Http::fake([
            'router.huggingface.co/*' => function (Request $request) use ($overviewsByName) {
                $body = $request->body();

                foreach ($overviewsByName as $name => $overview) {
                    if (str_contains($body, $name)) {
                        return Http::response([
                            'choices' => [['message' => ['content' => $overview]]],
                        ], 200);
                    }
                }

                return Http::response(['choices' => [['message' => ['content' => 'No summary.']]]], 200);
            },
        ]);
    }
}
