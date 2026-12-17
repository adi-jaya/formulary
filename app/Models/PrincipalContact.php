<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrincipalContact extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'principal_key',
        'principal_name',
        'pic_name',
        'pic_phone',
    ];
}
