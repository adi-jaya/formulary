<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\PhoneNormalizer;
use App\Support\TextNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SavePrincipalContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $picName = TextNormalizer::collapseWhitespace($this->input('pic_name'));
        $picPhone = trim((string) $this->input('pic_phone', ''));

        $this->merge([
            'principal_name' => TextNormalizer::collapseWhitespace($this->input('principal_name')),
            'pic_name' => $picName !== '' ? $picName : null,
            'pic_phone' => $picPhone !== '' ? $picPhone : null,
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'period_year' => ['nullable', 'integer', 'min:2024', 'max:2100'],
            'principal_name' => ['required', 'string', 'max:255'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'pic_phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $phone = $this->input('pic_phone');
            if ($phone !== null && $phone !== '' && ! PhoneNormalizer::isValidWhatsappNumber((string) $phone)) {
                $validator->errors()->add(
                    'pic_phone',
                    'Nomor WhatsApp tidak valid. Gunakan format 08xxx atau 628xxx (10–15 digit).'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'principal_name.required' => 'Nama Principle wajib diisi.',
            'pic_name.max' => 'Nama PIC maksimal 120 karakter.',
            'pic_phone.max' => 'Nomor WhatsApp PIC maksimal 32 karakter.',
        ];
    }
}
