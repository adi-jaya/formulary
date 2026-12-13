<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\FormularyPeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FormularyPeriod extends Model
{
    /** @use HasFactory<FormularyPeriodFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'period_year',
        'open_month',
        'is_open',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'open_month' => 'integer',
            'is_open' => 'boolean',
        ];
    }
}
