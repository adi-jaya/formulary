<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProposalItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalItem extends Model
{
    /** @use HasFactory<ProposalItemFactory> */
    use HasFactory;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_DISETUJUI = 'disetujui';

    public const string STATUS_DITOLAK = 'ditolak';

    public const string STATUS_DIPERTIMBANGKAN = 'dipertimbangkan';

    /**
     * @var list<string>
     */
    public const array STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_DISETUJUI,
        self::STATUS_DITOLAK,
        self::STATUS_DIPERTIMBANGKAN,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'proposal_id',
        'sik2_medicine_code',
        'medicine_name',
        'active_ingredient',
        'principal_name',
        'base_price',
        'purchase_price',
        'apol_price',
        'principle_offer_price',
        'clinical_justification',
        'review_status',
        'review_notes',
        'vendor_notes',
        'reviewed_at',
        'reviewer_name',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'purchase_price' => 'decimal:2',
            'apol_price' => 'decimal:2',
            'principle_offer_price' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Menunggu Telaah',
            self::STATUS_DISETUJUI => 'DISETUJUI',
            self::STATUS_DITOLAK => 'DITOLAK',
            self::STATUS_DIPERTIMBANGKAN => 'DIPERTIMBANGKAN',
        ];
    }

    public static function labelForStatus(?string $status): string
    {
        $labels = self::statusLabels();

        return $labels[$status ?? self::STATUS_PENDING] ?? $labels[self::STATUS_PENDING];
    }

    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }
}
