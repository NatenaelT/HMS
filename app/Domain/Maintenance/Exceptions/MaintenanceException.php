<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Exceptions;

use RuntimeException;

/**
 * Raised on an invalid maintenance operation (e.g. an illegal work-order status
 * transition). Carries a human-readable message surfaced back to the console.
 */
class MaintenanceException extends RuntimeException {}
