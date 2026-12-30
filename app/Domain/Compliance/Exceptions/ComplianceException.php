<?php

declare(strict_types=1);

namespace App\Domain\Compliance\Exceptions;

use RuntimeException;

/** Raised on an invalid compliance operation (e.g. an illegal status transition). */
class ComplianceException extends RuntimeException {}
