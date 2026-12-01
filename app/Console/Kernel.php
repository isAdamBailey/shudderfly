<?php

namespace App\Console;

use App\Models\SiteSetting;
use App\Support\AiVoice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $weeklyTimezone = config('app.local_timezone');

        $schedule->command('pages:cleanup-stale')
            ->weeklyOn(0, '2:00')
            ->timezone($weeklyTimezone)
            ->withoutOverlapping();

        $schedule->command('storage:cleanup-temp')
            ->dailyAt('1:00')
            ->timezone($weeklyTimezone)
            ->withoutOverlapping();

        $schedule->command('stats:aggregate-site-statistics')
            ->dailyAt('3:00')
            ->timezone($weeklyTimezone)
            ->withoutOverlapping();

        // Runs the site-statistics aggregation and the AI weekly overviews
        // itself, in that order, before sending.
        $schedule->command('send:weekly-stats-mail')
            ->weeklyOn(0, '8:00')
            ->timezone($weeklyTimezone)
            ->withoutOverlapping();

        // Runs whether or not the AI voice is on: pruning never calls the
        // provider, and clips stored while it was on still need clearing.
        $schedule->command('ai-voice:prune')
            ->weeklyOn(0, '4:00')
            ->timezone($weeklyTimezone)
            ->withoutOverlapping();

        // Re-running is cheap: cached clips are skipped, so only new or
        // changed text (strings, books, songs) is generated, within the
        // share of the day's budget prewarming may use. Runs an hour after
        // the music sync, so songs it adds are warmed the same day. A change
        // of default voice (Santa on 1 December) remakes every clip, which
        // takes an hour or so: --sync keeps that off the queue, where it held
        // up everything else, and in the background, so the other scheduled
        // commands don't wait for it. The lock outlasts that but not a day,
        // so a run killed partway doesn't block the next.
        $schedule->command('ai-voice:prewarm', ['--sync'])
            ->dailyAt('14:00')
            ->timezone($weeklyTimezone)
            ->when(fn () => AiVoice::enabled())
            ->withoutOverlapping(6 * 60)
            ->runInBackground();

        // Only schedule music sync if music is enabled
        $musicEnabled = SiteSetting::where('key', 'music_enabled')->first()?->value ?? false;

        if ($musicEnabled) {
            // Before ai-voice:prewarm, which warms the songs this adds.
            $schedule->command('music:sync-youtube')
                ->dailyAt('13:00')
                ->timezone('America/Los_Angeles')
                ->withoutOverlapping();
        }

        // Cleanup old messages daily
        $messagingEnabled = SiteSetting::where('key', 'messaging_enabled')->first()?->value ?? false;
        if ($messagingEnabled) {
            $schedule->command('messages:cleanup')
                ->daily()
                ->withoutOverlapping();
        }
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
