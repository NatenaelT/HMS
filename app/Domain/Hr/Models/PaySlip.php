<?php

declare(strict_types=1);

namespace App\Domain\Hr\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaySlip extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'pay_run_id', 'employee_id', 'gross_minor', 'income_tax_minor',
        'pension_employee_minor', 'pension_employer_minor', 'other_deductions_minor', 'net_minor',
    ];

    protected $casts = [
        'gross_minor' => 'integer',
        'income_tax_minor' => 'integer',
        'pension_employee_minor' => 'integer',
        'pension_employer_minor' => 'integer',
        'other_deductions_minor' => 'integer',
        'net_minor' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
