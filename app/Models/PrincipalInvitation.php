<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrincipalInvitation extends Model
{
    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_FINALIZED = 'finalized';

    public const string OVERRIDE_OPEN = 'open';

    public const string OVERRIDE_CLOSED = 'closed';

    public const string WA_METHOD_COPY = 'copy_wa';

    public const string WA_METHOD_WA_ME = 'wa_me';

    public const string WA_METHOD_MANUAL = 'manual';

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
        'period_year',
        'principal_key',
        'principal_name',
        'token_encrypted',
        'token_hash',
        'access_override',
        'status',
        'pic_name',
        'pic_phone',
        'offer_letter_url',
        'generated_at',
        'last_accessed_at',
        'last_saved_at',
        'finalized_at',
        'wa_sent_at',
        'wa_sent_method',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token_encrypted',
        'token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'generated_at' => 'datetime',
            'last_accessed_at' => 'datetime',
            'last_saved_at' => 'datetime',
            'finalized_at' => 'datetime',
            'wa_sent_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<PrincipalOffer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(PrincipalOffer::class, 'principal_invitation_id');
    }

    public function isFinalized(): bool
    {
        return $this->status === self::STATUS_FINALIZED;
    }
}
