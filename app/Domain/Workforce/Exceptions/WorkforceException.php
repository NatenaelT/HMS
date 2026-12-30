<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Exceptions;

use RuntimeException;

/** Raised on an invalid workforce/leave operation (e.g. overlapping leave). */
class WorkforceException extends RuntimeException {}
