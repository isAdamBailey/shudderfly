<?php

namespace App\Console\Commands;

use App\Mail\WeeklyStatsMail;
use App\Models\User;
use App\Services\UserWeeklyOverviewService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;

class SendWeeklyStatsMail extends Command
{
    protected $signature = 'send:weekly-stats-mail';

    protected $description = 'Send weekly stats email to users with edit pages permission';

    public function handle(UserWeeklyOverviewService $overviews)
    {
        // The email includes the AI summaries, so make them first.
        $this->call('users:generate-weekly-overviews');

        // Only users who can edit pages receive the email, but it links to
        // every user's summary.
        $permission = Permission::findByName('edit pages');
        $recipients = $permission
            ->users()
            ->select('id', 'name', 'email', 'weekly_profile_overview')
            ->orderBy('name')
            ->get();

        $summaryLinksByUserId = User::query()
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(
                fn (User $user) => [
                    $user->id => [
                        'name' => $user->name,
                        'url' => $this->profileUrl($user),
                    ],
                ]
            );

        foreach ($recipients as $user) {
            $summary = trim((string) $user->weekly_profile_overview);

            Mail::to($user->email)->send(new WeeklyStatsMail(
                $user,
                $summary !== '' ? $summary : "{$user->name} does not have a weekly summary yet.",
                $summaryLinksByUserId
                    ->except($user->id)
                    ->values()
                    ->all(),
                $overviews->weeklyContributions($user)
            ));
        }
    }

    private function profileUrl(User $user): string
    {
        return url('/users/'.urlencode($user->email));
    }
}
