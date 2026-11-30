<?php

declare(strict_types=1);

namespace App\DTOs\Context;

final readonly class SelectContextDTO
{
    public function __construct(
        public int $empresa_id,
        public int $sucursal_id,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            empresa_id: (int) $data['empresa_id'],
            sucursal_id: (int) $data['sucursal_id'],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
