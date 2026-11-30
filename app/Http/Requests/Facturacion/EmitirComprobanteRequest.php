<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\DTOs\Facturacion\EmitirComprobanteDTO;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Serie;
use App\Services\Context\ContextService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Reglas comunes de boletas y facturas. Las que dependen de los totales calculados
 * (cuotas, detracción, boletas sobre S/ 700…) están en FacturacionService.
 */
abstract class EmitirComprobanteRequest extends FormRequest
{
    /** Método de emisión que atiende esta petición. */
    abstract public function metodoEmision(): string;

    /** Cualquier rol emite, pero solo desde una sucursal a la que tiene acceso. */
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
        $esFactura = $this->input('tipo_documento') === Comprobante::TIPO_FACTURA;
        $tipoDocumentoCliente = $this->input('cliente.tipo_documento');

        return [
            'clave_emision' => ['required', 'uuid'],
            'tipo_documento' => ['required', Rule::in([Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA])],
            'serie_id' => ['required', 'integer', Rule::exists('series', 'id')
                ->where('sucursal_id', (int) session('sucursal_activa_id'))
                ->where('tipo_documento', $esFactura ? Serie::TIPO_FACTURA : Serie::TIPO_BOLETA)
                ->where('estado', 'activo')],
            'fecha_emision' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$hoy->copy()->subDays((int) config('facturacion.dias_emision_atrasada'))->toDateString(),
                'before_or_equal:'.$hoy->toDateString(),
            ],
            'moneda' => ['required', Rule::in(['PEN', 'USD'])],
            'tipo_cambio' => ['nullable', 'required_if:moneda,USD', 'numeric', 'decimal:0,3', 'between:1,10'],

            'forma_pago' => ['required', Rule::in([Comprobante::FORMA_CONTADO, Comprobante::FORMA_CREDITO])],
            'cuotas' => ['exclude_unless:forma_pago,credito', 'required', 'array', 'max:36'],
            'cuotas.*.monto' => ['exclude_unless:forma_pago,credito', 'required', 'numeric', 'decimal:0,2', 'gt:0'],
            'cuotas.*.fecha' => ['exclude_unless:forma_pago,credito', 'required', 'date_format:Y-m-d', 'after:fecha_emision'],
            'metodo_pago_id' => ['exclude_unless:forma_pago,contado', 'required', 'integer', Rule::exists('metodos_pago', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'referencia_pago' => ['nullable', 'string', 'max:100'],

            'cliente' => ['required', 'array'],
            'cliente.tipo_documento' => ['required', Rule::in($esFactura ? [Cliente::DOC_RUC] : Cliente::TIPOS_DOCUMENTO)],
            'cliente.numero_documento' => [
                Rule::requiredIf($tipoDocumentoCliente !== Cliente::DOC_SIN_DOCUMENTO),
                'nullable',
                'string',
                ...match ($tipoDocumentoCliente) {
                    Cliente::DOC_DNI => ['digits:8'],
                    Cliente::DOC_RUC => ['digits:11'],
                    default => ['max:15', 'regex:/^[A-Za-z0-9-]*$/'],
                },
            ],
            'cliente.nombre' => [Rule::requiredIf($tipoDocumentoCliente !== Cliente::DOC_SIN_DOCUMENTO), 'nullable', 'string', 'max:200'],
            'cliente.direccion' => ['nullable', 'string', 'max:200'],

            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.producto_id' => ['nullable', 'integer', Rule::exists('productos', 'id')->whereNull('deleted_at')],
            'items.*.codigo' => ['nullable', 'string', 'max:30'],
            'items.*.descripcion' => ['required', 'string', 'max:250'],
            'items.*.unidad_medida' => ['required', Rule::in(Producto::UNIDADES_MEDIDA)],
            'items.*.cantidad' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
            'items.*.precio_unitario' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999'],
            'items.*.descuento' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'items.*.tipo_afectacion_igv' => ['required', Rule::in(Producto::AFECTACIONES_IGV)],
            'items.*.gratuito' => ['boolean'],
            'items.*.impuesto_bolsa' => ['boolean'],

            'descuento_global' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],

            'detraccion' => ['nullable', 'array'],
            'detraccion.codigo' => ['required_with:detraccion', Rule::in(array_map('strval', array_keys((array) config('facturacion.detraccion.bienes'))))],
            'detraccion.medio_pago' => ['required_with:detraccion', Rule::in(array_map('strval', array_keys((array) config('facturacion.detraccion.medios_pago'))))],
            'detraccion.cuenta' => ['required_with:detraccion', 'string', 'max:30', 'regex:/^[0-9-]+$/'],
            'detraccion.porcentaje' => ['required_with:detraccion', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],

            'observaciones' => ['nullable', 'string', 'max:250'],
            'orden_compra' => ['nullable', 'string', 'max:20'],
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

            foreach ((array) $this->input('items') as $indice => $item) {
                $cantidad = (float) $item['cantidad'];
                $importe = round($cantidad * (float) $item['precio_unitario'], 2);
                $descuento = (float) ($item['descuento'] ?? 0);
                $gratuito = filter_var($item['gratuito'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if (filter_var($item['impuesto_bolsa'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    if (Producto::esUnidadDeServicio((string) $item['unidad_medida'])) {
                        $validator->errors()->add("items.{$indice}.impuesto_bolsa", 'Un servicio no lleva impuesto a las bolsas.');
                    } elseif (floor($cantidad) !== $cantidad) {
                        $validator->errors()->add("items.{$indice}.cantidad", 'Las bolsas se cuentan por unidades enteras.');
                    }
                }

                if ($gratuito && $descuento > 0) {
                    $validator->errors()->add("items.{$indice}.descuento", 'Un ítem gratuito no lleva descuento.');
                } elseif ($descuento > 0 && $descuento >= $importe) {
                    $validator->errors()->add("items.{$indice}.descuento", 'El descuento debe ser menor que el importe del ítem. Si no se cobra, márcalo como gratuito.');
                }
            }

            $metodo = $this->input('forma_pago') === Comprobante::FORMA_CONTADO
                ? MetodoPago::query()->find($this->integer('metodo_pago_id'))
                : null;

            if ($metodo?->requiere_referencia && ! $this->filled('referencia_pago')) {
                $validator->errors()->add('referencia_pago', "{$metodo->nombre} requiere el número de operación.");
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'serie_id.required' => 'Elige una serie. Si no hay, créala en la sucursal.',
            'serie_id.exists' => 'La serie no está activa en esta sucursal o es de otro tipo de comprobante.',
            'fecha_emision.after_or_equal' => 'SUNAT solo admite fechar el comprobante hasta '.config('facturacion.dias_emision_atrasada').' días atrás.',
            'fecha_emision.before_or_equal' => 'La fecha de emisión no puede ser futura.',
            'tipo_cambio.required_if' => 'Indica el tipo de cambio para emitir en dólares.',
            'cliente.tipo_documento.in' => 'La factura solo se emite a un cliente con RUC.',
            'cuotas.required' => 'Agrega al menos una cuota.',
            'cuotas.*.fecha.after' => 'Cada cuota debe vencer después de la fecha de emisión.',
            'metodo_pago_id.required' => 'Elige el método de pago.',
            'items.required' => 'Agrega al menos un ítem.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'cliente.numero_documento' => 'número de documento',
            'cliente.nombre' => 'nombre o razón social',
            'items.*.descripcion' => 'descripción',
            'items.*.cantidad' => 'cantidad',
            'items.*.precio_unitario' => 'precio unitario',
            'detraccion.cuenta' => 'cuenta de detracciones',
            'detraccion.porcentaje' => 'porcentaje de detracción',
        ];
    }

    public function toDTO(): EmitirComprobanteDTO
    {
        return EmitirComprobanteDTO::from($this->validated());
    }
}
