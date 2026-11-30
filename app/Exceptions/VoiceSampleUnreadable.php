<?php

namespace App\Exceptions;

use RuntimeException;

/** A voice sample has no audio that can be read. */
class VoiceSampleUnreadable extends RuntimeException {}
