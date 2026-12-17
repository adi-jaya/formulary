<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrincipalOffer extends Model
{
    public const string AVAILABILITY_AVAILABLE = 'available';

    public const string AVAILABILITY_UNAVAILABLE = 'unavailable';

    public const string AVAILABILITY_DISCONTINUED = 'discontinued';

    /**
     * @var list<string>
     */
    public const array AVAILABILITY_STATUSES = [
        self::AVAILABILITY_AVAILABLE,
        self::AVAILABILITY_UNAVAILABLE,
        self::AVAILABILITY_DISCONTINUED,
    ];

    public const string PPN_INCLUDE = 'include_ppn';

    public const string PPN_EXCLUDE = 'exclude_ppn';

    /**
     * @var list<string>
     */
    public const array PPN_STATUSES = [
        self::PPN_INCLUDE,
        self::PPN_EXCLUDE,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'principal_invitation_id',
        'period_year',
        'principal_key',
        'medicine_key',
        'medicine_name',
        'availability_status',
        'offer_price',
        'packaging_unit',
        'ppn_status',
        'principle_notes',
        'submitted_at',
        'applied_to_recap_at',
        'applied_by',
        'applied_price',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'principal_invitation_id' => 'integer',
            'period_year' => 'integer',
            'offer_price' => 'decimal:2',
            'applied_price' => 'decimal:2',
            'submitted_at' => 'datetime',
            'applied_to_recap_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PrincipalInvitation, $this>
     */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(PrincipalInvitation::class, 'principal_invitation_id');
    }

    /**
     * @return array<string, string>
     */
    public static function availabilityLabels(): array
    {
        return [
            self::AVAILABILITY_AVAILABLE => 'Tersedia',
            self::AVAILABILITY_UNAVAILABLE => 'Tidak Tersedia',
            self::AVAILABILITY_DISCONTINUED => 'Discontinue',
        ];
    }

    public static function labelForAvailability(?string $status): string
    {
        $labels = self::availabilityLabels();

        return $labels[$status ?? ''] ?? 'Belum Direspons';
    }

    /**
     * @return array<string, string>
     */
    public static function ppnLabels(): array
    {
        return [
            self::PPN_INCLUDE => 'Termasuk PPN',
            self::PPN_EXCLUDE => 'Belum Termasuk PPN',
        ];
    }

    public static function labelForPpn(?string $status): string
    {
        $labels = self::ppnLabels();

        return $labels[$status ?? ''] ?? '-';
    }

    public function canApplyToRecap(): bool
    {
        return $this->availability_status === self::AVAILABILITY_AVAILABLE && $this->offer_price !== null;
    }

    public function needsApplyToRecap(): bool
    {
        if (! $this->canApplyToRecap()) {
            return false;
        }

        if ($this->applied_to_recap_at === null || $this->applied_price === null) {
            return true;
        }

        return round((float) $this->offer_price, 2) !== round((float) $this->applied_price, 2);
    }
}
