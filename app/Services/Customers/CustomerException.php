<?php

namespace App\Services\Customers;

use RuntimeException;

/**
 * A customer step that can't be done now. The message is shown to the user.
 */
class CustomerException extends RuntimeException {}
