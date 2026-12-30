<?php

declare(strict_types=1);

namespace App\Domain\Security\Exceptions;

use RuntimeException;

/** Raised on an invalid incident operation (e.g. an illegal status transition). */
class SecurityException extends RuntimeException {}
