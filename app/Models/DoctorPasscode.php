<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DoctorPasscodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorPasscode extends Model
{
    /** @use HasFactory<DoctorPasscodeFactory> */
    use HasFactory;

    public const WA_METHOD_COPY = 'copy_wa';

    public const WA_METHOD_WA_ME = 'wa_me';

    public const WA_METHOD_MANUAL = 'manual';

    /**
     * @var list<string>
     */
    public const array WA_METHODS = [
        self::WA_METHOD_COPY,
        self::WA_METHOD_WA_ME,
        self::WA_METHOD_MANUAL,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'doctor_id',
        'period_year',
        'open_month',
        'passcode_encrypted',
        'passcode_hash',
        'generated_at',
        'last_used_at',
        'wa_sent_at',
        'wa_sent_method',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'passcode_encrypted',
        'passcode_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'doctor_id' => 'integer',
            'period_year' => 'integer',
            'open_month' => 'integer',
            'generated_at' => 'datetime',
            'last_used_at' => 'datetime',
            'wa_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }
}
