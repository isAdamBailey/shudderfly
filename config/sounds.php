<?php

// The Sound Altar's limits: checked by the sound requests, and shared with
// the page (soundboardLimits) so its forms check the same ones first.
return [
    'max_title_length' => 100,
    'max_emoji_length' => 10,

    // Where recording stops by itself. An uploaded file may be longer.
    'max_seconds' => 60,

    // Largest recording or file, in kilobytes.
    'max_kilobytes' => 20480,
];
