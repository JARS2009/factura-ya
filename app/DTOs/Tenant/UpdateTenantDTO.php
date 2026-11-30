<?php

declare(strict_types=1);

namespace App\DTOs\Tenant;

final readonly class UpdateTenantDTO
{
    public function __construct(
        public string $name,
        public string $email,
        public bool $is_active,
        public string $expires_at,
        public int $max_users,
        public int $max_companies,
        public ?int $max_documents,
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
            expires_at: $data['expires_at'],
            max_users: (int) $data['max_users'],
            max_companies: (int) $data['max_companies'],
            max_documents: isset($data['max_documents']) ? (int) $data['max_documents'] : null,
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
