<?php

declare(strict_types=1);

namespace App\Domain\Bar\Exceptions;

use RuntimeException;

/** Raised on an invalid bar-tab operation (e.g. adding to a settled tab). */
class BarException extends RuntimeException {}
