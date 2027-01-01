<?php

namespace App\Http\Controllers;

use App\Events\Waved;
use App\Models\User;
use App\Support\GamesWorld;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

class WaveController extends Controller
{
    /** How long before the same person can be waved at again. The client's
     * WAVE_EVERY_MS (useOnline.js) matches. */
    public const EVERY_SECONDS = 10;

    /** How long a wave can be answered: a wave the other way within this is
     * a wave back. As long as one can wait for a hidden tab and then show
     * (useOnline.js WAVE_WAITS_MS and WAVE_SHOWN_MS), and a moment more. */
    public const ANSWER_SECONDS = 70;

    /**
     * Wave at someone. Whether they're online isn't checked: a wave at
     * someone who has just left reaches nobody.
     */
    public function store(Request $request, User $user): Response
    {
        abort_unless(GamesWorld::togetherEnabled(), 404);

        $from = $request->user();
        abort_if($from->is($user), 422);
        $wait = "wave:{$from->id}:{$user->id}";
        abort_unless(Cache::add($wait, true, self::EVERY_SECONDS), 429);

        // Kept before it goes, so an answer that beats this request is one.
        $myWave = "waved:{$from->id}:{$user->id}";
        $theirWave = "waved:{$user->id}:{$from->id}";
        Cache::put($myWave, true, self::ANSWER_SECONDS);
        $back = Cache::has($theirWave);

        try {
            Waved::dispatch($from, $user, $back);
        } catch (Throwable $e) {
            // It never went, so there's nothing to wait for before trying again.
            Cache::forget($wait);
            Cache::forget($myWave);
            throw $e;
        }

        // A wave back ends it: the next wave, by either, is a new one.
        if ($back) {
            Cache::forget($myWave);
            Cache::forget($theirWave);
        }

        return response()->noContent();
    }
}
