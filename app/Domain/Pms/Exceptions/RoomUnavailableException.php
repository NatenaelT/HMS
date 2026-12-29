<?php

declare(strict_types=1);

namespace App\Domain\Pms\Exceptions;

/** No room of the requested type is free for the whole stay (PMS-03, AT-03). */
class RoomUnavailableException extends PmsException {}
