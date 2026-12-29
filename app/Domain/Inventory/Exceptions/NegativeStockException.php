<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Exceptions;

/** An issue would drive on-hand below zero and the item forbids it (INV-06). */
class NegativeStockException extends InventoryException {}
