<?php

declare(strict_types=1);

namespace App\Domain\Laundry\Exceptions;

use RuntimeException;

/** Raised on an invalid laundry operation (e.g. an illegal status transition). */
class LaundryException extends RuntimeException {}
