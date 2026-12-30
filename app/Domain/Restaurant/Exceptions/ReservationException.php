<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Exceptions;

use RuntimeException;

/** Raised on an invalid reservation operation (e.g. a double-booked table). */
class ReservationException extends RuntimeException {}
