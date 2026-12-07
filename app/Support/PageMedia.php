<?php

namespace App\Support;

use App\Models\Page;

final class PageMedia
{
    /** picture, video, or screenshot. A YouTube link counts as a video. */
    public static function kind(Page $page): string
    {
        $path = $page->media_path;

        if ($page->video_link || $page->media_poster || self::isVideo($path)) {
            return 'video';
        }

        if (is_string($path) && str_contains($path, 'snapshot')) {
            return 'screenshot';
        }

        return 'picture';
    }

    private static function isVideo(string $path): bool
    {
        if ($path === '') {
            return false;
        }

        $base = strtolower(strtok($path, '?#') ?: '');

        foreach (['.mp4', '.avi', '.mpeg', '.mov', '.webm', '.quicktime'] as $suffix) {
            if (str_ends_with($base, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
