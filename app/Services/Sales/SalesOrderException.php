<?php

namespace App\Services\Sales;

use RuntimeException;

/**
 * A TR form step that can't be done now. The message is shown to the user.
 */
class SalesOrderException extends RuntimeException {}
