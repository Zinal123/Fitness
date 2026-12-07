<?php

namespace App\Http\Requests;

use App\Models\KycDetail;
use App\Services\KycDetailsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The sign-up details form on the approval page. A file or signature already saved need not be sent again. */
class KycDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $saved = $this->user()->kycDetail;

        return [
            'id_type' => ['required', Rule::in(array_keys(KycDetail::ID_TYPES))],
            'id_proof' => [$saved?->id_proof_path ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'photo' => [$saved?->photo_path ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'signature' => [
                $saved?->signature_path ? 'nullable' : 'required',
                'string',
                fn ($attribute, $value, $fail) => $value === null || $value === '' || KycDetailsService::isValidSignature($value) || $fail('The signature is not a valid picture. Please sign again.'),
            ],
            'emergency_contact_name' => ['required', 'string', 'max:100'],
            'emergency_contact_phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'marital_status' => ['required', Rule::in(array_keys(KycDetail::MARITAL))],
            'biometric_consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_proof.required' => 'Upload a photo or PDF of your ID proof.',
            'photo.required' => 'Add your photo.',
            'signature.required' => 'Please sign in the box.',
            'emergency_contact_phone.regex' => 'Enter a valid phone number.',
            'biometric_consent.accepted' => 'Please agree to biometric check-in to continue.',
        ];
    }
}
