<?php

declare(strict_types=1);

namespace App\Domain\Tax\Exceptions;

use RuntimeException;

/** Raised on an invalid tax operation (e.g. filing an already-paid return). */
class TaxException extends RuntimeException {}
