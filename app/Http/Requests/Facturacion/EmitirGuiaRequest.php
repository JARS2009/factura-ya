<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\DTOs\Facturacion\EmitirGuiaDTO;
use App\Models\ConfiguracionEmpresa;
use App\Models\Producto;
use App\Models\Serie;
use App\Services\Context\ContextService;
use App\Services\Facturacion\GuiaRemisionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Guía de remisión de remitente. Cualquier rol la emite desde su sucursal. */
abstract class EmitirGuiaRequest extends FormRequest
{
    abstract public function metodoEmision(): string;

    public function authorize(ContextService $context): bool
    {
        return $context
            ->getSucursalesDisponibles($this->user(), (int) session('empresa_activa_id'))
            ->contains('id', (int) session('sucursal_activa_id'));
    }

    /** SUNAT quiere la placa y la licencia sin guiones ni espacios. */
    protected function prepareForValidation(): void
    {
        $limpiar = static fn (mixed $valor): mixed => is_string($valor) ? mb_strtoupper((string) preg_replace('/[\s-]+/', '', $valor)) : $valor;

        if ($this->has('vehiculo_placa')) {
            $this->merge(['vehiculo_placa' => $limpiar($this->input('vehiculo_placa'))]);
        }

        if (is_array($this->input('conductor'))) {
            $this->merge(['conductor' => ['licencia' => $limpiar($this->input('conductor.licencia'))] + $this->input('conductor')]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $hoy = now()->toDateString();
        $motivo = (string) $this->input('motivo_traslado');
        $publico = $this->input('modalidad') === '01';
        $conVehiculo = $this->input('modalidad') === '02' && ! $this->boolean('vehiculo_m1l');
        $conTercero = in_array($motivo, ['02', '03', '07'], true);
        $destinatarioPropio = in_array($motivo, GuiaRemisionService::DESTINATARIO_PROPIO, true);
        $si = static fn (bool $aplica, array $reglas): array => $aplica ? $reglas : ['exclude'];

        $reglas = [
            'clave_emision' => ['required', 'uuid'],
            'serie_id' => ['required', 'integer', Rule::exists('series', 'id')
                ->where('sucursal_id', (int) session('sucursal_activa_id'))
                ->where('tipo_documento', Serie::TIPO_GUIA_REMISION)
                ->where('estado', 'activo')],
            'comprobante_id' => ['nullable', 'integer'],
            'motivo_traslado' => ['required', Rule::in(array_map(
                static fn (int|string $codigo): string => str_pad((string) $codigo, 2, '0', STR_PAD_LEFT),
                array_keys((array) config('facturacion.guias.motivos')),
            ))],
            'descripcion_motivo' => $si($motivo === '13', ['required', 'string', 'max:100']),
            'modalidad' => ['required', Rule::in(['01', '02'])],
            'fecha_traslado' => ['required', 'date_format:Y-m-d', "after_or_equal:{$hoy}"],
            'fecha_entrega' => $si($publico, ['required', 'date_format:Y-m-d', "after_or_equal:{$hoy}"]),
            'peso_total' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'numero_bultos' => ['nullable', 'integer', 'min:1', 'max:999999'],

            'destinatario' => $si(! $destinatarioPropio, ['required', 'array']),
            'destinatario.tipo_documento' => $si(! $destinatarioPropio, ['required', Rule::in(['1', '4', '6', '7'])]),
            'destinatario.numero_documento' => $si(! $destinatarioPropio, ['required', 'string', 'max:15', 'regex:/^[A-Za-z0-9-]+$/']),
            'destinatario.nombre' => $si(! $destinatarioPropio, ['required', 'string', 'max:200']),

            'tercero' => $si($conTercero, ['required', 'array']),
            'tercero.tipo_documento' => $si($conTercero, ['required', Rule::in(['1', '6'])]),
            'tercero.numero_documento' => $si($conTercero, ['required', 'string', 'max:11', 'regex:/^\d+$/']),
            'tercero.nombre' => $si($conTercero, ['required', 'string', 'max:200']),

            'transportista' => $si($publico, ['required', 'array']),
            'transportista.numero_documento' => $si($publico, ['required', 'digits:11']),
            'transportista.nombre' => $si($publico, ['required', 'string', 'max:200']),
            'transportista.numero_mtc' => $si($publico, ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/']),

            'vehiculo_m1l' => ['boolean'],
            'vehiculo_placa' => $si($conVehiculo, ['required', 'regex:/^[A-Z0-9]{6,8}$/']),
            'conductor' => $si($conVehiculo, ['required', 'array']),
            'conductor.tipo_documento' => $si($conVehiculo, ['required', Rule::in(['1', '4', '7'])]),
            'conductor.numero_documento' => $si($conVehiculo, ['required', 'string', 'max:15', 'regex:/^[A-Za-z0-9]+$/']),
            'conductor.nombres' => $si($conVehiculo, ['required', 'string', 'max:100']),
            'conductor.apellidos' => $si($conVehiculo, ['required', 'string', 'max:100']),
            'conductor.licencia' => $si($conVehiculo, ['required', 'regex:/^[A-Z0-9]{9,10}$/']),

            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.codigo' => ['nullable', 'string', 'max:30'],
            'items.*.descripcion' => ['required', 'string', 'max:250'],
            // Una guía ampara el traslado de bienes: los servicios no van en ella.
            'items.*.unidad_medida' => ['required', Rule::in(array_diff(Producto::UNIDADES_MEDIDA, Producto::UNIDADES_SERVICIO))],
            'items.*.cantidad' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],

            'observaciones' => ['nullable', 'string', 'max:250'],
        ];

        foreach (['partida', 'llegada'] as $punto) {
            $reglas[$punto] = ['required', 'array'];
            $reglas["{$punto}.ubigeo"] = ['required', 'digits:6'];
            $reglas["{$punto}.direccion"] = ['required', 'string', 'max:150'];
            // Entre establecimientos propios SUNAT pide el código de cada local.
            $reglas["{$punto}.cod_local"] = $si($motivo === '04', ['required', 'digits:4']);
        }

        return $reglas;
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
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'serie_id.required' => 'Elige una serie de guías. Si no hay, créala en la sucursal (T001).',
            'vehiculo_placa.regex' => 'La placa tiene de 6 a 8 letras y números.',
            'conductor.licencia.regex' => 'La licencia tiene 9 o 10 letras y números.',
            'items.required' => 'Agrega al menos un bien a trasladar.',
            'fecha_traslado.after_or_equal' => 'La fecha de traslado no puede ser anterior a hoy.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'partida.ubigeo' => 'ubigeo de partida',
            'partida.direccion' => 'dirección de partida',
            'llegada.ubigeo' => 'ubigeo de llegada',
            'llegada.direccion' => 'dirección de llegada',
            'peso_total' => 'peso total',
        ];
    }

    public function toDTO(): EmitirGuiaDTO
    {
        return EmitirGuiaDTO::from($this->validated());
    }
}
