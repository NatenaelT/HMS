<?php

declare(strict_types=1);

namespace App\Domain\Branding\Exceptions;

use RuntimeException;

/** Raised when branding input is invalid or a branding action is not allowed. */
class BrandingException extends RuntimeException {}
