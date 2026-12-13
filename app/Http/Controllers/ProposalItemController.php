<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreProposalItemRequest;
use App\Http\Requests\UpdateProposalItemRequest;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Services\FormularySessionService;
use App\Services\MedicineSnapshotResolver;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProposalItemController extends Controller
{
    public function __construct(
        private readonly FormularySessionService $session,
        private readonly MedicineSnapshotResolver $snapshotResolver,
    ) {}

    /**
     * Add a new item to the logged-in doctor's current period proposal.
     */
    public function store(StoreProposalItemRequest $request): JsonResponse
    {
        if (! $this->session->canDoctorEdit($request)) {
            abort(403, 'Hanya dokter pada periode pengisian aktif yang dapat menambah item usulan.');
        }

        $doctorId = $this->session->doctorId($request);
        $periodYear = $this->session->periodYear($request);

        if ($doctorId === null || $periodYear === null) {
            abort(403, 'Sesi dokter tidak valid.');
        }

        $proposal = Proposal::query()
            ->where('doctor_id', $doctorId)
            ->where('period_year', $periodYear)
            ->first();

        if ($proposal === null) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum memiliki formulir usulan pada periode ini. Silakan kirim melalui Formulir Usulan.',
            ], 422);
        }

        if ($proposal->items()->count() >= 50) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 50 item obat per formulir usulan.',
            ], 422);
        }

        /** @var array{medicine_name: string, sik2_medicine_code: ?string, active_ingredient: ?string, principal_name: ?string, clinical_justification: ?string} $validated */
        $validated = $request->validated();

        if ($this->hasDuplicateInProposal($proposal->id, $validated['medicine_name'])) {
            return response()->json([
                'success' => false,
                'message' => "Obat \"{$validated['medicine_name']}\" sudah ada dalam usulan Anda pada periode ini.",
                'errors' => [
                    'medicine_name' => ["Obat \"{$validated['medicine_name']}\" sudah ada dalam usulan Anda pada periode ini."],
                ],
            ], 422);
        }

        $snapshot = $this->snapshotResolver->resolve(
            $validated['sik2_medicine_code'] ?? null,
            $validated['medicine_name']
        );

        $activeIngredient = $validated['active_ingredient'] ?? null;
        if ($activeIngredient === null || $activeIngredient === '') {
            $activeIngredient = $snapshot['default_active_ingredient'];
        }

        $item = $proposal->items()->create([
            'sik2_medicine_code' => $snapshot['sik2_medicine_code'],
            'medicine_name' => $validated['medicine_name'],
            'active_ingredient' => $activeIngredient,
            'principal_name' => $validated['principal_name'] ?? null,
            'base_price' => $snapshot['base_price'],
            'purchase_price' => $snapshot['purchase_price'],
            'clinical_justification' => $validated['clinical_justification'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'item' => $this->formatDoctorSafeItem($item),
        ], 201);
    }

    /**
     * Update an existing proposal item (Doctor: own pending item when period open; Admin: any item).
     */
    public function update(UpdateProposalItemRequest $request, ProposalItem $item): JsonResponse
    {
        $item->loadMissing('proposal');
        $isAdmin = $this->session->isAdmin($request);

        if (! $isAdmin) {
            $this->authorizeDoctorMutation($request, $item);
        }

        /** @var array{medicine_name: string, sik2_medicine_code: ?string, active_ingredient: ?string, principal_name: ?string, clinical_justification: ?string} $validated */
        $validated = $request->validated();

        if ($this->hasDuplicateInProposal($item->proposal_id, $validated['medicine_name'], $item->id)) {
            return response()->json([
                'success' => false,
                'message' => "Obat \"{$validated['medicine_name']}\" sudah ada dalam usulan yang sama.",
                'errors' => [
                    'medicine_name' => ["Obat \"{$validated['medicine_name']}\" sudah ada dalam usulan yang sama."],
                ],
            ], 422);
        }

        $medicineChanged = mb_strtolower(TextNormalizer::collapseWhitespace($item->medicine_name))
            !== mb_strtolower($validated['medicine_name'])
            || ($validated['sik2_medicine_code'] ?? null) !== $item->sik2_medicine_code;

        $updateData = [
            'medicine_name' => $validated['medicine_name'],
            'active_ingredient' => $validated['active_ingredient'] ?? null,
            'principal_name' => $validated['principal_name'] ?? null,
            'clinical_justification' => $validated['clinical_justification'] ?? null,
        ];

        if ($medicineChanged) {
            $snapshot = $this->snapshotResolver->resolve(
                $validated['sik2_medicine_code'] ?? null,
                $validated['medicine_name']
            );

            $updateData['sik2_medicine_code'] = $snapshot['sik2_medicine_code'];
            $updateData['base_price'] = $snapshot['base_price'];
            $updateData['purchase_price'] = $snapshot['purchase_price'];

            if ($updateData['active_ingredient'] === null || $updateData['active_ingredient'] === '') {
                $updateData['active_ingredient'] = $snapshot['default_active_ingredient'];
            }
        }

        $item->update($updateData);
        $fresh = $item->fresh();

        return response()->json([
            'success' => true,
            'item' => $isAdmin ? $fresh : $this->formatDoctorSafeItem($fresh),
        ]);
    }

    /**
     * Delete a proposal item (Doctor: own pending item when > 1 item remains; Admin: any item).
     */
    public function destroy(Request $request, ProposalItem $item): JsonResponse
    {
        $item->loadMissing('proposal');
        $isAdmin = $this->session->isAdmin($request);

        if (! $isAdmin) {
            $this->authorizeDoctorMutation($request, $item);
        }

        $cannotDeleteLastItem = false;
        $proposalDeleted = false;

        DB::transaction(function () use ($item, $isAdmin, &$cannotDeleteLastItem, &$proposalDeleted): void {
            $proposalId = $item->proposal_id;

            if (! $isAdmin) {
                $siblingCount = ProposalItem::query()
                    ->where('proposal_id', $proposalId)
                    ->count();

                if ($siblingCount <= 1) {
                    $cannotDeleteLastItem = true;

                    return;
                }
            }

            $item->delete();

            if ($isAdmin) {
                $remaining = ProposalItem::query()->where('proposal_id', $proposalId)->count();
                if ($remaining === 0) {
                    Proposal::query()->where('id', $proposalId)->delete();
                    $proposalDeleted = true;
                }
            }
        });

        if ($cannotDeleteLastItem) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal harus tersisa 1 obat dalam usulan Anda.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'proposal_deleted' => $proposalDeleted,
        ]);
    }

    private function authorizeDoctorMutation(Request $request, ProposalItem $item): void
    {
        if (! $this->session->canDoctorEdit($request)) {
            abort(403, 'Periode pengisian usulan sedang ditutup.');
        }

        $doctorId = $this->session->doctorId($request);
        if ($doctorId === null || (int) $item->proposal?->doctor_id !== $doctorId) {
            abort(403, 'Anda tidak berhak mengubah item usulan dokter lain.');
        }

        $sessionPeriodYear = $this->session->periodYear($request);
        if ($sessionPeriodYear === null || (int) $item->proposal?->period_year !== $sessionPeriodYear) {
            abort(403, 'Anda hanya dapat mengubah item usulan pada periode tahun aktif.');
        }

        if (($item->review_status ?? ProposalItem::STATUS_PENDING) !== ProposalItem::STATUS_PENDING) {
            abort(403, 'Item yang sudah ditelaah Tim Farmasi/KFT tidak dapat diubah atau dihapus.');
        }
    }

    private function hasDuplicateInProposal(int $proposalId, string $medicineName, ?int $excludeItemId = null): bool
    {
        $target = mb_strtolower(TextNormalizer::collapseWhitespace($medicineName));

        $query = ProposalItem::query()
            ->where('proposal_id', $proposalId)
            ->whereRaw('LOWER(TRIM(medicine_name)) = ?', [$target]);

        if ($excludeItemId !== null) {
            $query->where('id', '!=', $excludeItemId);
        }

        return $query->exists();
    }

    /**
     * Strip all price and vendor-internal columns from doctor-facing JSON responses.
     *
     * @return array<string, mixed>
     */
    private function formatDoctorSafeItem(ProposalItem $item): array
    {
        return [
            'id' => $item->id,
            'proposal_id' => $item->proposal_id,
            'medicine_name' => $item->medicine_name,
            'active_ingredient' => $item->active_ingredient,
            'principal_name' => $item->principal_name,
            'clinical_justification' => $item->clinical_justification,
            'review_status' => $item->review_status ?? ProposalItem::STATUS_PENDING,
            'review_notes' => $item->review_notes,
        ];
    }
}
