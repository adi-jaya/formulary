<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FormularyPeriod;
use App\Models\PrincipalContact;
use App\Models\PrincipalInvitation;
use App\Models\PrincipalOffer;
use App\Models\ProposalItem;
use App\Queries\ProposalItemRecapQuery;
use App\Support\PhoneNormalizer;
use App\Support\TextNormalizer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

class PrincipalPortalService
{
    public function normalizeKey(?string $value): string
    {
        return mb_strtolower(TextNormalizer::collapseWhitespace($value));
    }

    public function hashToken(string $plainToken): string
    {
        return hash_hmac('sha256', $plainToken, (string) config('app.key'));
    }

    public function generateUniqueToken(?string $excludeHash = null): string
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $token = bin2hex(random_bytes(24));
            $hash = $this->hashToken($token);

            if ($excludeHash !== null && hash_equals($excludeHash, $hash)) {
                continue;
            }

            if (! PrincipalInvitation::query()->where('token_hash', $hash)->exists()) {
                return $token;
            }
        }

        throw new RuntimeException('Gagal menghasilkan token portal Principle yang unik.');
    }

    public function decryptToken(PrincipalInvitation $invitation): string
    {
        return Crypt::decryptString($invitation->token_encrypted);
    }

    public function buildPortalUrl(PrincipalInvitation $invitation): string
    {
        return route('portal.principle.show', ['token' => $this->decryptToken($invitation)]);
    }

    public function resolveInvitationByToken(string $plainToken): ?PrincipalInvitation
    {
        if (preg_match('/^[a-f0-9]{32,128}$/i', $plainToken) !== 1) {
            return null;
        }

        return PrincipalInvitation::query()
            ->where('token_hash', $this->hashToken($plainToken))
            ->first();
    }

    /**
     * @param  list<string>|null  $allowedStatuses
     * @return array<string, array{principal_key: string, principal_name: string, medicine_count: int}>
     */
    public function discoverPeriodPrincipals(int $periodYear, ?array $allowedStatuses = null): array
    {
        $query = ProposalItem::query()
            ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id')
            ->where('proposals.period_year', $periodYear)
            ->whereNotNull('proposal_items.principal_name')
            ->whereRaw("TRIM(proposal_items.principal_name) != ''");

        if ($allowedStatuses !== null && $allowedStatuses !== []) {
            $query->whereIn('proposal_items.review_status', $allowedStatuses);
        }

        $rows = $query->select([
            'proposal_items.principal_name',
            'proposal_items.medicine_name',
        ])->get();

        /** @var array<string, array{principal_key: string, principal_name: string, medicine_keys: array<string, true>}> $grouped */
        $grouped = [];

        foreach ($rows as $row) {
            $cleanPrincipal = TextNormalizer::collapseWhitespace((string) $row->principal_name);
            $principalKey = $this->normalizeKey($cleanPrincipal);
            if ($principalKey === '') {
                continue;
            }

            if (! isset($grouped[$principalKey])) {
                $grouped[$principalKey] = [
                    'principal_key' => $principalKey,
                    'principal_name' => $cleanPrincipal,
                    'medicine_keys' => [],
                ];
            }

            $medicineKey = $this->normalizeKey((string) $row->medicine_name);
            if ($medicineKey !== '') {
                $grouped[$principalKey]['medicine_keys'][$medicineKey] = true;
            }
        }

        uasort(
            $grouped,
            static fn (array $a, array $b): int => strnatcasecmp($a['principal_name'], $b['principal_name'])
        );

        $result = [];
        foreach ($grouped as $key => $entry) {
            $result[$key] = [
                'principal_key' => $entry['principal_key'],
                'principal_name' => $entry['principal_name'],
                'medicine_count' => count($entry['medicine_keys']),
            ];
        }

        return $result;
    }

    /**
     * @return array{created: int, skipped: int}
     */
    public function generateForAllPeriodPrincipals(int $periodYear): array
    {
        $principals = $this->discoverPeriodPrincipals($periodYear);
        $existingKeys = PrincipalInvitation::query()
            ->where('period_year', $periodYear)
            ->pluck('principal_key')
            ->flip()
            ->all();

        $contactsByKey = PrincipalContact::query()
            ->whereIn('principal_key', array_keys($principals))
            ->get()
            ->keyBy('principal_key');

        $created = 0;
        $skipped = 0;

        foreach ($principals as $principalKey => $info) {
            if (isset($existingKeys[$principalKey])) {
                $skipped++;

                continue;
            }

            $token = $this->generateUniqueToken();
            $contact = $contactsByKey->get($principalKey);

            PrincipalInvitation::query()->create([
                'period_year' => $periodYear,
                'principal_key' => $principalKey,
                'principal_name' => $info['principal_name'],
                'token_encrypted' => Crypt::encryptString($token),
                'token_hash' => $this->hashToken($token),
                'status' => PrincipalInvitation::STATUS_DRAFT,
                'pic_name' => $contact?->pic_name,
                'pic_phone' => $contact?->pic_phone,
                'generated_at' => now(),
            ]);

            $created++;
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
        ];
    }

    public function createOrRegenerateInvitation(int $periodYear, string $principalName): PrincipalInvitation
    {
        $cleanName = TextNormalizer::collapseWhitespace($principalName);
        $principalKey = $this->normalizeKey($cleanName);

        if ($principalKey === '') {
            throw new InvalidArgumentException('Nama Principle tidak boleh kosong.');
        }

        $existing = PrincipalInvitation::query()
            ->where('period_year', $periodYear)
            ->where('principal_key', $principalKey)
            ->first();

        $token = $this->generateUniqueToken($existing?->token_hash);

        if ($existing !== null) {
            $existing->forceFill([
                'principal_name' => $cleanName,
                'token_encrypted' => Crypt::encryptString($token),
                'token_hash' => $this->hashToken($token),
                'generated_at' => now(),
                'wa_sent_at' => null,
                'wa_sent_method' => null,
            ])->save();

            return $existing->fresh();
        }

        $contact = PrincipalContact::query()
            ->where('principal_key', $principalKey)
            ->first();

        return PrincipalInvitation::query()->create([
            'period_year' => $periodYear,
            'principal_key' => $principalKey,
            'principal_name' => $cleanName,
            'token_encrypted' => Crypt::encryptString($token),
            'token_hash' => $this->hashToken($token),
            'status' => PrincipalInvitation::STATUS_DRAFT,
            'pic_name' => $contact?->pic_name,
            'pic_phone' => $contact?->pic_phone,
            'generated_at' => now(),
        ]);
    }

    public function saveContact(string $principalName, ?string $picName, ?string $picPhone): PrincipalContact
    {
        $cleanPrincipal = TextNormalizer::collapseWhitespace($principalName);
        $principalKey = $this->normalizeKey($cleanPrincipal);

        if ($principalKey === '') {
            throw new InvalidArgumentException('Nama Principle tidak boleh kosong.');
        }

        $cleanPicName = TextNormalizer::collapseWhitespace($picName);
        $normalizedPhone = PhoneNormalizer::normalize($picPhone);
        $rawPhone = TextNormalizer::collapseWhitespace($picPhone);

        return PrincipalContact::query()->updateOrCreate(
            ['principal_key' => $principalKey],
            [
                'principal_name' => $cleanPrincipal,
                'pic_name' => $cleanPicName !== '' ? $cleanPicName : null,
                'pic_phone' => $normalizedPhone ?? ($rawPhone !== '' ? $rawPhone : null),
            ]
        );
    }

    public function buildWhatsappMessage(PrincipalInvitation $invitation, FormularyPeriod $period, int $medicineCount): string
    {
        $picName = TextNormalizer::collapseWhitespace($invitation->pic_name);
        $greeting = $picName !== ''
            ? "Yth. {$picName} ({$invitation->principal_name}),"
            : "Yth. Tim {$invitation->principal_name},";

        $dateRange = $period->formatPrincipleDateRange();
        $scheduleSentence = $dateRange !== null
            ? " pada periode {$dateRange}"
            : '';

        $portalUrl = $this->buildPortalUrl($invitation);

        return implode("\n", [
            "Assalamu'alaikum wr. wb.",
            $greeting,
            '',
            "Dengan hormat, kami mengundang Bapak/Ibu untuk mengisi Harga Penawaran Obat Formularium Tahun {$period->period_year} RS Aisyiyah Siti Fatimah Tulangan ({$medicineCount} item obat){$scheduleSentence}.",
            '',
            'Silakan mengakses tautan khusus berikut (tanpa perlu login/passcode):',
            $portalUrl,
            '',
            'Catatan: Tautan ini bersifat khusus untuk Principle Anda. Data dapat disimpan sebagai draft terlebih dahulu sebelum difinalisasi.',
            '',
            'Terima kasih atas kerja sama yang baik.',
            "Wassalamu'alaikum wr. wb.",
            'Instalasi Farmasi — RS Aisyiyah Siti Fatimah Tulangan',
        ]);
    }

    public function buildWhatsappUrl(?string $phone, string $message): ?string
    {
        $normalized = PhoneNormalizer::normalize($phone);
        if ($normalized === null) {
            return null;
        }

        return 'https://wa.me/'.$normalized.'?text='.rawurlencode($message);
    }

    public function markWaSent(PrincipalInvitation $invitation, string $method): PrincipalInvitation
    {
        if (! in_array($method, PrincipalInvitation::WA_METHODS, true)) {
            throw new InvalidArgumentException("Metode pengiriman WA tidak valid: {$method}");
        }

        $invitation->forceFill([
            'wa_sent_at' => now(),
            'wa_sent_method' => $method,
        ])->save();

        return $invitation;
    }

    public function resetWaSent(PrincipalInvitation $invitation): PrincipalInvitation
    {
        $invitation->forceFill([
            'wa_sent_at' => null,
            'wa_sent_method' => null,
        ])->save();

        return $invitation;
    }

    /**
     * @return array{
     *     sent: bool,
     *     method: ?string,
     *     method_label: ?string,
     *     sent_at: ?string,
     *     sent_at_label: ?string,
     *     update_url: string
     * }
     */
    public function formatWaStatus(PrincipalInvitation $invitation, string $updateUrl): array
    {
        $sentAt = $invitation->wa_sent_at?->copy()->timezone('Asia/Jakarta');

        return [
            'sent' => $sentAt !== null,
            'method' => $invitation->wa_sent_method,
            'method_label' => match ($invitation->wa_sent_method) {
                PrincipalInvitation::WA_METHOD_COPY => 'Copy WA',
                PrincipalInvitation::WA_METHOD_WA_ME => 'wa.me',
                PrincipalInvitation::WA_METHOD_MANUAL => 'Manual',
                default => null,
            },
            'sent_at' => $sentAt?->toIso8601String(),
            'sent_at_label' => $sentAt !== null ? $sentAt->format('d/m/Y H:i').' WIB' : null,
            'update_url' => $updateUrl,
        ];
    }

    /**
     * @return array{
     *     mode: string,
     *     can_edit: bool,
     *     can_view_summary: bool,
     *     badge_label: string,
     *     banner_message: string
     * }
     */
    public function resolvePortalAccess(PrincipalInvitation $invitation, FormularyPeriod $period, ?Carbon $now = null): array
    {
        if ($invitation->access_override === PrincipalInvitation::OVERRIDE_CLOSED) {
            return [
                'mode' => 'read_only_closed',
                'can_edit' => false,
                'can_view_summary' => true,
                'badge_label' => 'Ditutup',
                'banner_message' => 'Akses pengisian penawaran untuk Principle Anda sedang ditutup oleh Instalasi Farmasi.',
            ];
        }

        if ($invitation->isFinalized()) {
            return [
                'mode' => 'read_only_finalized',
                'can_edit' => false,
                'can_view_summary' => true,
                'badge_label' => 'Final — Mode Baca',
                'banner_message' => 'Penawaran Anda telah difinalisasi dan terkunci. Hubungi Instalasi Farmasi jika perlu melakukan revisi.',
            ];
        }

        if ($invitation->access_override === PrincipalInvitation::OVERRIDE_OPEN) {
            return [
                'mode' => 'editable',
                'can_edit' => true,
                'can_view_summary' => true,
                'badge_label' => 'Aktif (Dibuka Khusus)',
                'banner_message' => 'Akses pengisian penawaran dibuka khusus oleh Instalasi Farmasi.',
            ];
        }

        $current = ($now ?? Carbon::now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');

        if ($period->hasPrincipleDateRange()) {
            $dateRange = $period->formatPrincipleDateRange() ?? '';

            if ($period->isBeforePrincipleOpenWindow($current)) {
                return [
                    'mode' => 'not_open',
                    'can_edit' => false,
                    'can_view_summary' => false,
                    'badge_label' => 'Belum Dibuka',
                    'banner_message' => "Portal pengisian penawaran belum dibuka. Jadwal pengisian: {$dateRange}.",
                ];
            }

            if ($period->isAfterPrincipleOpenWindow($current)) {
                return [
                    'mode' => 'ended',
                    'can_edit' => false,
                    'can_view_summary' => true,
                    'badge_label' => 'Periode Berakhir',
                    'banner_message' => 'Periode pengisian penawaran telah berakhir.',
                ];
            }

            if ((bool) $period->is_principle_open) {
                return [
                    'mode' => 'editable',
                    'can_edit' => true,
                    'can_view_summary' => true,
                    'badge_label' => 'Aktif',
                    'banner_message' => "Portal pengisian penawaran aktif ({$dateRange}). Silakan isi harga penawaran dan simpan draft atau finalisasi.",
                ];
            }

            return [
                'mode' => 'read_only_closed',
                'can_edit' => false,
                'can_view_summary' => true,
                'badge_label' => 'Ditutup Sementara',
                'banner_message' => 'Portal pengisian penawaran sedang ditutup sementara oleh Instalasi Farmasi.',
            ];
        }

        if ((bool) $period->is_principle_open) {
            return [
                'mode' => 'editable',
                'can_edit' => true,
                'can_view_summary' => true,
                'badge_label' => 'Aktif',
                'banner_message' => 'Portal pengisian penawaran aktif. Silakan isi harga penawaran dan simpan draft atau finalisasi.',
            ];
        }

        return [
            'mode' => 'read_only_closed',
            'can_edit' => false,
            'can_view_summary' => true,
            'badge_label' => 'Ditutup',
            'banner_message' => 'Portal pengisian penawaran sedang ditutup sementara oleh Instalasi Farmasi.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildPortalMedicineRows(
        PrincipalInvitation $invitation,
        FormularyPeriod $period,
        bool $includeAdminComparison = false
    ): array {
        $allowedStatuses = $period->allowedPrincipleStatuses();
        $showBasePrice = $includeAdminComparison || $period->showsBasePriceToPrinciple();
        $showApolPrice = $includeAdminComparison || $period->showsApolPriceToPrinciple();

        $items = ProposalItemRecapQuery::build(['period_year' => $invitation->period_year])
            ->whereRaw('LOWER(TRIM(proposal_items.principal_name)) = ?', [$invitation->principal_key])
            ->whereIn('proposal_items.review_status', $allowedStatuses)
            ->get();

        /** @var array<string, array{
         *     medicine_key: string,
         *     medicine_name: string,
         *     active_ingredient: ?string,
         *     doctors: array<string, true>,
         *     base_price: ?float,
         *     apol_price: ?float,
         *     vendor_notes: list<string>,
         *     recap_prices: array<string, float>,
         *     proposal_item_count: int
         * }> $grouped */
        $grouped = [];

        foreach ($items as $item) {
            $medName = TextNormalizer::collapseWhitespace((string) $item->medicine_name);
            if ($medName === '') {
                continue;
            }

            $medKey = mb_strtolower($medName);
            $doctorKey = $item->doctor_id !== null
                ? 'id:'.$item->doctor_id
                : 'name:'.mb_strtolower(TextNormalizer::collapseWhitespace((string) $item->doctor_name));

            if (! isset($grouped[$medKey])) {
                $grouped[$medKey] = [
                    'medicine_key' => $medKey,
                    'medicine_name' => $medName,
                    'active_ingredient' => TextNormalizer::collapseWhitespace($item->active_ingredient) ?: null,
                    'doctors' => [],
                    'base_price' => $showBasePrice && $item->base_price !== null ? (float) $item->base_price : null,
                    'apol_price' => $showApolPrice && $item->apol_price !== null ? (float) $item->apol_price : null,
                    'vendor_notes' => [],
                    'recap_prices' => [],
                    'proposal_item_count' => 0,
                ];
            }

            $grouped[$medKey]['doctors'][$doctorKey] = true;
            $grouped[$medKey]['proposal_item_count']++;

            if ($grouped[$medKey]['active_ingredient'] === null && $item->active_ingredient !== null) {
                $ingredient = TextNormalizer::collapseWhitespace($item->active_ingredient);
                if ($ingredient !== '') {
                    $grouped[$medKey]['active_ingredient'] = $ingredient;
                }
            }

            if ($showBasePrice && $grouped[$medKey]['base_price'] === null && $item->base_price !== null) {
                $grouped[$medKey]['base_price'] = (float) $item->base_price;
            }

            if ($showApolPrice && $grouped[$medKey]['apol_price'] === null && $item->apol_price !== null) {
                $grouped[$medKey]['apol_price'] = (float) $item->apol_price;
            }

            $vendorNote = TextNormalizer::collapseWhitespace($item->vendor_notes);
            if ($vendorNote !== '' && ! in_array($vendorNote, $grouped[$medKey]['vendor_notes'], true)) {
                $grouped[$medKey]['vendor_notes'][] = $vendorNote;
            }

            if ($includeAdminComparison && $item->principle_offer_price !== null) {
                $roundedPrice = round((float) $item->principle_offer_price, 2);
                $grouped[$medKey]['recap_prices'][number_format($roundedPrice, 2, '.', '')] = $roundedPrice;
            }
        }

        $offersByMedKey = PrincipalOffer::query()
            ->where('principal_invitation_id', $invitation->id)
            ->get()
            ->keyBy('medicine_key');

        $rows = [];
        foreach ($grouped as $medKey => $entry) {
            /** @var PrincipalOffer|null $offer */
            $offer = $offersByMedKey->get($medKey);

            $row = [
                'medicine_key' => $entry['medicine_key'],
                'medicine_name' => $entry['medicine_name'],
                'active_ingredient' => $entry['active_ingredient'],
                'proposer_count' => count($entry['doctors']),
                'base_price' => $showBasePrice ? $entry['base_price'] : null,
                'apol_price' => $showApolPrice ? $entry['apol_price'] : null,
                'vendor_notes' => $entry['vendor_notes'] !== [] ? implode('; ', $entry['vendor_notes']) : null,
                'offer_id' => $offer?->id,
                'availability_status' => $offer?->availability_status,
                'availability_label' => PrincipalOffer::labelForAvailability($offer?->availability_status),
                'offer_price' => $offer?->offer_price !== null ? (float) $offer->offer_price : null,
                'packaging_unit' => $offer?->packaging_unit,
                'ppn_status' => $offer?->ppn_status,
                'ppn_label' => PrincipalOffer::labelForPpn($offer?->ppn_status),
                'principle_notes' => $offer?->principle_notes,
                'submitted_at' => $offer?->submitted_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').($offer?->submitted_at ? ' WIB' : ''),
                'applied_to_recap_at' => $offer?->applied_to_recap_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').($offer?->applied_to_recap_at ? ' WIB' : ''),
                'applied_by' => $offer?->applied_by,
                'applied_price' => $offer?->applied_price !== null ? (float) $offer->applied_price : null,
                'can_apply' => $offer?->canApplyToRecap() ?? false,
                'needs_apply' => $offer?->needsApplyToRecap() ?? false,
            ];

            if ($includeAdminComparison) {
                $recapPrices = array_values($entry['recap_prices']);
                $row['current_recap_price'] = $recapPrices[0] ?? null;
                $row['has_mixed_recap_prices'] = count($recapPrices) > 1;
                $row['proposal_item_count'] = $entry['proposal_item_count'];
            }

            $rows[] = $row;
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => strnatcasecmp((string) $a['medicine_name'], (string) $b['medicine_name'])
        );

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function saveSubmission(PrincipalInvitation $invitation, FormularyPeriod $period, array $validated): PrincipalInvitation
    {
        $validRows = collect($this->buildPortalMedicineRows($invitation, $period, false))->keyBy('medicine_key');

        return DB::transaction(function () use ($invitation, $validated, $validRows): PrincipalInvitation {
            $picName = TextNormalizer::collapseWhitespace($validated['pic_name'] ?? null);
            $picNameValue = $picName !== '' ? $picName : null;

            $rawPhone = TextNormalizer::collapseWhitespace($validated['pic_phone'] ?? null);
            $normalizedPhone = PhoneNormalizer::normalize($rawPhone);
            $picPhoneValue = $normalizedPhone ?? ($rawPhone !== '' ? $rawPhone : null);

            $offerLetterUrl = isset($validated['offer_letter_url']) && trim((string) $validated['offer_letter_url']) !== ''
                ? trim((string) $validated['offer_letter_url'])
                : null;

            foreach ($validated['items'] as $row) {
                $medKey = $this->normalizeKey((string) ($row['medicine_name'] ?? ''));
                if ($medKey === '' || ! $validRows->has($medKey)) {
                    continue;
                }

                $validRow = $validRows->get($medKey);
                $availability = isset($row['availability_status']) && $row['availability_status'] !== ''
                    ? (string) $row['availability_status']
                    : null;

                $offerPrice = ($availability === PrincipalOffer::AVAILABILITY_AVAILABLE
                    && isset($row['offer_price'])
                    && $row['offer_price'] !== ''
                    && $row['offer_price'] !== null)
                    ? round((float) $row['offer_price'], 2)
                    : null;

                $packagingUnit = TextNormalizer::collapseWhitespace($row['packaging_unit'] ?? null);
                $packagingUnitValue = $packagingUnit !== '' ? $packagingUnit : null;

                $ppnStatus = isset($row['ppn_status']) && $row['ppn_status'] !== ''
                    ? (string) $row['ppn_status']
                    : null;

                $principleNotes = TextNormalizer::collapseWhitespace($row['principle_notes'] ?? null);
                $principleNotesValue = $principleNotes !== '' ? $principleNotes : null;

                if (
                    $availability !== null
                    || $offerPrice !== null
                    || $packagingUnitValue !== null
                    || $ppnStatus !== null
                    || $principleNotesValue !== null
                ) {
                    PrincipalOffer::query()->updateOrCreate(
                        [
                            'principal_invitation_id' => $invitation->id,
                            'medicine_key' => $medKey,
                        ],
                        [
                            'period_year' => $invitation->period_year,
                            'principal_key' => $invitation->principal_key,
                            'medicine_name' => (string) $validRow['medicine_name'],
                            'availability_status' => $availability,
                            'offer_price' => $offerPrice,
                            'packaging_unit' => $packagingUnitValue,
                            'ppn_status' => $ppnStatus,
                            'principle_notes' => $principleNotesValue,
                            'submitted_at' => now(),
                        ]
                    );
                }
            }

            $invitationUpdates = [
                'pic_name' => $picNameValue,
                'pic_phone' => $picPhoneValue,
                'offer_letter_url' => $offerLetterUrl,
                'last_saved_at' => now(),
            ];

            if (($validated['action'] ?? 'draft') === 'finalize') {
                $invitationUpdates['status'] = PrincipalInvitation::STATUS_FINALIZED;
                $invitationUpdates['finalized_at'] = now();
            }

            $invitation->forceFill($invitationUpdates)->save();

            if ($picNameValue !== null || $picPhoneValue !== null) {
                $contact = PrincipalContact::query()
                    ->where('principal_key', $invitation->principal_key)
                    ->first();

                if ($contact === null) {
                    PrincipalContact::query()->create([
                        'principal_key' => $invitation->principal_key,
                        'principal_name' => $invitation->principal_name,
                        'pic_name' => $picNameValue,
                        'pic_phone' => $picPhoneValue,
                    ]);
                } else {
                    $contactUpdates = [];
                    if ($contact->pic_name === null && $picNameValue !== null) {
                        $contactUpdates['pic_name'] = $picNameValue;
                    }
                    if ($contact->pic_phone === null && $picPhoneValue !== null) {
                        $contactUpdates['pic_phone'] = $picPhoneValue;
                    }
                    if ($contactUpdates !== []) {
                        $contact->forceFill($contactUpdates)->save();
                    }
                }
            }

            return $invitation->fresh(['offers']);
        });
    }

    public function applyOfferToRecap(PrincipalOffer $offer, string $reviewerName): int
    {
        if (! $offer->canApplyToRecap()) {
            throw new InvalidArgumentException('Penawaran obat ini tidak memiliki harga tersedia untuk diterapkan ke Rekapitulasi.');
        }

        $roundedPrice = round((float) $offer->offer_price, 2);

        return DB::transaction(function () use ($offer, $reviewerName, $roundedPrice): int {
            $updatedRows = ProposalItem::query()
                ->whereHas('proposal', fn ($q) => $q->where('period_year', $offer->period_year))
                ->whereRaw('LOWER(TRIM(principal_name)) = ?', [$offer->principal_key])
                ->whereRaw('LOWER(TRIM(medicine_name)) = ?', [$offer->medicine_key])
                ->update([
                    'principle_offer_price' => $roundedPrice,
                ]);

            $offer->update([
                'applied_to_recap_at' => now(),
                'applied_by' => $reviewerName,
                'applied_price' => $roundedPrice,
            ]);

            return $updatedRows;
        });
    }

    /**
     * @return array{applied_offers: int, updated_items: int}
     */
    public function applyAllAvailableOffersToRecap(PrincipalInvitation $invitation, string $reviewerName): array
    {
        $offers = $invitation->offers()
            ->where('availability_status', PrincipalOffer::AVAILABILITY_AVAILABLE)
            ->whereNotNull('offer_price')
            ->get();

        return DB::transaction(function () use ($offers, $reviewerName): array {
            $appliedOffers = 0;
            $updatedItems = 0;

            foreach ($offers as $offer) {
                if (! $offer->canApplyToRecap()) {
                    continue;
                }

                $updatedItems += $this->applyOfferToRecap($offer, $reviewerName);
                $appliedOffers++;
            }

            return [
                'applied_offers' => $appliedOffers,
                'updated_items' => $updatedItems,
            ];
        });
    }

    public function countUnappliedOffers(?int $periodYear = null): int
    {
        if (! Schema::hasTable('principal_offers')) {
            return 0;
        }

        $query = PrincipalOffer::query()
            ->where('availability_status', PrincipalOffer::AVAILABILITY_AVAILABLE)
            ->whereNotNull('offer_price')
            ->where(function ($q): void {
                $q->whereNull('applied_to_recap_at')
                    ->orWhereNull('applied_price')
                    ->orWhereRaw('ROUND(offer_price, 2) != ROUND(applied_price, 2)');
            });

        if ($periodYear !== null) {
            $query->where('period_year', $periodYear);
        }

        return $query->count();
    }

    /**
     * @param  iterable<int, object>  $proposalItems
     * @return array{offers: array<string, array<string, mixed>>, invitations: array<string, string>}
     */
    public function buildRecapOfferLookup(iterable $proposalItems): array
    {
        $years = [];
        $principalKeys = [];
        $medicineKeys = [];

        foreach ($proposalItems as $item) {
            $pKey = $this->normalizeKey($item->principal_name ?? null);
            $mKey = $this->normalizeKey($item->medicine_name ?? null);
            $year = (int) ($item->period_year ?? 0);

            if ($year <= 0 || $pKey === '') {
                continue;
            }

            $years[$year] = $year;
            $principalKeys[$pKey] = $pKey;
            if ($mKey !== '') {
                $medicineKeys[$mKey] = $mKey;
            }
        }

        if ($years === [] || $principalKeys === []) {
            return [
                'offers' => [],
                'invitations' => [],
            ];
        }

        $invitationsMap = [];
        $invitations = PrincipalInvitation::query()
            ->whereIn('period_year', array_values($years))
            ->whereIn('principal_key', array_values($principalKeys))
            ->get();

        foreach ($invitations as $invitation) {
            $invitationsMap[$invitation->period_year.'|'.$invitation->principal_key] = route(
                'principle-offers.invitations.show',
                $invitation
            );
        }

        $offersMap = [];
        if ($medicineKeys !== []) {
            $offers = PrincipalOffer::query()
                ->with('invitation')
                ->whereIn('period_year', array_values($years))
                ->whereIn('principal_key', array_values($principalKeys))
                ->whereIn('medicine_key', array_values($medicineKeys))
                ->get();

            foreach ($offers as $offer) {
                $compositeKey = $offer->period_year.'|'.$offer->principal_key.'|'.$offer->medicine_key;
                $offersMap[$compositeKey] = [
                    'invitation_id' => $offer->principal_invitation_id,
                    'detail_url' => route('principle-offers.invitations.show', $offer->principal_invitation_id),
                    'invitation_status' => $offer->invitation?->status,
                    'availability_status' => $offer->availability_status,
                    'availability_label' => PrincipalOffer::labelForAvailability($offer->availability_status),
                    'offer_price' => $offer->offer_price !== null ? (float) $offer->offer_price : null,
                    'packaging_unit' => $offer->packaging_unit,
                    'ppn_status' => $offer->ppn_status,
                    'ppn_label' => PrincipalOffer::labelForPpn($offer->ppn_status),
                    'principle_notes' => $offer->principle_notes,
                    'pic_name' => $offer->invitation?->pic_name,
                    'pic_phone' => $offer->invitation?->pic_phone,
                    'offer_letter_url' => $offer->invitation?->offer_letter_url,
                    'needs_apply' => $offer->needsApplyToRecap(),
                    'applied_to_recap_at' => $offer->applied_to_recap_at !== null
                        ? $offer->applied_to_recap_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB'
                        : null,
                    'applied_by' => $offer->applied_by,
                    'applied_price' => $offer->applied_price !== null ? (float) $offer->applied_price : null,
                ];
            }
        }

        return [
            'offers' => $offersMap,
            'invitations' => $invitationsMap,
        ];
    }
}
