<?php

declare(strict_types=1);

namespace App\Domain\Pms\Exceptions;

/** Check-in blocked because the assigned room is not clean (PMS-06). */
class DirtyRoomException extends PmsException {}
