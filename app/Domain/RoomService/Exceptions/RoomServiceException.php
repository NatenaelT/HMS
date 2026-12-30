<?php

declare(strict_types=1);

namespace App\Domain\RoomService\Exceptions;

use RuntimeException;

/** Raised on an invalid room-service operation (e.g. editing a delivered order). */
class RoomServiceException extends RuntimeException {}
