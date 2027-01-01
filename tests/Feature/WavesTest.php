<?php

namespace Tests\Feature;

use App\Events\Waved;
use App\Http\Controllers\WaveController;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\BroadcastChannel;
use App\Support\GamesWorld;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** The list of who's online, and waving at someone on it. */
class WavesTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $friend;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['name' => 'Mom', 'avatar' => 'bigears-7']);
        $this->friend = User::factory()->create();
        $this->together();
    }

    private function together(bool $on = true): void
    {
        SiteSetting::where('key', GamesWorld::TOGETHER_SETTING)->update(['value' => $on ? '1' : '0']);
    }

    private function join(string $channel): TestResponse
    {
        // The null driver tests use authorizes nothing; Pusher signs locally.
        config(['broadcasting.default' => 'pusher']);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        return $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $channel,
        ]);
    }

    private function online(): string
    {
        return 'presence-'.BroadcastChannel::name('online');
    }

    private function waves(User $user): string
    {
        return 'private-'.BroadcastChannel::name('waves.'.$user->id);
    }

    public function test_someone_online_is_their_id_name_and_avatar_only(): void
    {
        $data = $this->actingAs($this->me)->join($this->online())->assertOk()->json('channel_data');

        $this->assertSame(
            ['id' => $this->me->id, 'name' => 'Mom', 'avatar' => 'bigears-7'],
            json_decode($data, true)['user_info'],
        );
    }

    public function test_only_the_person_waved_at_hears_their_waves(): void
    {
        $this->actingAs($this->me);

        $this->join($this->waves($this->me))->assertOk();
        $this->join($this->waves($this->friend))->assertForbidden();
    }

    public function test_the_setting_off_refuses_the_list_and_waves(): void
    {
        Event::fake([Waved::class]);
        $this->together(false);
        $this->actingAs($this->me);

        $this->postJson(route('waves.store', $this->friend))->assertNotFound();
        $this->join($this->online())->assertForbidden();
        $this->join($this->waves($this->me))->assertForbidden();
        Event::assertNotDispatched(Waved::class);
    }

    public function test_a_guest_cannot_wave(): void
    {
        $this->postJson(route('waves.store', $this->friend))->assertUnauthorized();
    }

    public function test_a_wave_goes_to_the_one_person_and_says_who_it_is_from(): void
    {
        Event::fake([Waved::class]);

        $this->actingAs($this->me)->postJson(route('waves.store', $this->friend))->assertNoContent();

        Event::assertDispatched(Waved::class, function (Waved $event) {
            $this->assertSame([$this->waves($this->friend)], array_map('strval', $event->broadcastOn()));
            $this->assertSame([
                'id' => $event->id,
                'back' => false,
                'from' => ['id' => $this->me->id, 'name' => 'Mom', 'avatar' => 'bigears-7'],
            ], $event->broadcastWith());

            return true;
        });
    }

    public function test_the_same_person_can_be_waved_at_again_only_after_a_wait(): void
    {
        Event::fake([Waved::class]);
        $this->actingAs($this->me);

        $this->postJson(route('waves.store', $this->friend))->assertNoContent();
        $this->postJson(route('waves.store', $this->friend))->assertTooManyRequests();
        // Someone else can be waved at meanwhile, and they can wave back.
        $this->postJson(route('waves.store', User::factory()->create()))->assertNoContent();
        $this->actingAs($this->friend)->postJson(route('waves.store', $this->me))->assertNoContent();

        $this->travel(WaveController::EVERY_SECONDS + 1)->seconds();
        $this->actingAs($this->me)->postJson(route('waves.store', $this->friend))->assertNoContent();
        Event::assertDispatchedTimes(Waved::class, 4);
    }

    public function test_a_wave_answering_one_says_it_is_a_wave_back(): void
    {
        $backs = [];
        Event::listen(Waved::class, function (Waved $event) use (&$backs) {
            $backs[] = $event->broadcastWith()['back'];
        });
        $wave = fn (User $from, User $to) => $this->actingAs($from)->postJson(route('waves.store', $to))->assertNoContent();

        $wave($this->me, $this->friend);
        $wave($this->friend, $this->me);
        $this->travel(WaveController::EVERY_SECONDS + 1)->seconds();
        // Answered, so this one starts afresh, and is too old to answer later.
        $wave($this->friend, $this->me);
        $this->travel(WaveController::ANSWER_SECONDS + 1)->seconds();
        $wave($this->me, $this->friend);

        $this->assertSame([false, true, false, false], $backs);
    }

    public function test_an_answer_that_beats_the_request_is_a_wave_back(): void
    {
        $backs = [];
        Event::listen(Waved::class, function (Waved $event) use (&$backs) {
            $backs[] = $event->back;
            if (count($backs) === 1) {
                $this->actingAs($this->friend)->postJson(route('waves.store', $this->me))->assertNoContent();
            }
        });

        $this->actingAs($this->me)->postJson(route('waves.store', $this->friend))->assertNoContent();

        $this->assertSame([false, true], $backs);
    }

    public function test_a_wave_that_did_not_go_can_be_tried_again_at_once(): void
    {
        $pusherIsDown = true;
        $sent = 0;
        Event::listen(Waved::class, function () use (&$pusherIsDown, &$sent) {
            throw_if($pusherIsDown, new RuntimeException('Pusher is down'));
            $sent++;
        });
        $this->actingAs($this->me);

        $this->postJson(route('waves.store', $this->friend))->assertServerError();
        $pusherIsDown = false;
        $this->postJson(route('waves.store', $this->friend))->assertNoContent();
        $this->assertSame(1, $sent);
    }

    public function test_nobody_waves_at_themselves(): void
    {
        Event::fake([Waved::class]);

        $this->actingAs($this->me)->postJson(route('waves.store', $this->me))->assertUnprocessable();

        Event::assertNotDispatched(Waved::class);
    }
}
