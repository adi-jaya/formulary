<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFormularyPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $openStartsAt = $this->input('open_starts_at');
        $openEndsAt = $this->input('open_ends_at');

        $this->merge([
            'open_starts_at' => is_string($openStartsAt) ? trim($openStartsAt) : $openStartsAt,
            'open_ends_at' => is_string($openEndsAt) ? trim($openEndsAt) : $openEndsAt,
            'is_open' => $this->boolean('is_open'),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $periodYear = is_numeric($this->input('period_year')) ? (int) $this->input('period_year') : null;
        $minStartDate = $periodYear !== null ? sprintf('%04d-01-01', $periodYear - 1) : '2023-01-01';
        $maxEndDate = $periodYear !== null ? sprintf('%04d-12-31', $periodYear) : '2100-12-31';

        return [
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'open_starts_at' => ['required', 'date_format:Y-m-d', "after_or_equal:{$minStartDate}", "before_or_equal:{$maxEndDate}"],
            'open_ends_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:open_starts_at', "before_or_equal:{$maxEndDate}"],
            'is_open' => ['required', 'boolean'],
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
            'open_starts_at.required' => 'Tanggal mulai pembukaan wajib diisi.',
            'open_starts_at.date_format' => 'Format tanggal mulai pembukaan tidak valid.',
            'open_starts_at.after_or_equal' => 'Tanggal mulai pembukaan paling awal 1 Januari tahun sebelumnya.',
            'open_starts_at.before_or_equal' => 'Tanggal mulai pembukaan tidak boleh melewati akhir tahun formularium.',
            'open_ends_at.required' => 'Tanggal selesai pembukaan wajib diisi.',
            'open_ends_at.date_format' => 'Format tanggal selesai pembukaan tidak valid.',
            'open_ends_at.after_or_equal' => 'Tanggal selesai pembukaan harus sama dengan atau setelah tanggal mulai.',
            'open_ends_at.before_or_equal' => 'Tanggal selesai pembukaan tidak boleh melewati 31 Desember tahun formularium.',
            'is_open.required' => 'Status pembukaan formulir wajib ditentukan.',
            'is_open.boolean' => 'Status pembukaan formulir tidak valid.',
        ];
    }
}
