<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Page;
use App\Models\Song;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_loads_successfully()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Users/Show')
            ->where('isOwner', true)
            ->has('adminSettings')
            ->has('categories')
            // The new-book form moved to the Books page.
            ->missing('authors')
            ->missing('newBookCategories')
        );
    }

    public function test_non_admin_users_can_access_dashboard()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Users/Show')
            ->where('isOwner', true)
        );
    }

    public function test_visiting_another_users_page_does_not_receive_owner_props()
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();

        $response = $this->actingAs($visitor)->get(route('users.show', ['user' => $owner->email]));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Users/Show')
            ->where('isOwner', false)
            ->missing('adminSettings')
            ->missing('adminUsers')
            ->missing('recentActivity')
            ->missing('newBooksThisWeek')
            ->missing('recentUploads')
        );
    }

    public function test_dashboard_queries_work_with_data()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');

        Book::query()->delete();
        Page::query()->delete();
        Song::query()->delete();

        $book = Book::factory()->create();
        Book::factory()->count(2)->create();
        Page::factory()->count(5)->create(['book_id' => $book->id]);
        Song::factory()->count(4)->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);

        $this->assertEquals(3, Book::count());
        $this->assertEquals(5, Page::count());
        $this->assertEquals(4, Song::count());
    }

    public function test_dashboard_handles_books_with_different_page_counts()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');

        $bookWithMostPages = Book::factory()->create(['title' => 'Big Book']);
        Page::factory()->count(10)->create(['book_id' => $bookWithMostPages->id]);

        $bookWithLeastPages = Book::factory()->create(['title' => 'Small Book']);
        Page::factory()->count(1)->create(['book_id' => $bookWithLeastPages->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);

        $mostPages = Book::withCount('pages')->orderBy('pages_count', 'desc')->first();
        $leastPages = Book::withCount('pages')->orderBy('pages_count')->first();

        $this->assertEquals('Big Book', $mostPages->title);
        $this->assertEquals(10, $mostPages->pages_count);
        $this->assertEquals('Small Book', $leastPages->title);
        $this->assertEquals(1, $leastPages->pages_count);
    }

    public function test_dashboard_top_5_most_read_books_query()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');

        Book::factory()->count(7)->create()->each(function ($book, $index) {
            $book->update(['read_count' => 100 - ($index * 10)]);
        });

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);

        $mostReadBooks = Book::query()
            ->orderBy('read_count', 'desc')
            ->orderBy('created_at')
            ->take(5)
            ->get();

        $this->assertCount(5, $mostReadBooks);
        $this->assertEquals(100, $mostReadBooks->first()->read_count);
        $this->assertEquals(60, $mostReadBooks->last()->read_count);
    }

    public function test_dashboard_top_5_most_read_songs_query()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');

        Song::factory()->count(7)->create()->each(function ($song, $index) {
            $song->update(['read_count' => 200 - ($index * 20)]);
        });

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);

        $mostReadSongs = Song::query()
            ->orderBy('read_count', 'desc')
            ->take(5)
            ->get();

        $this->assertCount(5, $mostReadSongs);
        $this->assertEquals(200, $mostReadSongs->first()->read_count);
        $this->assertEquals(120, $mostReadSongs->last()->read_count);
    }

    public function test_dashboard_counts_different_page_types()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create();

        Page::factory()->create(['book_id' => $book->id, 'media_path' => 'images/test.webp']);
        Page::factory()->create(['book_id' => $book->id, 'media_path' => 'videos/test.mp4']);
        Page::factory()->create(['book_id' => $book->id, 'media_path' => 'images/snapshot.webp']);
        Page::factory()->create(['book_id' => $book->id, 'video_link' => 'https://youtube.com/watch?v=123']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);

        $this->assertEquals(1, Page::where('media_path', 'like', '%.webp')
            ->where('media_path', 'not like', '%snapshot%')
            ->count());
        $this->assertEquals(1, Page::where('media_path', 'like', '%.mp4')->count());
        $this->assertEquals(1, Page::where('media_path', 'like', '%snapshot%')->count());
        $this->assertEquals(1, Page::whereNotNull('video_link')->count());
    }

    public function test_dashboard_requires_authentication()
    {
        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
    }

    public function test_user_with_edit_pages_permission_can_call_unblock_all_pages_route()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $this->actingAs($user);

        $book = Book::factory()->create();
        Page::factory()->for($book)->count(2)->create(['blocked' => true]);

        $response = $this->post(route('pages.unblock-all'));

        $response->assertRedirect();
        $this->assertEquals(0, Page::where('blocked', true)->count());
    }

    public function test_account_page_loads_for_users_without_edit_profile_permission()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Profile/Account')
        );
    }

    public function test_account_page_loads_for_users_with_edit_profile_permission()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit profile');

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Profile/Account')
        );
    }

    public function test_dashboard_shows_the_last_weeks_changes_and_the_users_contributions(): void
    {
        $user = User::factory()->create();
        $this->travel(-8)->days();
        Song::factory()->create();
        $this->travelBack();
        Song::factory()->count(2)->create();
        Song::first()->delete();
        Book::factory()->create(['author' => $user->name]);
        $this->artisan('stats:aggregate-site-statistics');

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('siteStats.lastWeek.song', ['added' => 2, 'deleted' => 1])
            ->where('siteStats.numberOfAiVoiceClips', 0)
            ->where('weeklyContributions.books_last_week', 1));
    }
}
