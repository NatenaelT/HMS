<?php

declare(strict_types=1);

namespace App\Domain\Minibar\Exceptions;

use RuntimeException;

/** Raised on an invalid minibar operation (e.g. re-charging a posted record). */
class MinibarException extends RuntimeException {}
