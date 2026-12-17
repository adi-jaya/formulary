<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ProposalItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePrinciplePeriodSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $startsAt = $this->input('principle_open_starts_at');
        $endsAt = $this->input('principle_open_ends_at');
        $allowedStatuses = $this->input('principle_allowed_statuses');

        $normalizedStatuses = null;
        if (is_array($allowedStatuses)) {
            $filtered = array_values(array_filter(
                array_map(static fn ($v): string => trim((string) $v), $allowedStatuses),
                static fn (string $v): bool => $v !== ''
            ));
            $normalizedStatuses = $filtered !== [] ? $filtered : null;
        }

        $this->merge([
            'principle_open_starts_at' => is_string($startsAt) ? (trim($startsAt) !== '' ? trim($startsAt) : null) : $startsAt,
            'principle_open_ends_at' => is_string($endsAt) ? (trim($endsAt) !== '' ? trim($endsAt) : null) : $endsAt,
            'is_principle_open' => $this->boolean('is_principle_open'),
            'principle_allowed_statuses' => $normalizedStatuses,
            'principle_show_base_price' => $this->boolean('principle_show_base_price'),
            'principle_show_apol_price' => $this->boolean('principle_show_apol_price'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $periodYear = is_numeric($this->input('period_year')) ? (int) $this->input('period_year') : null;
        $minStartDate = $periodYear !== null ? sprintf('%04d-01-01', $periodYear - 1) : '2023-01-01';
        $maxEndDate = $periodYear !== null ? sprintf('%04d-12-31', $periodYear) : '2100-12-31';

        return [
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'principle_open_starts_at' => ['required', 'date_format:Y-m-d', "after_or_equal:{$minStartDate}", "before_or_equal:{$maxEndDate}"],
            'principle_open_ends_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:principle_open_starts_at', "before_or_equal:{$maxEndDate}"],
            'is_principle_open' => ['required', 'boolean'],
            'principle_allowed_statuses' => ['nullable', 'array'],
            'principle_allowed_statuses.*' => ['string', Rule::in(ProposalItem::STATUSES)],
            'principle_show_base_price' => ['required', 'boolean'],
            'principle_show_apol_price' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_year.required' => 'Tahun formularium wajib diisi.',
            'period_year.integer' => 'Tahun formularium harus berupa angka.',
            'period_year.min' => 'Tahun formularium minimal 2024.',
            'period_year.max' => 'Tahun formularium maksimal 2100.',
            'principle_open_starts_at.required' => 'Tanggal mulai portal Principle wajib diisi.',
            'principle_open_starts_at.date_format' => 'Format tanggal mulai portal Principle tidak valid.',
            'principle_open_starts_at.after_or_equal' => 'Tanggal mulai portal Principle paling awal 1 Januari tahun sebelumnya.',
            'principle_open_starts_at.before_or_equal' => 'Tanggal mulai portal Principle tidak boleh melewati akhir tahun formularium.',
            'principle_open_ends_at.required' => 'Tanggal selesai portal Principle wajib diisi.',
            'principle_open_ends_at.date_format' => 'Format tanggal selesai portal Principle tidak valid.',
            'principle_open_ends_at.after_or_equal' => 'Tanggal selesai portal Principle harus sama dengan atau setelah tanggal mulai.',
            'principle_open_ends_at.before_or_equal' => 'Tanggal selesai portal Principle tidak boleh melewati 31 Desember tahun formularium.',
            'is_principle_open.required' => 'Status pembukaan portal Principle wajib ditentukan.',
            'principle_allowed_statuses.*.in' => 'Cakupan status obat tidak valid.',
        ];
    }
}
