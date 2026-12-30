<?php

declare(strict_types=1);

namespace App\Domain\Vip\Exceptions;

use RuntimeException;

/** Raised on an invalid VIP operation (e.g. an unknown tier). */
class VipException extends RuntimeException {}
