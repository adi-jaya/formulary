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
        $this->merge([
            'is_open' => $this->boolean('is_open'),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'open_month' => ['required', 'integer', 'min:1', 'max:12'],
            'is_open' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_year.required' => 'Tahun periode wajib diisi.',
            'period_year.integer' => 'Tahun periode harus berupa angka.',
            'period_year.min' => 'Tahun periode minimal 2024.',
            'period_year.max' => 'Tahun periode maksimal 2100.',
            'open_month.required' => 'Bulan pembukaan wajib dipilih.',
            'open_month.integer' => 'Bulan pembukaan tidak valid.',
            'open_month.min' => 'Bulan pembukaan harus antara Januari hingga Desember.',
            'open_month.max' => 'Bulan pembukaan harus antara Januari hingga Desember.',
            'is_open.required' => 'Status pembukaan formulir wajib ditentukan.',
            'is_open.boolean' => 'Status pembukaan formulir tidak valid.',
        ];
    }
}
