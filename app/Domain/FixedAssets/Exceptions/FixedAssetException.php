<?php

declare(strict_types=1);

namespace App\Domain\FixedAssets\Exceptions;

use RuntimeException;

/** Raised on an invalid fixed-asset operation (e.g. disposing twice). */
class FixedAssetException extends RuntimeException {}
