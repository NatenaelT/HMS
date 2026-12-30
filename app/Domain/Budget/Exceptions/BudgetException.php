<?php

declare(strict_types=1);

namespace App\Domain\Budget\Exceptions;

use RuntimeException;

/** Raised on an invalid budget operation (e.g. a line on a closed budget). */
class BudgetException extends RuntimeException {}
