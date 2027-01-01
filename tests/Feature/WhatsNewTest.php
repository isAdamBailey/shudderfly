<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\WhatsNew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WhatsNewTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_entry_is_written_in_every_locale(): void
    {
        foreach (SetLocale::SUPPORTED_LOCALES as $locale) {
            $messages = require lang_path("$locale/messages.php");

            foreach (WhatsNew::ENTRIES as $entry) {
                $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $entry['date'], $entry['key']);
                $this->assertNotSame('', trim($messages[$entry['key']] ?? ''), "{$entry['key']} ($locale)");
            }
        }
    }

    public function test_entry_keys_are_unique(): void
    {
        $keys = array_column(WhatsNew::ENTRIES, 'key');

        $this->assertSame(array_unique($keys), $keys);
    }

    public function test_entries_are_newest_first(): void
    {
        $dates = array_column(WhatsNew::ENTRIES, 'date');
        $sorted = $dates;
        rsort($sorted);

        $this->assertSame($sorted, $dates);
    }

    public function test_rules_page_shows_whats_new_in_the_users_language(): void
    {
        $user = User::factory()->create(['locale' => 'es']);

        $this->actingAs($user)
            ->get(route('rules'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rules')
                ->has('whatsNew', count(WhatsNew::ENTRIES))
                ->where('whatsNew.0.date', WhatsNew::ENTRIES[0]['date'])
                ->where('whatsNew.0.text', __('messages.'.WhatsNew::ENTRIES[0]['key'], ['name' => config('app.child_name')], 'es'))
            );
    }
}
