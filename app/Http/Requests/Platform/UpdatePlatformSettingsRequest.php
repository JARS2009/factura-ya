<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Models\PlatformSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlatformSettingsRequest extends FormRequest
{
    /** Solo el panel central, que tiene sus propios usuarios. */
    public function authorize(): bool
    {
        return $this->user() !== null && ! tenancy()->initialized;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            // El token de cuenta; los de cada empresa (sk_test_ / sk_live_) los obtiene el sistema.
            PlatformSetting::FACTURALO_TOKEN => ['nullable', 'string', 'max:255', 'starts_with:user_sk_'],
            PlatformSetting::APIPERU_TOKEN => ['nullable', 'string', 'max:255'],
            PlatformSetting::WHATSAPP_TOKEN => ['nullable', 'string', 'max:255', 'starts_with:wa_'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            PlatformSetting::FACTURALO_TOKEN.'.starts_with' => 'Usa el token de la cuenta de Facturalo: empieza con user_sk_.',
            PlatformSetting::WHATSAPP_TOKEN.'.starts_with' => 'Usa la clave de la API del servicio de WhatsApp: empieza con wa_.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            PlatformSetting::FACTURALO_TOKEN => 'token de Facturalo',
            PlatformSetting::APIPERU_TOKEN => 'token de ApiPeru',
            PlatformSetting::WHATSAPP_TOKEN => 'clave de WhatsApp',
        ];
    }
}
