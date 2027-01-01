<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Support\Avatars;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Who you are in the Games World (issue #252): its wording in every language. */
class GamesWorldCharacterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_world_is_worded_for_every_avatar_in_every_locale(): void
    {
        // What names the Butt in each language.
        $butt = ['en' => 'Butt', 'es' => 'Trasero', 'fr' => 'Fesses'];

        foreach (SetLocale::SUPPORTED_LOCALES as $locale) {
            $messages = require lang_path("$locale/messages.php");

            foreach (['stage_aria', 'stage_lanes_aria', 'actions_open'] as $name) {
                $key = "games.world.$name";
                $where = "$key ($locale)";

                $this->assertStringContainsStringIgnoringCase($butt[$locale], $messages[$key], $where);

                foreach (array_diff(Avatars::IDS, ['butt']) as $avatar) {
                    $worded = $messages["{$key}_$avatar"] ?? '';
                    $this->assertStringContainsString($messages["games.cast.$avatar"], $worded, $where);
                    $this->assertStringNotContainsStringIgnoringCase($butt[$locale], $worded, $where);
                    // The same placeholders, so the title still goes in.
                    $this->assertSame(
                        str_contains($messages[$key], ':title'),
                        str_contains($worded, ':title'),
                        $where,
                    );
                }
            }
        }
    }
}
