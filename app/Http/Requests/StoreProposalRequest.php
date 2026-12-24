<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\TextNormalizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProposalRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $rawNotes = $this->input('notes');
        $rawItems = $this->input('items');
        if (! is_array($rawItems) && is_string($this->input('items_json'))) {
            $decoded = json_decode($this->input('items_json'), true);
            $rawItems = (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && array_is_list($decoded))
                ? $decoded
                : [];
        }

        $normalizedNotes = is_string($rawNotes) ? TextNormalizer::collapseWhitespace($rawNotes) : null;
        if ($normalizedNotes === '') {
            $normalizedNotes = null;
        }

        $normalizedItems = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $item) {
                if (is_array($item)) {
                    $medName = isset($item['medicine_name']) && is_string($item['medicine_name'])
                        ? TextNormalizer::collapseWhitespace($item['medicine_name'])
                        : '';
                    $sik2Code = isset($item['sik2_medicine_code']) && is_string($item['sik2_medicine_code'])
                        ? trim($item['sik2_medicine_code'])
                        : null;
                    if ($sik2Code === '') {
                        $sik2Code = null;
                    }
                    $activeIngredient = isset($item['active_ingredient']) && is_string($item['active_ingredient'])
                        ? TextNormalizer::collapseWhitespace($item['active_ingredient'])
                        : null;
                    if ($activeIngredient === '' || $activeIngredient === '-') {
                        $activeIngredient = null;
                    }
                    $principal = isset($item['principal_name']) && is_string($item['principal_name'])
                        ? TextNormalizer::normalizePrincipal($item['principal_name'])
                        : null;
                    $justification = isset($item['clinical_justification']) && is_string($item['clinical_justification'])
                        ? TextNormalizer::collapseWhitespace($item['clinical_justification'])
                        : null;
                    if ($justification === '') {
                        $justification = null;
                    }

                    $normalizedItems[] = [
                        'medicine_name' => $medName,
                        'sik2_medicine_code' => $sik2Code,
                        'active_ingredient' => $activeIngredient,
                        'principal_name' => $principal,
                        'clinical_justification' => $justification,
                    ];
                }
            }
        }

        $this->merge([
            'notes' => $normalizedNotes,
            'items' => $normalizedItems,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_name' => ['required', 'string', 'max:255'],
            'items.*.sik2_medicine_code' => ['nullable', 'string', 'max:32'],
            'items.*.active_ingredient' => ['nullable', 'string', 'max:255'],
            'items.*.principal_name' => ['nullable', 'string', 'max:255'],
            'items.*.clinical_justification' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Configure the validator instance to reject duplicate medicine names in one submission.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items');
                if (! is_array($items)) {
                    return;
                }

                /** @var array<string, int> $seen */
                $seen = [];
                foreach ($items as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $name = isset($item['medicine_name']) && is_string($item['medicine_name'])
                        ? TextNormalizer::collapseWhitespace($item['medicine_name'])
                        : '';
                    if ($name === '') {
                        continue;
                    }

                    $key = mb_strtolower($name);
                    if (isset($seen[$key])) {
                        $validator->errors()->add(
                            "items.{$index}.medicine_name",
                            "Obat \"{$name}\" sudah tercantum pada baris ".($seen[$key] + 1).'. Hapus atau ubah salah satu agar tidak duplikat.'
                        );
                    } else {
                        $seen[$key] = (int) $index;
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'notes.max' => 'Catatan tambahan pengusul maksimal 2.000 karakter.',
            'items.required' => 'Minimal 1 obat harus diusulkan.',
            'items.min' => 'Minimal 1 obat harus diusulkan.',
            'items.*.medicine_name.required' => 'Nama obat wajib diisi.',
            'items.*.active_ingredient.max' => 'Bahan aktif maksimal 255 karakter.',
            'items.*.clinical_justification.max' => 'Alasan klinis usulan maksimal 2.000 karakter.',
        ];
    }
}
