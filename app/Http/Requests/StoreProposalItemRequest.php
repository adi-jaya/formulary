<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\TextNormalizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProposalItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawMedicine = $this->input('medicine_name');
        $rawSik2Code = $this->input('sik2_medicine_code');
        $rawIngredient = $this->input('active_ingredient');
        $rawPrincipal = $this->input('principal_name');
        $rawJustification = $this->input('clinical_justification');

        $sik2Code = is_string($rawSik2Code) ? trim($rawSik2Code) : null;
        if ($sik2Code === '') {
            $sik2Code = null;
        }

        $activeIngredient = is_string($rawIngredient) ? TextNormalizer::collapseWhitespace($rawIngredient) : null;
        if ($activeIngredient === '' || $activeIngredient === '-') {
            $activeIngredient = null;
        }

        $justification = is_string($rawJustification) ? TextNormalizer::collapseWhitespace($rawJustification) : null;
        if ($justification === '') {
            $justification = null;
        }

        $this->merge([
            'medicine_name' => is_string($rawMedicine) ? TextNormalizer::collapseWhitespace($rawMedicine) : '',
            'sik2_medicine_code' => $sik2Code,
            'active_ingredient' => $activeIngredient,
            'principal_name' => is_string($rawPrincipal) ? TextNormalizer::normalizePrincipal($rawPrincipal) : null,
            'clinical_justification' => $justification,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'medicine_name' => ['required', 'string', 'max:255'],
            'sik2_medicine_code' => ['nullable', 'string', 'max:32'],
            'active_ingredient' => ['nullable', 'string', 'max:255'],
            'principal_name' => ['nullable', 'string', 'max:255'],
            'clinical_justification' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'medicine_name.required' => 'Nama obat wajib diisi.',
            'medicine_name.max' => 'Nama obat maksimal 255 karakter.',
            'active_ingredient.max' => 'Bahan aktif maksimal 255 karakter.',
            'clinical_justification.max' => 'Alasan klinis maksimal 2.000 karakter.',
        ];
    }
}
