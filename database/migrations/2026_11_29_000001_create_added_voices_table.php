<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // See App\Models\AddedVoice. A take is one recording: the folder of
        // its sample and audition clips in private storage, and its voice
        // at DeepInfra.
        Schema::create('added_voices', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name', 40)->unique();
            $table->string('status', 16);
            $table->string('failure', 16)->nullable();
            $table->boolean('offered')->default(false);
            $table->string('take', 36)->nullable();
            $table->string('voice_id')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->string('pending_take', 36)->nullable();
            $table->string('pending_voice_id')->nullable();
            $table->timestamp('pending_consented_at')->nullable();
            $table->json('discarded')->nullable();
            $table->boolean('discard_failed')->default(false);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('added_voices');
    }
};
