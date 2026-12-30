<?php

declare(strict_types=1);

namespace App\Domain\Spa\Exceptions;

use RuntimeException;

/** Raised on an invalid spa operation (e.g. an invalid appointment transition). */
class SpaException extends RuntimeException {}
