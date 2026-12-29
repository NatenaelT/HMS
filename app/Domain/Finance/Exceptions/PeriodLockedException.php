<?php

declare(strict_types=1);

namespace App\Domain\Finance\Exceptions;

/** A posting falls in a locked accounting period (FIN-06). */
class PeriodLockedException extends FinanceException {}
