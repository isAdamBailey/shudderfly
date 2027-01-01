<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The generated faces are gone: anyone who had picked one is back to
     * their initials.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNotNull('avatar')
            ->whereNotIn('avatar', ['butt', 'guster'])
            ->update(['avatar' => null]);
    }

    /**
     * Which face each person had isn't kept, so there's nothing to undo.
     */
    public function down(): void {}
};
