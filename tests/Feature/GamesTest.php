<?php

namespace Tests\Feature;

use App\Events\MessageCreated;
use App\Http\Controllers\GameController;
use App\Models\Message;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\ChatDestination;
use App\Support\GameShareMessage;
use App\Support\GamesWorld;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_games_index_page_is_displayed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('games.index'));

        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Games/Index')
                ->missing('games')
                ->where('scenes.road.kind', 'road')
                // The buildings you can go into. The cockroach games' lots
                // are closed: Guster's House stands where the fight was,
                // the Cockroach's House past it. The Butt's Garage is joined
                // onto his house.
                ->has('scenes.road.interactables', 6)
                ->where('scenes.road.interactables.0.id', 'house')
                ->where('scenes.road.interactables.1.id', 'house-garage')
                ->where('scenes.road.interactables.1.attachedTo', 'house')
                ->where('scenes.road.interactables.2.id', 'library')
                ->where('scenes.road.interactables.3.id', 'guster-house')
                ->where('scenes.road.interactables.3.x', 2300)
                ->where('scenes.road.interactables.3.door', 'guster')
                // A can of magic beans, as he was born.
                ->where('scenes.road.interactables.3.facade', 'beans')
                // Guster's sounds, none here (they live in production).
                ->where('castSounds', ['guster' => []])
                ->where('scenes.road.interactables.4.id', 'cockroach-house')
                ->where('scenes.road.interactables.4.x', 2900)
                ->where('scenes.road.interactables.4.to', 'cockroach-house.hall')
                // A dotted id can't be a path here.
                ->where('scenes', fn ($scenes) => collect($scenes)->get('house.hall')['kind'] === 'room')
                ->where('link', null)
                ->has('scenes.road.interactables.0', fn (Assert $item) => $item->hasAll([
                    'id', 'type', 'x', 'side', 'emoji', 'label', 'to', 'toSpot', 'facade',
                ]))
                ->where('scenes.road.interactables.0.facade', 'butt')
                ->where('fartSoundUrl', asset('fart.m4a'))
        );
    }

    public function test_games_index_gives_every_game_a_distinct_road_position(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('games.index'));

        $road = $response->viewData('page')['props']['scenes']['road']['interactables'];
        // Two things can face each other across the street, not share a side.
        foreach (collect($road)->groupBy('side') as $side => $items) {
            $this->assertCount($items->count(), $items->pluck('x')->unique(), "{$side} side");
        }

        $games = collect($road)->where('type', 'game');
        $positions = $games->pluck('x')->all();
        $this->assertSame($positions, array_values(collect($positions)->sort()->all()));
        $this->assertNotContains('', $games->pluck('emoji')->all());
    }

    public function test_games_index_opens_a_scene_named_in_the_link(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $visits = [];
        foreach ([1, 2] as $_) {
            $this->get(route('games.index', ['scene' => 'house.hall']))
                ->assertInertia(function (Assert $page) use (&$visits) {
                    $page->where('link.scene', 'house.hall');
                    $visits[] = $page->toArray()['props']['link']['visit'];
                });
        }
        // Each click on the link is a visit of its own.
        $this->assertNotSame($visits[0], $visits[1]);

        foreach (['nowhere', 'constructor', ''] as $unknown) {
            $this->get(route('games.index', ['scene' => $unknown]))
                ->assertInertia(fn (Assert $page) => $page->where('link', null));
        }
        $this->get(route('games.index').'?scene[]=road')
            ->assertInertia(fn (Assert $page) => $page->where('link', null));
    }

    public function test_a_games_old_page_redirects_to_its_spot_in_the_house(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (array_keys(GameController::games()) as $game) {
            $this->get("/games/{$game}")
                ->assertRedirect(route('games.index', ['minigame' => $game]));
        }
    }

    public function test_unknown_game_returns_404(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get('/games/unknown')->assertNotFound();
    }

    public function test_games_require_authentication(): void
    {
        $this->get(route('games.index'))->assertRedirect(route('login'));
        foreach (array_keys(GameController::games()) as $game) {
            $this->get("/games/{$game}")->assertRedirect(route('login'));
        }
    }

    public function test_share_game_score_requires_authentication(): void
    {
        $this->post(route('games.share-score', 'boom'), ['score' => 5])
            ->assertRedirect(route('login'));
    }

    public function test_share_game_score_unknown_game_returns_404(): void
    {
        $user = User::factory()->create();
        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $this->actingAs($user)
            ->post(route('games.share-score', 'nope'), ['score' => 1])
            ->assertNotFound();
    }

    public function test_authenticated_user_can_share_game_score_to_chat(): void
    {
        Event::fake();

        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->post(route('games.share-score', 'sprout-pox'), ['score' => 42]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('messages', [
            'user_id' => $user->id,
            'message' => "I scored 42 in \u{E000}m:sprout-pox\u{E000}Brussels Sprout Chicken Pox\u{E000}!",
            'page_id' => null,
        ]);

        Event::assertDispatched(MessageCreated::class);
    }

    public function test_games_index_opens_at_a_minigame_named_in_the_link(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('games.index', ['minigame' => 'toot-catch']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('link.scene', 'guster-house.hall')
                ->where('link.spot', 'toot-catch')
                ->has('link.visit')
                ->has('users'));

        foreach (['nope', 'constructor', ''] as $unknown) {
            $this->get(route('games.index', ['minigame' => $unknown]))
                ->assertInertia(fn (Assert $page) => $page->where('link', null));
        }
    }

    public function test_games_index_opens_the_movies_at_the_library_podium_from_a_link(): void
    {
        $this->actingAs(User::factory()->create());

        // A shared movie: that movie in the dialog, at the podium.
        $this->get(route('games.index', ['movie' => 862, 'title' => 'Toy Story']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('link.scene', 'library.hall')
                ->where('link.spot', GamesWorld::MOVIE_PODIUM)
                ->where('link.open', ['movieId' => 862, 'title' => 'Toy Story'])
                ->has('link.visit')
                ->where('tmdbImageBaseUrl', config('services.tmdb.base_image_url')));

        // A movies book's title: searched for.
        $this->get(route('games.index', ['title' => 'Toy Story']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('link.spot', GamesWorld::MOVIE_PODIUM)
                ->where('link.open', ['movieId' => null, 'title' => 'Toy Story']));

        // Just the podium.
        $this->get(route('games.index', ['movie' => '']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('link.scene', 'library.hall')
                ->where('link.open', ['movieId' => null, 'title' => null]));

        // A movie id that isn't one is dropped, not passed on.
        $this->get(route('games.index', ['movie' => 'nope']))
            ->assertInertia(fn (Assert $page) => $page->where('link.open.movieId', null));
    }

    public function test_games_index_opens_in_front_of_a_game_named_in_the_link(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        // In a room, including the games that moved into their houses.
        foreach ([
            'boom' => 'house.bathroom',
            'toot-foods' => 'house.kitchen',
            'costco-pizza-poop' => 'house.kitchen',
            'sprout-pox' => 'house.kitchen',
            'cockroach' => 'cockroach-house.hall',
            'cockroach-fight' => 'cockroach-house.hall',
        ] as $game => $scene) {
            $this->get(route('games.index', ['game' => $game]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('link.scene', $scene)
                    ->where('link.spot', $game));
        }

        foreach (['nope', 'toot-catch', ''] as $unknown) {
            $this->get(route('games.index', ['game' => $unknown]))
                ->assertInertia(fn (Assert $page) => $page->where('link', null));
        }
    }

    public function test_every_game_and_minigame_can_be_linked_to(): void
    {
        foreach (array_keys(GameController::games()) as $game) {
            $this->assertNotNull(GamesWorld::whereIs('game', $game), $game);
        }
        foreach (GamesWorld::MINIGAMES as $minigame) {
            $this->assertNotNull(GamesWorld::whereIs('minigame', $minigame), $minigame);
        }
        foreach (array_keys(GameController::games()) as $hosted) {
            $this->assertNotNull(GamesWorld::whereIs('game', $hosted), $hosted);
            $this->assertSame(
                GamesWorld::whereIs('game', $hosted),
                GamesWorld::whereIs('minigame', $hosted),
                $hosted,
            );
        }
    }

    public function test_a_minigame_score_is_shared_with_a_link_back_to_its_room(): void
    {
        Event::fake();

        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('games.share-score', 'toot-catch'), ['score' => 9])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('messages', [
            'user_id' => $user->id,
            'message' => "I scored 9 in \u{E000}m:toot-catch\u{E000}Toot Catch\u{E000}!",
        ]);
        $this->assertSame(
            'I scored 9 in Toot Catch!',
            GameShareMessage::stripSlugMarker(Message::first()->message),
        );
        $destination = ChatDestination::for(Message::first());
        $this->assertSame('notifications.play_game', $destination['label_key']);
        $this->assertSame('Toot Catch', $destination['label_params']['game']);
        $this->assertStringContainsString('minigame=toot-catch', $destination['url']);
    }

    public function test_sick_in_bed_is_shared_in_its_own_words(): void
    {
        Event::fake();

        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $this->actingAs(User::factory()->create());

        config(['app.child_name' => 'Robin']);
        foreach ([
            1 => 'I made Robin smile in Robin Is Sick!',
            0 => 'Robin is still feeling too sick in Robin Is Sick. Can you make him smile?',
        ] as $score => $words) {
            Message::query()->delete();
            $this->post(route('games.share-score', 'sick-in-bed'), ['score' => $score])
                ->assertRedirect()->assertSessionHas('success');

            $message = Message::first();
            $this->assertSame($words, GameShareMessage::stripSlugMarker($message->message));
            $this->assertStringContainsString(GameShareMessage::gameLink('sick-in-bed', 'Robin Is Sick'), $message->message);
            $this->assertStringContainsString('minigame=sick-in-bed', ChatDestination::for($message)['url']);
        }
    }

    public function test_a_game_shared_from_the_world_links_back_to_its_launcher(): void
    {
        Event::fake();

        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'x']
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('games.share-score', 'cockroach'), ['score' => 40])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('messages', [
            'user_id' => $user->id,
            'message' => "I scored 40 in \u{E000}m:cockroach\u{E000}Cockroach Fart\u{E000}!",
        ]);

        foreach ([
            'cockroach' => ['Cockroach Fart', 'cockroach-house.hall', "the Cockroach's Nest"],
            'cockroach-fight' => ['Cockroach Fight', 'cockroach-house.hall', "the Cockroach's Nest"],
            'toot-foods' => ['Toot Foods', 'house.kitchen', "the Kitchen at the Butt's House"],
            'costco-pizza-poop' => ['Food Poop', 'house.kitchen', "the Kitchen at the Butt's House"],
            'boom' => ['Poop Boom', 'house.bathroom', "the Bathroom at the Butt's House"],
            'sprout-pox' => ['Brussels Sprout Chicken Pox', 'house.kitchen', "the Kitchen at the Butt's House"],
        ] as $slug => [$name, $scene]) {
            Message::query()->delete();
            $this->post(route('games.share-score', $slug), ['score' => 40])
                ->assertRedirect();

            $this->assertDatabaseHas('messages', [
                'message' => "I scored 40 in \u{E000}m:{$slug}\u{E000}{$name}\u{E000}!",
            ]);

            $this->get(route('games.index', ['minigame' => $slug]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('link.scene', $scene)
                    ->where('link.spot', $slug));

            // An older share still carries g:<slug> and links with ?game=.
            $this->get(route('games.index', ['game' => $slug]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('link.scene', $scene)
                    ->where('link.spot', $slug));
        }
    }

    public function test_every_game_and_minigame_says_where_it_was_played(): void
    {
        foreach (array_keys(GameController::games()) as $slug) {
            $this->assertNotNull(GamesWorld::whereIsSaid('game', $slug), $slug);
        }
        foreach (GamesWorld::MINIGAMES as $minigame) {
            $this->assertNotNull(GamesWorld::whereIsSaid('minigame', $minigame), $minigame);
        }
    }

    public function test_share_game_score_fails_when_messaging_disabled(): void
    {
        SiteSetting::updateOrCreate(
            ['key' => 'messaging_enabled'],
            ['value' => '0', 'type' => 'boolean', 'description' => 'x']
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('games.share-score', 'cockroach'), ['score' => 3])
            ->assertSessionHasErrors();

        $this->assertSame(0, Message::count());
    }
}
