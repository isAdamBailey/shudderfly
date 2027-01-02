<?php

namespace App\Support;

/**
 * The "What's new" list on the Rules page: one entry for every bug fixed or
 * feature added, newest first. Each entry's text is a `whats_new.*` key in the
 * lang files, written in a child's words (it is read aloud by the speak button).
 */
class WhatsNew
{
    /**
     * @var array<int, array{date: string, key: string}>
     */
    public const ENTRIES = [
        ['date' => '2027-01-01', 'key' => 'whats_new.record_sounds'],
        ['date' => '2027-01-01', 'key' => 'whats_new.keep_recording'],
        ['date' => '2027-01-01', 'key' => 'whats_new.see_everyone'],
        ['date' => '2027-01-01', 'key' => 'whats_new.be_guster'],
        ['date' => '2027-01-01', 'key' => 'whats_new.avatars'],
        ['date' => '2027-01-01', 'key' => 'whats_new.billboard'],
        ['date' => '2027-01-01', 'key' => 'whats_new.sick_in_bed'],
        ['date' => '2027-01-01', 'key' => 'whats_new.share_links'],
        ['date' => '2027-01-01', 'key' => 'whats_new.waved_back'],
        ['date' => '2026-12-30', 'key' => 'whats_new.newest_holiday_books'],
        ['date' => '2026-12-30', 'key' => 'whats_new.soda_pop'],
        ['date' => '2026-12-29', 'key' => 'whats_new.small_waves'],
        ['date' => '2026-12-28', 'key' => 'whats_new.join'],
        ['date' => '2026-12-28', 'key' => 'whats_new.waves'],
        ['date' => '2026-12-22', 'key' => 'whats_new.dashboard_week'],
        ['date' => '2026-12-22', 'key' => 'whats_new.weekly_email'],
        ['date' => '2026-12-17', 'key' => 'whats_new.urinal_game'],
        ['date' => '2026-12-13', 'key' => 'whats_new.french_settings'],
        ['date' => '2026-12-13', 'key' => 'whats_new.world_doors'],
        ['date' => '2026-12-13', 'key' => 'whats_new.rules_list'],
        ['date' => '2026-12-06', 'key' => 'whats_new.world_menus'],
        ['date' => '2026-12-06', 'key' => 'whats_new.easier_words'],
        ['date' => '2026-11-29', 'key' => 'whats_new.new_voices'],
    ];

    /**
     * The entries in the current locale.
     *
     * @return array<int, array{date: string, text: string}>
     */
    public static function translated(): array
    {
        return array_map(fn (array $entry) => [
            'date' => $entry['date'],
            'text' => __('messages.'.$entry['key'], ['name' => config('app.child_name')]),
        ], self::ENTRIES);
    }
}
