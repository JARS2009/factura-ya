<?php

declare(strict_types=1);

namespace App\Http\Requests\Empresa;

use App\DTOs\Empresa\UpdateConfiguracionEmpresaDTO;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Models\GuiaRemision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'cuenta_detraccion' => ['nullable', 'string', 'max:30', 'regex:/^[0-9-]+$/'],
            'metodo_emision' => ['sometimes', Rule::in([ConfiguracionEmpresa::METODO_CERTIFICADO, ConfiguracionEmpresa::METODO_PSE])],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $configuracion = $this->configuracionActual();
            $metodoActual = $configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO;

            if ($this->metodoResultante() !== $metodoActual && $this->tienePendientes()) {
                $validator->errors()->add('metodo_emision', 'Hay comprobantes o guías pendientes de envío: resuélvelos antes de cambiar de método.');
            }

            if ($this->metodoResultante() === ConfiguracionEmpresa::METODO_PSE) {
                if (! $configuracion?->facturalo_empresa_id) {
                    $validator->errors()->add('metodo_emision', 'Primero registra la empresa en Facturalo.');
                } elseif ($this->input('tipo_envio') === 'produccion' && ! $configuracion->pseVigente()) {
                    $validator->errors()->add('tipo_envio', 'Para producción, el Alta PSE debe estar vigente y haber llegado a su fecha de inicio.');
                }
            } elseif ($configuracion?->usaPse() && ! $configuracion->certificado_path && ! $this->hasFile('certificado')) {
                $validator->errors()->add('certificado', 'Sube el certificado digital para volver a emitir con certificado propio.');
            }
        }];
    }

    /** Método que quedará guardado: el enviado o, si no viene, el actual. */
    public function metodoResultante(): string
    {
        return $this->input('metodo_emision')
            ?? $this->configuracionActual()->metodo_emision
            ?? ConfiguracionEmpresa::METODO_CERTIFICADO;
    }

    private function tienePendientes(): bool
    {
        $empresa = $this->route('empresa');

        return $empresa instanceof Empresa
            && (Comprobante::query()->where('empresa_id', $empresa->id)->pendientes()->exists()
                || GuiaRemision::query()->where('empresa_id', $empresa->id)->where('estado', Comprobante::ESTADO_PENDIENTE)->exists());
    }

    private function configuracionActual(): ?ConfiguracionEmpresa
    {
        $empresa = $this->route('empresa');

        return $empresa instanceof Empresa
            ? ConfiguracionEmpresa::query()->where('empresa_id', $empresa->id)->first()
            : null;
    }

    public function toDTO(): UpdateConfiguracionEmpresaDTO
    {
        return UpdateConfiguracionEmpresaDTO::from($this->validated());
    }
}
