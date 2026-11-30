<?php

namespace App\Providers;

use App\Models\AddedVoice;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Scoped, so a queue worker asks again for each job.
        $this->app->scoped(AddedVoice::OFFERED, fn () => AddedVoice::offered()->get(['id', 'key', 'name', 'voice_id']));
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }
}
