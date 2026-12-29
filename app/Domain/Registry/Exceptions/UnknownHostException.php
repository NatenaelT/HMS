<?php

declare(strict_types=1);

namespace App\Domain\Registry\Exceptions;

use RuntimeException;

/** Raised when a Host cannot be mapped to a verified, active destination. */
class UnknownHostException extends RuntimeException {}
