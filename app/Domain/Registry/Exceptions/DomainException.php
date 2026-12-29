<?php

declare(strict_types=1);

namespace App\Domain\Registry\Exceptions;

use RuntimeException;

/** Raised when a custom-domain request or lifecycle transition is invalid. */
class DomainException extends RuntimeException {}
