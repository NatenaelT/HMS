<?php

declare(strict_types=1);

namespace App\Domain\Concierge\Exceptions;

use RuntimeException;

/** Raised on an invalid concierge operation (e.g. an illegal status transition). */
class ConciergeException extends RuntimeException {}
