<?php

declare(strict_types=1);

namespace App\Services\Sunat;

/**
 * Datos que ayudan a llenar una guía de remisión. Todo es autocompletado: si una consulta
 * falla, el formulario se llena a mano.
 */
class ConsultaGuiaService
{
    /** Largo máximo de una dirección de partida o llegada. */
    private const LARGO_DIRECCION = 150;

    public function __construct(private readonly ApiPeruService $api) {}

    /**
     * Nombre y situación de un contribuyente (una sola consulta).
     *
     * @return array{razon_social: string|null, aviso: string|null, error: string|null}
     */
    public function contribuyente(string $ruc): array
    {
        $ficha = $this->ficha($ruc);

        return [
            'razon_social' => $this->texto($ficha['data'] ?? [], 'nombre_o_razon_social'),
            'aviso' => $this->observacion($ficha['data'] ?? []),
            'error' => $ficha['error'] ?? null,
        ];
    }

    /**
     * Contribuyente con el domicilio fiscal y sus establecimientos anexos, para elegir
     * la dirección de partida o de llegada.
     *
     * @return array{
     *     razon_social: string|null,
     *     direcciones: array<int, array{codigo: string, tipo: string, direccion: string, ubigeo: string}>,
     *     aviso: string|null,
     *     error: string|null,
     * }
     */
    public function establecimientos(string $ruc): array
    {
        $ficha = $this->ficha($ruc);

        if (! $ficha['success']) {
            return ['razon_social' => null, 'direcciones' => [], 'aviso' => null, 'error' => $ficha['error'] ?? null];
        }

        $datos = $ficha['data'] ?? [];
        $ubigeo = $this->ubigeo($datos);

        // La ficha de SUNAT no siempre trae el ubigeo: la consulta básica sí.
        if ($ubigeo === '') {
            $basica = $this->api->consultarRuc($ruc);
            $ubigeo = $this->ubigeo($basica['data'] ?? []);
        }

        $direcciones = [$this->direccion('0000', 'Domicilio fiscal', $datos, $ubigeo)];
        $anexos = $this->api->consultarEstablecimientos($ruc);

        foreach ($anexos['data'] ?? [] as $anexo) {
            if (is_array($anexo) && ($anexo['codigo'] ?? null) !== '0000') {
                $direcciones[] = $this->direccion(
                    (string) ($anexo['codigo'] ?? ''),
                    $this->texto($anexo, 'tipo_de_establecimiento') ?? 'Anexo',
                    $anexo,
                    $this->ubigeo($anexo),
                );
            }
        }

        // «Sin anexos» llega como 404 y no es un fallo.
        $sinAnexosPorFallo = ! $anexos['success'] && ($anexos['status'] ?? null) !== 404;

        $avisos = array_filter([
            $this->observacion($datos),
            $sinAnexosPorFallo ? 'No se pudieron traer los establecimientos anexos.' : null,
        ]);

        return [
            'razon_social' => $this->texto($datos, 'nombre_o_razon_social'),
            'direcciones' => array_values(array_filter($direcciones, static fn (array $d): bool => ! in_array($d['direccion'], ['', '-'], true))),
            'aviso' => $avisos === [] ? null : implode(' ', $avisos),
            'error' => null,
        ];
    }

    /** @return array{descripcion: string|null, categoria: string|null, liviano: bool, error: string|null} */
    public function vehiculo(string $placa): array
    {
        $consulta = $this->api->consultarPlaca(strtoupper($placa));
        $datos = $consulta['data'] ?? [];
        $categoria = $this->texto($datos, 'categoria_mtc');

        $descripcion = implode(' ', array_filter([
            $this->texto($datos, 'marca'),
            $this->texto($datos, 'modelo'),
            $this->texto($datos, 'anio'),
        ]));

        return [
            'descripcion' => $descripcion === '' ? null : $descripcion,
            'categoria' => $categoria,
            // Con vehículos M1 o L la guía puede ir sin placa ni conductor.
            'liviano' => $categoria !== null && preg_match('/^(M1|L)/i', $categoria) === 1,
            'error' => $consulta['error'] ?? null,
        ];
    }

    /**
     * @return array{
     *     tipo_documento: string|null,
     *     numero_documento: string|null,
     *     nombres: string|null,
     *     apellidos: string|null,
     *     error: string|null,
     * }
     */
    public function licencia(string $licencia): array
    {
        $consulta = $this->api->consultarLicencia(strtoupper($licencia));
        $datos = $consulta['data'] ?? [];
        $tipo = mb_strtoupper($this->texto($datos, 'tipo_documento') ?? '');
        $apellidos = trim($this->texto($datos, 'apellido_paterno').' '.$this->texto($datos, 'apellido_materno'));

        return [
            // Catálogo 06: 1 DNI, 4 carné de extranjería, 7 pasaporte.
            'tipo_documento' => match (true) {
                $tipo === 'DNI' => '1',
                $tipo === 'CE' || str_contains($tipo, 'EXTRANJ') => '4',
                str_contains($tipo, 'PASAPORTE') => '7',
                default => null,
            },
            'numero_documento' => $this->texto($datos, 'numero_documento'),
            'nombres' => $this->texto($datos, 'nombres'),
            'apellidos' => $apellidos === '' ? null : $apellidos,
            'error' => $consulta['error'] ?? null,
        ];
    }

    /**
     * La ficha de SUNAT; si esa fuente está caída, la consulta básica.
     *
     * @return array{success: bool, data?: array<mixed>, error?: string}
     */
    private function ficha(string $ruc): array
    {
        $sunat = $this->api->consultarRucSunat($ruc);

        if ($sunat['success'] || ($sunat['status'] ?? 0) < 500) {
            return $sunat;
        }

        $basica = $this->api->consultarRuc($ruc);

        return $basica['success'] ? $basica : $sunat;
    }

    /**
     * @param  array<mixed>  $datos
     * @return array{codigo: string, tipo: string, direccion: string, ubigeo: string}
     */
    private function direccion(string $codigo, string $tipo, array $datos, string $ubigeo): array
    {
        $direccion = $this->texto($datos, 'direccion_completa') ?? $this->texto($datos, 'direccion') ?? '';

        return ['codigo' => $codigo, 'tipo' => $tipo, 'direccion' => mb_substr($direccion, 0, self::LARGO_DIRECCION), 'ubigeo' => $ubigeo];
    }

    /** @param array<mixed> $datos */
    private function observacion(array $datos): ?string
    {
        $observados = array_filter(
            [$this->texto($datos, 'estado'), $this->texto($datos, 'condicion')],
            static fn (?string $v): bool => $v !== null && ! in_array($v, ['ACTIVO', 'HABIDO'], true),
        );

        return $observados === [] ? null : 'SUNAT: '.implode(' · ', $observados).'.';
    }

    /** @param array<mixed> $datos */
    private function ubigeo(array $datos): string
    {
        $ubigeo = $this->texto($datos, 'ubigeo_sunat') ?? '';

        return preg_match('/^\d{6}$/', $ubigeo) === 1 ? $ubigeo : '';
    }

    /** @param array<mixed> $datos */
    private function texto(array $datos, string $campo): ?string
    {
        $valor = $datos[$campo] ?? null;

        return is_scalar($valor) && trim((string) $valor) !== '' ? trim((string) $valor) : null;
    }
}
