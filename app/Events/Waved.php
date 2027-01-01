<?php

namespace App\Events;

use App\Models\User;
use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

/**
 * Someone waved at someone else. Nothing is saved: it reaches whichever tabs
 * the person has open now, or nobody. It goes on a channel only they can hear
 * (not their notifications channel, which each page leaves and joins again),
 * so a wave costs two Pusher messages however many people are online.
 */
class Waved implements ShouldBroadcastNow
{
    use Dispatchable;

    /** Names this wave, so a person's tabs can agree on which one showed it. */
    public string $id;

    /** @param  bool  $back  Whether it answers a wave from `$to`. */
    public function __construct(public User $from, public User $to, public bool $back = false)
    {
        $this->id = (string) Str::uuid();
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(BroadcastChannel::name('waves.'.$this->to->id)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'Waved';
    }

    /**
     * @return array{id: string, back: bool, from: array{id: int, name: string, avatar: ?string}}
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->id,
            'back' => $this->back,
            'from' => [
                'id' => $this->from->id,
                'name' => $this->from->name,
                'avatar' => $this->from->avatar,
            ],
        ];
    }
}
