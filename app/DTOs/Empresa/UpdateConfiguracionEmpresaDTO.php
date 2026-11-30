<?php

declare(strict_types=1);

namespace App\DTOs\Empresa;

final readonly class UpdateConfiguracionEmpresaDTO
{
    public function __construct(
        public ?string $sol_usuario = null,
        public ?string $sol_clave = null,
        public ?string $client_id = null,
        public ?string $client_secret = null,
        public ?string $client_id_gre = null,
        public ?string $client_secret_gre = null,
        public ?string $certificado_password = null,
        public string $tipo_envio = 'beta',
        public bool $fe_activo = true,
        public bool $guia_activo = false,
        public string $igv = '18.00',
        public string $tipo_documento_emisor = '6',
        // null = no viene en el formulario: no se modifica lo guardado
        public ?string $metodo_emision = null,
        public ?string $cuenta_detraccion = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            sol_usuario: $data['sol_usuario'] ?? null,
            sol_clave: $data['sol_clave'] ?? null,
            client_id: $data['client_id'] ?? null,
            client_secret: $data['client_secret'] ?? null,
            client_id_gre: $data['client_id_gre'] ?? null,
            client_secret_gre: $data['client_secret_gre'] ?? null,
            certificado_password: $data['certificado_password'] ?? null,
            tipo_envio: $data['tipo_envio'] ?? 'beta',
            fe_activo: (bool) ($data['fe_activo'] ?? true),
            guia_activo: (bool) ($data['guia_activo'] ?? false),
            igv: (string) ($data['igv'] ?? '18.00'),
            tipo_documento_emisor: (string) ($data['tipo_documento_emisor'] ?? '6'),
            metodo_emision: $data['metodo_emision'] ?? null,
            cuenta_detraccion: $data['cuenta_detraccion'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn ($val) => $val !== null);
    }
}
