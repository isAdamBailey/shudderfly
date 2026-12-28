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

        try {
            Waved::dispatch($from, $user);
        } catch (Throwable $e) {
            // It never went, so there's nothing to wait for before trying again.
            Cache::forget($wait);
            throw $e;
        }

        return response()->noContent();
    }
}
