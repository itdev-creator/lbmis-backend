<?php

namespace App\Services\Openings;

use RuntimeException;

/**
 * A step in an opening that can't be done right now. The message is shown to the user.
 */
class OpeningException extends RuntimeException {}
