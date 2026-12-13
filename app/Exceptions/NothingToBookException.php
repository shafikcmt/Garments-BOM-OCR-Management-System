<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised when every line of a booking has nothing to order (Materials to be Ordered is 0),
 * so no PO can be made. A class of its own so callers can answer it without also catching
 * the HTTP exceptions (403 buyer scope and so on) that are RuntimeExceptions too.
 */
class NothingToBookException extends RuntimeException
{
}
