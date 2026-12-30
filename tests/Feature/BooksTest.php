<?php

namespace Tests\Feature;

use App\Events\MessageCreated;
use App\Jobs\IncrementBookReadCount;
use App\Models\Book;
use App\Models\Category;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\Song;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\Fluent\AssertableJson;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Tests\TestCase;

class BooksTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    public function test_books_are_the_home_page(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertSame(url('/'), route('books.index'));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->component('Books/Index'));
    }

    public function test_the_old_books_url_redirects_home_keeping_its_search(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/books')->assertRedirect(route('books.index'));
        $this->get('/books?search=dogs')->assertRedirect(route('books.index', ['search' => 'dogs']));
    }

    public function test_only_page_editors_get_authors_for_the_new_book_form(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Reader']));
        $this->get(route('books.index'))->assertInertia(fn (Assert $page) => $page
            // Not on the home page's every visit: the form asks for it when it opens.
            ->missing('authors')
            ->reloadOnly('authors', fn (Assert $reload) => $reload->where('authors', []))
        );

        $editor = User::factory()->create(['name' => 'Editor']);
        $editor->givePermissionTo('edit pages');
        $this->actingAs($editor);
        $this->get(route('books.index'))->assertInertia(fn (Assert $page) => $page
            ->missing('authors')
            ->reloadOnly('authors', fn (Assert $reload) => $reload
                ->has('authors', 2)
                ->where('authors.0.name', 'Editor')
                ->where('authors.1.name', 'Reader')
                ->missing('authors.0.email')
            )
        );
    }

    public function test_category_books_page_through_every_book_once(): void
    {
        $this->actingAs(User::factory()->create());

        // Books made in the same second, with the same read count: the
        // Library's long shelves page through lists like these.
        $this->freezeTime();
        $category = Category::factory()->create(['name' => 'everything']);
        Book::factory()->count(35)->create(['category_id' => $category->id, 'read_count' => 0]);

        foreach (['everything', 'popular', 'forgotten'] as $list) {
            $ids = collect(range(1, 4))->flatMap(fn ($page) => $this
                ->getJson(route('books.category', ['categoryName' => $list, 'page' => $page]))
                ->json('books.data.*.id'));

            $this->assertCount(35, $ids, $list);
            $this->assertCount(35, $ids->unique(), $list);
        }
    }

    public function test_popular_books_are_returned(): void
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();
        Category::factory()
            ->has(
                Book::factory()
                    ->has(Page::factory(13))
                    ->count(30)
            )
            ->count(2)
            ->create();

        $this->getJson(route('books.category', ['categoryName' => 'popular']))
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('books', fn (AssertableJson $json) => $json->where('next_page_url', 'http://localhost/books-category?categoryName=popular&page=2')
                    ->has('data', 10)
                    ->has('data.0.cover_image')
                    ->etc()
                )
            );
    }

    public function test_books_are_returned_by_category_paginated(): void
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();
        Category::factory()
            ->has(
                Book::factory()
                    ->has(Page::factory(13))
                    ->count(40)
            )
            ->count(2)
            ->state(new Sequence(
                ['name' => 'test1'],
                ['name' => 'test2'],
            ))
            ->create();

        $this->getJson(route('books.category', ['categoryName' => 'test1']))
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('books', fn (AssertableJson $json) => $json->where('next_page_url', 'http://localhost/books-category?categoryName=test1&page=2')
                    ->has('data', 10)
                    ->where('total', 40)
                    ->has('data.0.cover_image')
                    ->etc()
                )
            );
        $this->getJson(route('books.category', ['categoryName' => 'test1', 'page' => '2']))
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('books', fn (AssertableJson $json) => $json->where('next_page_url', 'http://localhost/books-category?categoryName=test1&page=3')
                    ->has('data', 10)
                    ->where('total', 40)
                    ->has('data.0.cover_image')
                    ->etc()
                )
            );
    }

    public function test_books_can_be_searched()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();
        Category::factory()
            ->has(
                Book::factory()->count(30)
            )
            ->count(2)
            ->create();

        $searchCategory = Category::factory()
            ->has(Book::factory(3, ['title' => 'Adam'])
            )->create(['name' => 'aaaaaa']); // so it shows up first in the array of categories

        $searchTerm = 'Adam';
        $this->get(route('books.index', ['search' => $searchTerm]))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->url('/?search='.$searchTerm)
                ->has('searchCategories.0.books', $searchCategory->books->count())
                ->has('searchCategories.0.books.0.cover_image')
                ->has('categories')
        );
    }

    public function test_book_is_returned()
    {
        \Cache::flush();
        $user = User::factory()->create();
        $user->revokePermissionTo('edit profile');
        $this->actingAs($user);

        $book = Book::factory()->has(Page::factory(27))->create();
        $initialReadCount = $book->read_count;

        $this->get(route('books.show', $book))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->url('/book/'.$book->slug)
                ->has('book.title')
                ->has('book.excerpt')
                ->has('book.author')
                ->has('book.cover_image')
                ->has('pages.data', 15)
                ->has('pages.path')
                ->has('pages.per_page')
                ->has('pages.next_page_url')
                ->has('pages.prev_page_url')
                ->has('pages.first_page_url')
                ->has('pages.last_page_url')
                ->has('pages.total')
                ->has('authors')
                ->has('categories')
        );

        // Process the dispatched job (it was dispatched by the controller with a delay)
        $this->artisan('queue:work --stop-when-empty --once');

        $topBooks = Book::orderBy('read_count', 'desc')->limit(20)->pluck('id')->toArray();
        $isInTop20 = in_array($book->id, $topBooks);

        if ($isInTop20) {
            $this->assertSame($initialReadCount + 0.1, $book->fresh()->read_count);
        } else {
            $this->assertSame($initialReadCount + 3.0, $book->fresh()->read_count);
        }
    }

    public function test_age_based_book_read_count_multipliers()
    {
        $this->actingAs(User::factory()->create());

        // Create dummy books with higher read counts to ensure our test books aren't in top 3
        Book::factory()->count(3)->create(['read_count' => 100]);

        // Create books of different ages
        $newBook = Book::factory()->create(['created_at' => now()]); // ≤7 days: 2.5x
        $twoWeekOldBook = Book::factory()->create(['created_at' => now()->subDays(15)]); // ≤30 days: 1.8x
        $twoMonthOldBook = Book::factory()->create(['created_at' => now()->subDays(45)]); // ≤60 days: 1.4x
        $sixMonthOldBook = Book::factory()->create(['created_at' => now()->subDays(85)]); // ≤90 days: 1.2x
        $veryOldBook = Book::factory()->create(['created_at' => now()->subYears(2)]); // >90 days: 1.0x

        // Create enough books to ensure our test books are in top 20 but not top 3
        Book::factory()->count(20)->create(['read_count' => 300]);

        // Run jobs directly for testing
        (new IncrementBookReadCount($newBook, 'test-fingerprint'))->handle();
        (new IncrementBookReadCount($twoWeekOldBook, 'test-fingerprint'))->handle();
        (new IncrementBookReadCount($twoMonthOldBook, 'test-fingerprint'))->handle();
        (new IncrementBookReadCount($sixMonthOldBook, 'test-fingerprint'))->handle();
        (new IncrementBookReadCount($veryOldBook, 'test-fingerprint'))->handle();

        // Verify age-based multipliers
        $this->assertSame(3.0, $newBook->fresh()->read_count);
        $this->assertSame(2.0, $twoWeekOldBook->fresh()->read_count);
        $this->assertSame(1.5, $twoMonthOldBook->fresh()->read_count); // ≤60 days: 1.4x
        $this->assertSame(1.2, $sixMonthOldBook->fresh()->read_count); // ≤90 days: 1.2x
        $this->assertSame(1.0, $veryOldBook->fresh()->read_count); // >90 days: 1.0x
    }

    public function test_when_book_is_returned_read_count_is_not_incremented_for_admins()
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');
        $user->givePermissionTo('edit profile');

        $book = Book::factory()->has(Page::factory())->create();

        $this->get(route('books.show', $book))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->url('/book/'.$book->slug)
                ->has('categories', 10) // only admin has categories
                ->has('authors', 1) // only admin has authors
        );

        // make sure we do not increment admin view
        $this->assertIsFloat($book->read_count);
        $this->assertIsFloat($book->fresh()->read_count);
        $this->assertSame($book->read_count, $book->fresh()->read_count);
    }

    public function test_book_cannot_be_stored_without_permissions()
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('books.store'))->assertStatus(403);
    }

    public function test_book_is_stored()
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $payload = [
            'title' => $this->faker->sentence(3),
            'author' => $this->faker->name(),
            'excerpt' => $this->faker->realText(200),
        ];

        $response = $this->post(route('books.store'), $payload);

        $book = Book::first();
        $this->assertSame($book->title, $payload['title']);
        $this->assertSame($book->author, $payload['author']);
        $this->assertSame($book->excerpt, $payload['excerpt']);

        $response->assertRedirect(route('books.show', $book));
    }

    public function test_book_cannot_be_updated_without_permissions()
    {
        $this->actingAs(User::factory()->create());

        $book = Book::factory()->create();

        $this->put(route('books.update', $book))->assertStatus(403);
    }

    public function test_book_is_updated()
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create();

        $payload = [
            'title' => $this->faker->sentence(3),
            'author' => $this->faker->name(),
        ];

        $response = $this->put(route('books.update', $book->slug), $payload);

        $freshBook = Book::find($book->id);
        $this->assertSame($freshBook->title, $payload['title']);
        $this->assertSame($freshBook->author, $payload['author']);
        // make sure one that didn't update does not change
        $this->assertSame($freshBook->excerpt, $book->excerpt);

        $response->assertRedirect(route('books.show', $freshBook));
    }

    public function test_book_is_destroyed()
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->has(Page::factory()->count(5))->create();
        $this->assertCount(5, Page::where('book_id', $book->id)->get());

        $response = $this->delete(route('books.destroy', $book->slug));

        $this->assertNull(Book::find($book->id));
        $this->assertCount(0, Page::where('book_id', $book->id)->get());

        $response->assertRedirect(route('books.index'));
    }

    public function test_youtube_videos_are_hidden_in_book_when_disabled(): void
    {
        $this->actingAs(User::factory()->create());

        // Create a book with both regular pages and video pages
        $book = Book::factory()->create();
        Page::factory()->for($book)->count(3)->create(); // Regular pages
        Page::factory()->for($book)->count(2)->state(['video_link' => 'https://youtube.com/watch?v=123'])->create(); // Video pages

        // Set youtube_enabled to false
        SiteSetting::where('key', 'youtube_enabled')->update(['value' => '0']);

        // Test book show page - should only show regular pages
        $this->get(route('books.show', $book))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->has('pages.data', 3) // Only regular pages
        );

        // Enable YouTube
        SiteSetting::where('key', 'youtube_enabled')->update(['value' => '1']);

        // Test book show page again - should now show all pages
        $this->get(route('books.show', $book))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->has('pages.data', 5) // All pages
        );
    }

    public function test_themed_books_are_returned_in_books_index_when_theme_is_active()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        // Create books with Halloween-themed titles
        Book::factory()->create(['title' => 'Halloween Party']);
        Book::factory()->create(['title' => 'Spooky Stories']);
        Book::factory()->create(['title' => 'The Haunted House']);

        // Create books without theme keywords
        Book::factory()->create(['title' => 'Regular Book']);
        Book::factory()->create(['title' => 'Another Book']);

        // Mock the current month to be October (Halloween)
        $this->travelTo(now()->setMonth(10));

        // Test that the index page has the theme label
        $this->get(route('books.index'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->where('themeLabel', 'Halloween Books')
                ->has('categories')
        );

        // Test that the API endpoint returns the correct themed books
        $response = $this->get(route('books.category', ['categoryName' => 'themed']));
        $response->assertStatus(200);
        $books = $response->json('books.data');
        $this->assertCount(3, $books);

        $this->travelBack();
    }

    public function test_themed_books_are_not_returned_when_no_theme_is_active()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        // Create books with Halloween-themed titles
        Book::factory()->create(['title' => 'Halloween Party']);
        Book::factory()->create(['title' => 'Spooky Stories']);

        // Mock the current month to be March (no theme)
        $this->travelTo(now()->setMonth(3));

        $this->get(route('books.index'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->where('themeLabel', null)
                ->has('categories')
        );

        $this->travelBack();
    }

    public function test_themed_books_match_christmas_keywords()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        // Create books with Christmas-themed titles and excerpts
        Book::factory()->create(['title' => 'Christmas Carol']);
        Book::factory()->create(['title' => 'The Santa Adventure']);
        Book::factory()->create(['excerpt' => 'A story about winter snow and reindeer']);

        // Create books without theme keywords
        Book::factory()->create(['title' => 'Summer Fun']);

        // Mock the current month to be December (Christmas)
        $this->travelTo(now()->setMonth(12));

        // Test that the index page has the theme label
        $this->get(route('books.index'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->where('themeLabel', 'Christmas Books')
        );

        // Test that the API endpoint returns the correct themed books
        $response = $this->get(route('books.category', ['categoryName' => 'themed']));
        $response->assertStatus(200);
        $books = $response->json('books.data');
        $this->assertCount(3, $books);

        $this->travelBack();
    }

    public function test_themed_books_match_fireworks_keywords()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        // Create books with 4th of July themed content
        Book::factory()->create(['title' => '4th of July Celebration']);
        Book::factory()->create(['title' => 'Fireworks Show']);
        Book::factory()->create(['excerpt' => 'A story about independence and summer fun']);

        // Create books without theme keywords
        Book::factory()->create(['title' => 'Winter Tales']);

        // Mock the current month to be July (Fireworks)
        $this->travelTo(now()->setMonth(7));

        // Test that the index page has the theme label
        $this->get(route('books.index'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->where('themeLabel', '4th of July Books')
        );

        // Test that the API endpoint returns the correct themed books
        $response = $this->get(route('books.category', ['categoryName' => 'themed']));
        $response->assertStatus(200);
        $books = $response->json('books.data');
        $this->assertCount(3, $books);

        $this->travelBack();
    }

    public function test_themed_books_returns_null_when_theme_active_but_no_matching_books()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        // Create books without any theme keywords
        Book::factory()->create(['title' => 'Regular Book']);
        Book::factory()->create(['title' => 'Another Book']);
        Book::factory()->create(['title' => 'Yet Another Book']);

        // Mock the current month to be October (Halloween theme is active)
        $this->travelTo(now()->setMonth(10));

        // Test that the index page still has the theme label
        $this->get(route('books.index'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->where('themeLabel', 'Halloween Books') // Label should still be set
                ->has('categories')
        );

        // Test that the API endpoint returns empty results
        $response = $this->get(route('books.category', ['categoryName' => 'themed']));
        $response->assertStatus(200);
        $books = $response->json('books.data');
        $this->assertCount(0, $books);

        $this->travelBack();
    }

    public function test_month_books_are_returned_when_no_theme_is_active()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        Book::factory()->create(['title' => 'March Madness']);
        Book::factory()->create(['title' => 'A walk in march.']);
        Book::factory()->create(['excerpt' => 'We went to the zoo in March!']);

        // Should not match: not a whole word, and a different month
        Book::factory()->create(['title' => 'Marching Band', 'excerpt' => 'Marching around']);
        Book::factory()->create(['title' => 'April Showers']);

        // March has no seasonal theme
        $this->travelTo(now()->setMonth(3)->setDay(15));

        $this->get(route('books.index'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->where('themeLabel', null)
                ->where('monthLabel', 'March Books')
        );

        $response = $this->get(route('books.category', ['categoryName' => 'month']));
        $response->assertStatus(200);
        $this->assertCount(3, $response->json('books.data'));

        $this->travelBack();
    }

    public function test_month_books_are_not_returned_when_a_theme_is_active()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        Book::factory()->create(['title' => 'October Fun']);

        // October is the Halloween theme month
        $this->travelTo(now()->setMonth(10)->setDay(15));

        $this->get(route('books.index'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Books/Index')
                ->where('themeLabel', 'Halloween Books')
                ->where('monthLabel', null)
        );

        $response = $this->get(route('books.category', ['categoryName' => 'month']));
        $response->assertStatus(200);
        $this->assertCount(0, $response->json('books.data'));

        $this->travelBack();
    }

    public function test_month_books_match_the_month_abbreviation()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        Book::factory()->create(['title' => 'Aug camping trip']);
        Book::factory()->create(['title' => 'Augment the fun']);

        $this->travelTo(now()->setMonth(8)->setDay(15));

        $response = $this->get(route('books.category', ['categoryName' => 'month']));
        $response->assertStatus(200);
        $books = $response->json('books.data');
        $this->assertCount(1, $books);
        $this->assertSame('Aug camping trip', $books[0]['title']);

        $this->travelBack();
    }

    public function test_month_and_themed_books_are_newest_first(): void
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        // Made out of order, so neither id order passes; the last two share a time.
        foreach ([
            'Middle' => '2024-02-01',
            'Newest' => '2025-02-01',
            'Oldest' => '2023-02-01',
            'Oldest too' => '2023-02-01',
        ] as $title => $date) {
            Book::factory()->create([
                'title' => $title,
                'excerpt' => 'Pumpkin picking in March',
                'created_at' => $date,
            ]);
        }

        foreach (['month' => 3, 'themed' => 10] as $category => $month) {
            $this->travelTo(now()->setDay(15)->setMonth($month));

            $response = $this->get(route('books.category', ['categoryName' => $category]));

            $response->assertOk();
            $this->assertSame(
                ['Newest', 'Middle', 'Oldest too', 'Oldest'],
                array_column($response->json('books.data'), 'title'),
                $category
            );
        }

        $this->travelBack();
    }

    public function test_month_category_page_shows_month_label()
    {
        $this->actingAs(User::factory()->create());

        DB::table('categories')->delete();

        Book::factory()->create(['title' => 'May Flowers']);
        Book::factory()->create(['title' => 'Maybe Tomorrow']);

        $this->travelTo(now()->setMonth(5)->setDay(15));

        $this->get(route('categories.show', ['categoryName' => 'month']))->assertInertia(
            fn (Assert $page) => $page
                ->component('Category/Index')
                ->where('categoryName', 'month')
                ->where('categoryLabel', 'May Books')
                ->where('isSpecialCategory', true)
                ->has('books.data', 1)
        );

        $this->travelBack();
    }

    public function test_book_can_be_stored_with_location(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $payload = [
            'title' => $this->faker->sentence(3),
            'author' => $this->faker->name(),
            'excerpt' => $this->faker->realText(200),
            'latitude' => 45.5152,
            'longitude' => -122.6784,
        ];

        $response = $this->post(route('books.store'), $payload);

        $book = Book::first();
        $this->assertEquals(45.5152, $book->latitude);
        $this->assertEquals(-122.6784, $book->longitude);

        $response->assertRedirect(route('books.show', $book));
    }

    public function test_book_can_be_stored_without_location(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $payload = [
            'title' => $this->faker->sentence(3),
            'author' => $this->faker->name(),
            'excerpt' => $this->faker->realText(200),
        ];

        $response = $this->post(route('books.store'), $payload);

        $book = Book::first();
        $this->assertNull($book->latitude);
        $this->assertNull($book->longitude);

        $response->assertRedirect(route('books.show', $book));
    }

    public function test_book_can_be_updated_with_location(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create();

        $payload = [
            'title' => $book->title,
            'latitude' => 45.6387,
            'longitude' => -122.6615,
        ];

        $response = $this->put(route('books.update', $book->slug), $payload);

        $freshBook = Book::find($book->id);
        $this->assertEquals(45.6387, $freshBook->latitude);
        $this->assertEquals(-122.6615, $freshBook->longitude);

        $response->assertRedirect(route('books.show', $freshBook));
    }

    public function test_book_location_can_be_cleared(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create([
            'latitude' => 45.5152,
            'longitude' => -122.6784,
        ]);

        $payload = [
            'title' => $book->title,
            'latitude' => null,
            'longitude' => null,
        ];

        $response = $this->put(route('books.update', $book->slug), $payload);

        $freshBook = Book::find($book->id);
        $this->assertNull($freshBook->latitude);
        $this->assertNull($freshBook->longitude);

        $response->assertRedirect(route('books.show', $freshBook));
    }

    public function test_book_location_cascades_to_pages_without_locations(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create();

        // Create pages: some with locations, some without
        $pageWithLocation = Page::factory()->for($book)->create([
            'latitude' => 40.7128,
            'longitude' => -74.0060,
        ]);
        $pageWithoutLocation1 = Page::factory()->for($book)->create([
            'latitude' => null,
            'longitude' => null,
        ]);
        $pageWithoutLocation2 = Page::factory()->for($book)->create([
            'latitude' => null,
            'longitude' => null,
        ]);

        // Update book with location
        $payload = [
            'title' => $book->title,
            'latitude' => 45.6387,
            'longitude' => -122.6615,
        ];

        $this->put(route('books.update', $book->slug), $payload);

        // Pages without locations should inherit book location
        $this->assertEquals(45.6387, $pageWithoutLocation1->fresh()->latitude);
        $this->assertEquals(-122.6615, $pageWithoutLocation1->fresh()->longitude);
        $this->assertEquals(45.6387, $pageWithoutLocation2->fresh()->latitude);
        $this->assertEquals(-122.6615, $pageWithoutLocation2->fresh()->longitude);

        // Page with existing location should get overridden by book location
        $this->assertEquals(45.6387, $pageWithLocation->fresh()->latitude);
        $this->assertEquals(-122.6615, $pageWithLocation->fresh()->longitude);
    }

    public function test_pages_inherit_book_location_when_created_without_location(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create([
            'latitude' => 45.6387,
            'longitude' => -122.6615,
        ]);

        $payload = [
            'book_id' => $book->id,
            'content' => $this->faker->paragraph(),
            // No latitude/longitude provided
        ];

        $response = $this->post(route('pages.store'), $payload);

        $page = $book->pages()->first();
        $this->assertEquals(45.6387, $page->latitude);
        $this->assertEquals(-122.6615, $page->longitude);

        $response->assertRedirect(route('books.show', $book));
    }

    public function test_pages_can_override_book_location(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create([
            'latitude' => 45.6387,
            'longitude' => -122.6615,
        ]);

        $payload = [
            'book_id' => $book->id,
            'content' => $this->faker->paragraph(),
            'latitude' => 40.7128, // Different from book location
            'longitude' => -74.0060,
        ];

        $response = $this->post(route('pages.store'), $payload);

        $page = $book->pages()->first();
        $this->assertEquals(40.7128, $page->latitude);
        $this->assertEquals(-74.0060, $page->longitude);

        $response->assertRedirect(route('books.show', $book));
    }

    public function test_book_location_validation_rejects_invalid_latitude(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create();

        $payload = [
            'title' => $book->title,
            'latitude' => 91.0, // Invalid: must be between -90 and 90
            'longitude' => -122.6784,
        ];

        $response = $this->put(route('books.update', $book->slug), $payload);
        $response->assertSessionHasErrors('latitude');
    }

    public function test_book_location_validation_rejects_invalid_longitude(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create();

        $payload = [
            'title' => $book->title,
            'latitude' => 45.5152,
            'longitude' => 181.0, // Invalid: must be between -180 and 180
        ];

        $response = $this->put(route('books.update', $book->slug), $payload);
        $response->assertSessionHasErrors('longitude');
    }

    public function test_book_location_validation_accepts_valid_coordinates(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->givePermissionTo('edit pages');

        $book = Book::factory()->create();

        $payload = [
            'title' => $book->title,
            'latitude' => 45.5152,
            'longitude' => -122.6784,
        ];

        $response = $this->put(route('books.update', $book->slug), $payload);
        $response->assertSessionHasNoErrors();

        $freshBook = Book::find($book->id);
        $this->assertEquals(45.5152, $freshBook->latitude);
        $this->assertEquals(-122.6784, $freshBook->longitude);
    }

    public function test_book_pages_sorted_by_newest_by_default(): void
    {
        $this->actingAs(User::factory()->create());

        $book = Book::factory()->create();
        $oldPage = Page::factory()->for($book)->create(['created_at' => now()->subDays(10)]);
        $newPage = Page::factory()->for($book)->create(['created_at' => now()]);
        $middlePage = Page::factory()->for($book)->create(['created_at' => now()->subDays(5)]);

        $this->get(route('books.show', $book))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->where('sort', 'newest')
                ->has('pages.data', 3)
                ->where('pages.data.0.id', $newPage->id)
                ->where('pages.data.1.id', $middlePage->id)
                ->where('pages.data.2.id', $oldPage->id)
        );
    }

    public function test_book_pages_sorted_by_oldest(): void
    {
        $this->actingAs(User::factory()->create());

        $book = Book::factory()->create();
        $oldPage = Page::factory()->for($book)->create(['created_at' => now()->subDays(10)]);
        $newPage = Page::factory()->for($book)->create(['created_at' => now()]);
        $middlePage = Page::factory()->for($book)->create(['created_at' => now()->subDays(5)]);

        $this->get(route('books.show', ['book' => $book, 'sort' => 'oldest']))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->where('sort', 'oldest')
                ->has('pages.data', 3)
                ->where('pages.data.0.id', $oldPage->id)
                ->where('pages.data.1.id', $middlePage->id)
                ->where('pages.data.2.id', $newPage->id)
        );
    }

    public function test_book_pages_sorted_by_popular(): void
    {
        $this->actingAs(User::factory()->create());

        $book = Book::factory()->create();
        $lowReadPage = Page::factory()->for($book)->create(['read_count' => 5]);
        $highReadPage = Page::factory()->for($book)->create(['read_count' => 100]);
        $mediumReadPage = Page::factory()->for($book)->create(['read_count' => 50]);

        $this->get(route('books.show', ['book' => $book, 'sort' => 'popular']))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->where('sort', 'popular')
                ->has('pages.data', 3)
                ->where('pages.data.0.id', $highReadPage->id)
                ->where('pages.data.1.id', $mediumReadPage->id)
                ->where('pages.data.2.id', $lowReadPage->id)
        );
    }

    public function test_book_pages_sort_parameter_returned_in_response(): void
    {
        $this->actingAs(User::factory()->create());

        $book = Book::factory()->has(Page::factory())->create();

        $this->get(route('books.show', $book))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->has('sort')
                ->where('sort', 'newest')
        );

        $this->get(route('books.show', ['book' => $book, 'sort' => 'oldest']))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->where('sort', 'oldest')
        );

        $this->get(route('books.show', ['book' => $book, 'sort' => 'popular']))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->where('sort', 'popular')
        );
    }

    public function test_book_show_defers_related_songs_on_last_page(): void
    {
        Cache::flush();
        $user = User::factory()->create();
        $user->revokePermissionTo('edit profile');
        $this->actingAs($user);

        SiteSetting::where('key', 'music_enabled')->update(['value' => '1']);

        $bookTitle = 'UniqueRelatedArtistXyz';
        $book = Book::factory()->has(Page::factory(1))->create(['title' => $bookTitle]);

        $song = Song::factory()->create([
            'title' => $bookTitle.' - Official Video',
        ]);

        $this->get(route('books.show', $book))->assertInertia(
            fn (Assert $page) => $page
                ->component('Book/Show')
                ->loadDeferredProps(function (Assert $page) use ($song) {
                    $page->where('relatedSongs.0.id', $song->id);
                })
        );
    }

    public function test_guest_cannot_share_book(): void
    {
        $book = Book::factory()->create();

        $this->post(route('books.share', $book), [])
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_share_book_to_chat(): void
    {
        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $book = Book::factory()->create(['title' => 'The Great Adventure']);

        Event::fake(MessageCreated::class);

        $response = $this->post(route('books.share', $book));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('messages', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'message' => __('messages.book_shared', ['title' => 'The Great Adventure']),
        ]);

        Event::assertDispatched(MessageCreated::class);
    }

    public function test_deleting_a_book_removes_all_its_pages_even_when_search_is_down(): void
    {
        Storage::fake('s3');
        $user = User::factory()->create();
        $user->givePermissionTo('edit pages');
        $book = Book::factory()->create();
        Page::factory()->for($book)->count(3)->create();

        $engine = \Mockery::mock(NullEngine::class)->makePartial();
        $engine->shouldReceive('delete')->andThrow(new \RuntimeException('search is down'));
        app(EngineManager::class)->extend('down', fn () => $engine);
        config(['scout.driver' => 'down']);

        $this->actingAs($user)->delete(route('books.destroy', $book))->assertServerError();

        $this->assertSame(0, Page::where('book_id', $book->id)->count());
        $this->assertModelMissing($book);
    }
}
