<?php

declare(strict_types=1);

namespace App\Http\Requests\Empresa;

use App\DTOs\Empresa\UpdateConfiguracionEmpresaDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateConfiguracionEmpresaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->puedeGestionarEmpresa($this->route('empresa'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Datos comerciales / empresa
            'nombre' => ['nullable', 'string', 'max:200'],
            'razon_social' => ['nullable', 'string', 'max:200'],
            'ruc' => ['nullable', 'string', 'max:20', Rule::unique('empresas', 'ruc')->ignore($this->route('empresa'))],
            'direccion' => ['nullable', 'string'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100'],
            'moneda_principal' => ['nullable', 'string', 'max:3'],
            'is_active' => ['nullable', 'boolean'],

            // Credenciales y configuración SUNAT
            'sol_usuario' => ['nullable', 'string', 'max:50'],
            'sol_clave' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'string', 'max:100'],
            'client_secret' => ['nullable', 'string', 'max:100'],
            'client_id_gre' => ['nullable', 'string', 'max:100'],
            'client_secret_gre' => ['nullable', 'string', 'max:100'],
            'certificado' => ['nullable', 'file', 'max:5120'],
            'certificado_password' => ['nullable', 'string', 'max:100'],
            'tipo_envio' => ['required', 'string', 'in:beta,produccion'],
            'fe_activo' => ['boolean'],
            'guia_activo' => ['boolean'],
            'igv' => ['nullable', 'string', 'max:10'],
            'tipo_documento_emisor' => ['nullable', 'string', 'max:5'],
        ];
    }

    public function toDTO(): UpdateConfiguracionEmpresaDTO
    {
        return UpdateConfiguracionEmpresaDTO::from($this->validated());
    }
}
