<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Media added or deleted: what the next cleanup report (pages:cleanup-stale)
 * tells, and the dashboard's last seven days. Models using CountsMediaChanges
 * record themselves; a delete that goes through a query fires no model event,
 * so it must be recorded by hand.
 */
class MediaChange extends Model
{
    public const VOICE_MESSAGE = 'voice_message';

    public const AI_VOICE_CLIP = 'ai_voice_clip';

    /** What the report counts, in its order. Each has a messages.media_report.<kind> label. */
    public const KINDS = [
        'book',
        'picture',
        'video',
        'youtube_video',
        'screenshot',
        'text_page',
        'song',
        'sound',
        self::VOICE_MESSAGE,
        self::AI_VOICE_CLIP,
    ];

    protected $fillable = ['kind', 'added', 'deleted'];

    protected $casts = ['reported_at' => 'datetime'];

    public static function recordAdded(string $kind): void
    {
        self::record(['kind' => $kind, 'added' => 1]);
    }

    public static function recordDeleted(string $kind, int $count = 1): void
    {
        self::record(['kind' => $kind, 'deleted' => $count]);
    }

    /**
     * Changes no cleanup report has told of yet, up to $lastId.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnreported(Builder $query, int $lastId = PHP_INT_MAX): void
    {
        $query->whereNull('reported_at')->where('id', '<=', $lastId);
    }

    /** @return array<string, array{added: int, deleted: int}> */
    public static function lastWeek(): array
    {
        return self::totals(self::query()->where('created_at', '>=', now()->subWeek()));
    }

    /**
     * Every kind's totals among $changes.
     *
     * @param  Builder<self>  $changes
     * @return array<string, array{added: int, deleted: int}>
     */
    public static function totals(Builder $changes): array
    {
        $sums = $changes
            ->selectRaw('kind, sum(added) as added, sum(deleted) as deleted')
            ->groupBy('kind')
            ->get()
            ->keyBy('kind');

        return collect(self::KINDS)
            ->mapWithKeys(fn (string $kind) => [$kind => [
                'added' => (int) ($sums[$kind]->added ?? 0),
                'deleted' => (int) ($sums[$kind]->deleted ?? 0),
            ]])
            ->all();
    }

    /** Only a count for a report, so a failure never stops the change itself. */
    private static function record(array $attributes): void
    {
        rescue(fn () => self::create($attributes));
    }
}
