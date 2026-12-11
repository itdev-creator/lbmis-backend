<?php

namespace App\Services\Franchisees;

use RuntimeException;

/**
 * The owner's login can't be made or sent. The message is shown to the user.
 */
class OwnerAccountException extends RuntimeException {}
