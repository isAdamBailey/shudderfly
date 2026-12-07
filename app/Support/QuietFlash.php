<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;

/**
 * A maintenance flash (create, update, delete, upload, block, bulk) is shown
 * to someone who can edit pages or who is an admin, and not read aloud.
 */
final class QuietFlash
{
    public static function on(RedirectResponse $response, string $message): RedirectResponse
    {
        $response = $response->with('success', $message);

        $privileged = auth()->user()->getAllPermissions()
            ->pluck('name')
            ->intersect(['edit pages', 'admin', 'super admin'])
            ->isNotEmpty();

        return $privileged ? $response->with('quiet', true) : $response;
    }
}
