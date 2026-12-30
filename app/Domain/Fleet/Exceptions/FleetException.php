<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Exceptions;

use RuntimeException;

/** Raised on an invalid fleet/transport operation (e.g. over-capacity trip). */
class FleetException extends RuntimeException {}
