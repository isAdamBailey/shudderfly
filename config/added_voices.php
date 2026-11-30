<?php

return [
    // How many voices may be added beside the built-in ones, so the picker
    // and warming stay small.
    'max_voices' => (int) env('ADDED_VOICES_MAX', 6),

    // The sample a voice is cloned from. DeepInfra documents no limits (it
    // took 2 to 30 s when tried, issue #237), so these are ours: too short a
    // sample clones badly, and anything past max_seconds is trimmed off.
    'min_seconds' => 6,
    'max_seconds' => 30,
    'recommended_seconds' => [10, 15],
    'max_kilobytes' => 10240,
];
