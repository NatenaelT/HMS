<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Exceptions;

use RuntimeException;

/** Raised on an invalid delivery operation (e.g. editing a delivered order). */
class DeliveryException extends RuntimeException {}
