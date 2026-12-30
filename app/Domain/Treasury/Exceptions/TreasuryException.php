<?php

declare(strict_types=1);

namespace App\Domain\Treasury\Exceptions;

use RuntimeException;

/** Raised on an invalid treasury operation (e.g. a non-positive amount). */
class TreasuryException extends RuntimeException {}
