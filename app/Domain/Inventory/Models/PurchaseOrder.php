<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'draft', 'currency' => 'ETB'];

    protected $fillable = [
        'tenant_id', 'supplier_id', 'stock_location_id', 'number', 'status', 'currency', 'notes',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, ['approved', 'partially_received'], true);
    }
}
