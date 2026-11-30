<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\DTOs\Facturacion\EmitirNotaDTO;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Producto;
use App\Services\Context\ContextService;
use App\Services\Facturacion\NotaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Reglas de las notas. Las que dependen del comprobante afectado están en NotaService. */
abstract class EmitirNotaRequest extends FormRequest
{
    abstract public function metodoEmision(): string;

    public function authorize(ContextService $context): bool
    {
        return $context
            ->getSucursalesDisponibles($this->user(), (int) session('empresa_activa_id'))
            ->contains('id', (int) session('sucursal_activa_id'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $hoy = now()->startOfDay();
        $esCredito = $this->input('tipo_documento') === Comprobante::TIPO_NOTA_CREDITO;
        // En los motivos que devuelven todo, los ítems salen del comprobante.
        $copiaTodo = $esCredito && in_array($this->input('motivo_codigo'), [...NotaService::MOTIVOS_TOTALES, NotaService::MOTIVO_CUOTAS], true);
        $item = fn (array $reglas): array => $copiaTodo ? ['exclude'] : $reglas;

        return [
            'clave_emision' => ['required', 'uuid'],
            'tipo_documento' => ['required', Rule::in([Comprobante::TIPO_NOTA_CREDITO, Comprobante::TIPO_NOTA_DEBITO])],
            'comprobante_id' => ['required', 'integer', Rule::exists('comprobantes', 'id')->where('sucursal_id', (int) session('sucursal_activa_id'))],
            'serie_id' => ['required', 'integer', Rule::exists('series', 'id')
                ->where('sucursal_id', (int) session('sucursal_activa_id'))
                ->where('estado', 'activo')],
            'fecha_emision' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$hoy->copy()->subDays((int) config('facturacion.dias_emision_atrasada'))->toDateString(),
                'before_or_equal:'.$hoy->toDateString(),
            ],
            'motivo_codigo' => ['required', 'string', 'size:2'],
            'motivo_descripcion' => ['required', 'string', 'min:3', 'max:250'],

            'items' => $item(['required', 'array', 'min:1', 'max:200']),
            'items.*.producto_id' => $item(['nullable', 'integer', Rule::exists('productos', 'id')]),
            'items.*.codigo' => $item(['nullable', 'string', 'max:30']),
            'items.*.descripcion' => $item(['required', 'string', 'max:250']),
            'items.*.unidad_medida' => $item(['required', Rule::in(Producto::UNIDADES_MEDIDA)]),
            'items.*.cantidad' => $item(['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999']),
            'items.*.precio_unitario' => $item(['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999']),
            'items.*.descuento' => $item(['nullable', 'numeric', 'decimal:0,2', 'min:0']),
            'items.*.tipo_afectacion_igv' => $item(['required', Rule::in(Producto::AFECTACIONES_IGV)]),
            'items.*.gratuito' => $item(['boolean']),
            'items.*.impuesto_bolsa' => $item(['boolean']),

            'cuotas' => ['exclude_unless:motivo_codigo,'.NotaService::MOTIVO_CUOTAS, 'array', 'max:36'],
            'cuotas.*.monto' => ['exclude_unless:motivo_codigo,'.NotaService::MOTIVO_CUOTAS, 'required', 'numeric', 'decimal:0,2', 'gt:0'],
            'cuotas.*.fecha' => ['exclude_unless:motivo_codigo,'.NotaService::MOTIVO_CUOTAS, 'required', 'date_format:Y-m-d', 'after:fecha_emision'],

            'observaciones' => ['nullable', 'string', 'max:250'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $metodoDeLaEmpresa = ConfiguracionEmpresa::query()
                ->where('empresa_id', (int) session('empresa_activa_id'))
                ->value('metodo_emision') ?? ConfiguracionEmpresa::METODO_CERTIFICADO;

            if ($metodoDeLaEmpresa !== $this->metodoEmision()) {
                $validator->errors()->add('emision', 'La empresa cambió su método de emisión. Recarga la página.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ((array) $this->input('items') as $indice => $linea) {
                $cantidad = (float) ($linea['cantidad'] ?? 0);
                $descuento = (float) ($linea['descuento'] ?? 0);

                if (filter_var($linea['impuesto_bolsa'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    if (Producto::esUnidadDeServicio((string) ($linea['unidad_medida'] ?? ''))) {
                        $validator->errors()->add("items.{$indice}.impuesto_bolsa", 'Un servicio no lleva impuesto a las bolsas.');
                    } elseif (floor($cantidad) !== $cantidad) {
                        $validator->errors()->add("items.{$indice}.cantidad", 'Las bolsas se cuentan por unidades enteras.');
                    }
                }

                if ($descuento > 0 && $descuento >= round($cantidad * (float) ($linea['precio_unitario'] ?? 0), 2)) {
                    $validator->errors()->add("items.{$indice}.descuento", 'El descuento debe ser menor que el importe del ítem.');
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'comprobante_id.required' => 'Elige la boleta o factura que se modifica.',
            'serie_id.required' => 'Elige una serie de notas. Si no hay, créala en la sucursal.',
            'items.required' => 'Agrega al menos un ítem.',
            'cuotas.*.fecha.after' => 'Cada cuota debe vencer después de la fecha de emisión.',
            'fecha_emision.after_or_equal' => 'SUNAT solo admite fechar la nota hasta '.config('facturacion.dias_emision_atrasada').' días atrás.',
        ];
    }

    public function toDTO(): EmitirNotaDTO
    {
        return EmitirNotaDTO::from($this->validated());
    }
}
