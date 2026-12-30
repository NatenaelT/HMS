<?php

declare(strict_types=1);

namespace App\Domain\Recreation\Exceptions;

use RuntimeException;

/** Raised on an invalid gym/recreation operation (e.g. booking a full class). */
class RecreationException extends RuntimeException {}
