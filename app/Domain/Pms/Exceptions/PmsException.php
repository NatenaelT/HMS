<?php

declare(strict_types=1);

namespace App\Domain\Pms\Exceptions;

use RuntimeException;

/** Base for recoverable front-desk/PMS errors (surfaced as 409/422). */
class PmsException extends RuntimeException {}
