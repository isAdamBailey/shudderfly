<?php

namespace App\Console\Commands\Concerns;

use App\Support\AiVoice;
use App\Support\ClonedVoices;

/**
 * The `voice?*` argument the cloned-voice commands share, checked along
 * with the provider key every one of them needs.
 */
trait PicksClonedVoices
{
    /**
     * The voices asked for (all when none), or null after reporting an
     * unknown one or a missing key.
     *
     * @return list<string>|null
     */
    protected function pickVoices(): ?array
    {
        $voices = $this->argument('voice') ?: ClonedVoices::NAMES;

        if ($unknown = array_diff($voices, ClonedVoices::NAMES)) {
            $this->error('Unknown voice: '.implode(', ', $unknown).'. Choose from '.implode(', ', ClonedVoices::NAMES).'.');

            return null;
        }

        if (! AiVoice::configured()) {
            $this->error('AI_VOICE_API_KEY is not set.');

            return null;
        }

        return array_values($voices);
    }
}
