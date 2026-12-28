<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Media added and deleted, for the cleanup report and the dashboard.
        // Nothing else remembers a row once it has been deleted.
        Schema::create('media_changes', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 32);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('deleted')->default(0);
            // When a cleanup report told of it; null until then.
            $table->timestamp('reported_at')->nullable()->index();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_changes');
    }
};
