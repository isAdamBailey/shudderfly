<?php

namespace App\Support;

/**
 * The avatars someone can pick: the characters they can be. Each id is also
 * its character's in the cast (resources/js/constants/characters.js). The
 * client's list is resources/js/constants/avatars.js, which a test holds to
 * this one.
 */
class Avatars
{
    /**
     * @var array<int, string>
     */
    public const IDS = ['butt', 'guster'];
}
