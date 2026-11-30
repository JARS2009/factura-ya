<?php

declare(strict_types=1);

namespace App\Http\Requests\Producto;

use App\DTOs\Producto\ProductoDTO;
use App\Models\Producto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Sirve para crear y editar: al editar se ignora el propio registro en las reglas únicas. */
class SaveProductoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin() || $this->user()->isAdministrador();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'codigo' => ['nullable', 'string', 'max:30', Rule::unique('productos', 'codigo')->whereNull('deleted_at')->ignore($this->route('producto'))],
            'nombre' => ['required', 'string', 'max:200'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'unidad_medida' => ['required', Rule::in(Producto::UNIDADES_MEDIDA)],
            'tipo_afectacion_igv' => ['required', Rule::in(Producto::AFECTACIONES_IGV)],
            'precio_venta' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'impuesto_bolsa' => ['sometimes', 'boolean', Rule::when(Producto::esUnidadDeServicio((string) $this->input('unidad_medida')), ['declined'])],
            'codigo_detraccion' => ['nullable', Rule::in(array_map('strval', array_keys((array) config('facturacion.detraccion.bienes'))))],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'codigo.unique' => 'Ya existe un producto con este código.',
            'impuesto_bolsa.declined' => 'Un servicio no lleva impuesto a las bolsas.',
        ];
    }

    public function toDTO(): ProductoDTO
    {
        return ProductoDTO::from($this->validated());
    }
}
