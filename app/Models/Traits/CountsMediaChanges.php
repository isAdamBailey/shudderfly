<?php

namespace App\Models\Traits;

use App\Models\MediaChange;

/** Counts each one added or deleted for the cleanup report. */
trait CountsMediaChanges
{
    /** One of MediaChange::KINDS. */
    abstract public function mediaKind(): string;

    public static function bootCountsMediaChanges(): void
    {
        static::created(fn (self $model) => MediaChange::recordAdded($model->mediaKind()));
        static::deleted(fn (self $model) => MediaChange::recordDeleted($model->mediaKind()));
    }
}
