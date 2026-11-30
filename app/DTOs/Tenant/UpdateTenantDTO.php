<?php

declare(strict_types=1);

namespace App\DTOs\Tenant;

final readonly class UpdateTenantDTO
{
    public function __construct(
        public string $name,
        public string $email,
        public bool $is_active,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            name: $data['name'],
            email: $data['email'],
            is_active: (bool) ($data['is_active'] ?? true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
