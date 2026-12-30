<?php

declare(strict_types=1);

namespace App\Domain\Receivables\Exceptions;

use RuntimeException;

/** Raised on an invalid AR operation (e.g. overpayment, paying a void invoice). */
class ReceivableException extends RuntimeException {}
