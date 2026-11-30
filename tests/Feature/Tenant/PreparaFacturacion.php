<?php

namespace Tests\Feature\Tenant;

use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Models\MetodoPago;
use App\Models\Serie;
use App\Models\Sucursal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Empresa lista para emitir, con series, y el cuerpo de una emisión válida. */
trait PreparaFacturacion
{
    protected Sucursal $sucursal;

    protected Serie $serieBoleta;

    protected Serie $serieFactura;

    /** @param array<string, mixed> $configuracion */
    protected function prepararEmisor(array $configuracion = []): void
    {
        $this->sucursal = Sucursal::factory()->create([
            'empresa_id' => Empresa::factory()->create(['ruc' => '20123456789']),
            'es_principal' => true,
            'direccion' => 'JR. LIMA 100',
            'departamento' => 'SAN MARTIN',
            'provincia' => 'SAN MARTIN',
            'distrito' => 'TARAPOTO',
            'ubigeo' => '220901',
        ]);

        ConfiguracionEmpresa::query()->create($configuracion + ['empresa_id' => $this->sucursal->empresa_id]);

        $this->serieBoleta = $this->serie(Serie::TIPO_BOLETA, 'B001');
        $this->serieFactura = $this->serie(Serie::TIPO_FACTURA, 'F001');
    }

    protected function serie(string $tipo, string $codigo, ?Sucursal $sucursal = null): Serie
    {
        return Serie::query()->create([
            'sucursal_id' => ($sucursal ?? $this->sucursal)->id,
            'tipo_documento' => $tipo,
            'codigo_serie' => $codigo,
            'numero_actual' => 1,
            'estado' => 'activo',
        ]);
    }

    /** Certificado autofirmado: firma de verdad, pero no sirve fuera de las pruebas. */
    protected function certificadoDePrueba(): string
    {
        Storage::fake('local');

        $llave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $solicitud = openssl_csr_new(['commonName' => '20123456789'], $llave);
        $certificado = openssl_csr_sign($solicitud, null, $llave, 1);
        openssl_x509_export($certificado, $certificadoPem);
        openssl_pkey_export($llave, $llavePem);

        Storage::disk('local')->put('certificados/prueba.pem', $llavePem.$certificadoPem);

        return 'certificados/prueba.pem';
    }

    /**
     * @param  array<string, mixed>  $cambios  Reemplazan claves completas.
     * @return array<string, mixed>
     */
    protected function boleta(array $cambios = []): array
    {
        return array_replace([
            'clave_emision' => (string) Str::uuid(),
            'tipo_documento' => '03',
            'serie_id' => $this->serieBoleta->id,
            'fecha_emision' => now()->toDateString(),
            'moneda' => 'PEN',
            'forma_pago' => 'contado',
            'metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'),
            'cliente' => ['tipo_documento' => '0', 'numero_documento' => null, 'nombre' => null, 'direccion' => null],
            'items' => [$this->item()],
        ], $cambios);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function factura(array $cambios = []): array
    {
        return $this->boleta($cambios + [
            'tipo_documento' => '01',
            'serie_id' => $this->serieFactura->id,
            'cliente' => ['tipo_documento' => '6', 'numero_documento' => '20601030013', 'nombre' => 'CLIENTE SAC', 'direccion' => 'AV. PERU 1'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function item(array $cambios = []): array
    {
        return $cambios + [
            'descripcion' => 'Laptop',
            'unidad_medida' => 'NIU',
            'cantidad' => 1,
            'precio_unitario' => 118,
            'tipo_afectacion_igv' => '10',
        ];
    }

    protected function cupoUsado(): int
    {
        return (int) DB::table('document_usage')->value('used');
    }
}
