<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\PrincipalOffer;
use App\Support\PhoneNormalizer;
use App\Support\TextNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubmitPrincipalOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $picName = TextNormalizer::collapseWhitespace($this->input('pic_name'));
        $picPhone = trim((string) $this->input('pic_phone', ''));
        $offerLetterUrl = trim((string) $this->input('offer_letter_url', ''));

        $items = $this->input('items');
        $normalizedItems = [];

        if (is_array($items)) {
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $availability = isset($item['availability_status']) ? trim((string) $item['availability_status']) : '';
                $offerPrice = $item['offer_price'] ?? null;
                $packagingUnit = TextNormalizer::collapseWhitespace($item['packaging_unit'] ?? null);
                $ppnStatus = isset($item['ppn_status']) ? trim((string) $item['ppn_status']) : '';
                $principleNotes = TextNormalizer::collapseWhitespace($item['principle_notes'] ?? null);

                $normalizedItems[] = [
                    'medicine_name' => TextNormalizer::collapseWhitespace($item['medicine_name'] ?? null),
                    'availability_status' => $availability !== '' ? $availability : null,
                    'offer_price' => ($offerPrice === '' || $offerPrice === null) ? null : $offerPrice,
                    'packaging_unit' => $packagingUnit !== '' ? $packagingUnit : null,
                    'ppn_status' => $ppnStatus !== '' ? $ppnStatus : null,
                    'principle_notes' => $principleNotes !== '' ? $principleNotes : null,
                ];
            }
        }

        $this->merge([
            'pic_name' => $picName !== '' ? $picName : null,
            'pic_phone' => $picPhone !== '' ? $picPhone : null,
            'offer_letter_url' => $offerLetterUrl !== '' ? $offerLetterUrl : null,
            'items' => $normalizedItems,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $isFinalize = $this->input('action') === 'finalize';

        return [
            'action' => ['required', 'string', Rule::in(['draft', 'finalize'])],
            'pic_name' => $isFinalize ? ['required', 'string', 'max:120'] : ['nullable', 'string', 'max:120'],
            'pic_phone' => $isFinalize ? ['required', 'string', 'max:32'] : ['nullable', 'string', 'max:32'],
            'offer_letter_url' => ['nullable', 'url:http,https', 'max:2048'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_name' => ['required', 'string', 'max:255'],
            'items.*.availability_status' => ['nullable', 'string', Rule::in(PrincipalOffer::AVAILABILITY_STATUSES)],
            'items.*.offer_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.packaging_unit' => ['nullable', 'string', 'max:100'],
            'items.*.ppn_status' => ['nullable', 'string', Rule::in(PrincipalOffer::PPN_STATUSES)],
            'items.*.principle_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $phone = $this->input('pic_phone');
            if ($phone !== null && $phone !== '' && ! PhoneNormalizer::isValidWhatsappNumber((string) $phone)) {
                $validator->errors()->add(
                    'pic_phone',
                    'Nomor WhatsApp PIC tidak valid. Gunakan format 08xxx atau 628xxx (10–15 digit).'
                );
            }

            if ($this->input('action') !== 'finalize') {
                return;
            }

            $items = $this->input('items', []);
            if (! is_array($items)) {
                return;
            }

            foreach ($items as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $name = (string) ($item['medicine_name'] ?? 'Obat #'.($index + 1));
                $availability = $item['availability_status'] ?? null;

                if ($availability === null || $availability === '') {
                    $validator->errors()->add(
                        "items.{$index}.availability_status",
                        "Obat {$name}: pilih status ketersediaan terlebih dahulu sebelum finalisasi."
                    );

                    continue;
                }

                if ($availability === PrincipalOffer::AVAILABILITY_AVAILABLE) {
                    $price = $item['offer_price'] ?? null;
                    if ($price === null || $price === '' || (float) $price <= 0) {
                        $validator->errors()->add(
                            "items.{$index}.offer_price",
                            "Obat {$name}: Harga Penawaran wajib diisi (> 0) untuk obat yang tersedia."
                        );
                    }
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pic_name.required' => 'Nama PIC / Sales wajib diisi sebelum finalisasi.',
            'pic_phone.required' => 'Nomor WhatsApp PIC wajib diisi sebelum finalisasi.',
            'offer_letter_url.url' => 'Tautan surat penawaran harus berupa URL http:// atau https:// yang valid.',
            'items.required' => 'Daftar obat tidak boleh kosong.',
            'items.*.offer_price.numeric' => 'Harga penawaran harus berupa angka.',
            'items.*.offer_price.min' => 'Harga penawaran tidak boleh negatif.',
        ];
    }
}
