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

        // Runs whether or not the AI voice is on: pruning never calls the
        // provider, and clips stored while it was on still need clearing.
        // Before pages:cleanup-stale, whose report says how many it deleted.
        $schedule->command('ai-voice:prune')
            ->weeklyOn(0, '1:30')
            ->timezone($weeklyTimezone)
            ->withoutOverlapping();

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

        // Makes the AI weekly overviews itself before sending.
        $schedule->command('send:weekly-stats-mail')
            ->weeklyOn(0, '8:00')
            ->timezone($weeklyTimezone)
            ->withoutOverlapping();

        // Cached clips are skipped, so only new or changed text is made, within
        // the share of the day's budget prewarming may use. 5:00am is after
        // the night's other jobs and before anyone is on. A song synced at
        // 1:00pm is warmed the next night, or the first time someone plays it.
        // A change of default voice (Santa on 1 December) remakes every clip:
        // --sync keeps that off the queue, one clip at a time, and in the
        // background so the scheduler doesn't wait. The lock outlasts a long
        // run but not a day, so a run killed partway doesn't block the next.
        $schedule->command('ai-voice:prewarm', ['--sync'])
            ->dailyAt('5:00')
            ->timezone($weeklyTimezone)
            ->when(fn () => AiVoice::enabled())
            ->withoutOverlapping(6 * 60)
            ->runInBackground();

        // Only schedule music sync if music is enabled
        $musicEnabled = SiteSetting::where('key', 'music_enabled')->first()?->value ?? false;

        if ($musicEnabled) {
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
