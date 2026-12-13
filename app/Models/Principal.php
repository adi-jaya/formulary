<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PrincipalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Principal extends Model
{
    /** @use HasFactory<PrincipalFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'sik2_code',
        'name',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
        ];
    }
}
