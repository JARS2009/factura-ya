<?php

declare(strict_types=1);

namespace App\DTOs\Tenant;

final readonly class CreateTenantDTO
{
    public function __construct(
        public string $name,
        public string $email,
        public string $subdomain,
        public string $admin_num_doc,
        public string $admin_name,
        public string $admin_email,
        public string $admin_password,
        public string $expires_at,
        public int $max_users,
        public int $max_companies,
        public ?int $max_documents,
        public bool $is_active = true,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            name: $data['name'],
            email: $data['email'],
            subdomain: $data['subdomain'],
            admin_num_doc: $data['admin_num_doc'],
            admin_name: $data['admin_name'],
            admin_email: $data['admin_email'],
            admin_password: $data['admin_password'],
            expires_at: $data['expires_at'],
            max_users: (int) $data['max_users'],
            max_companies: (int) $data['max_companies'],
            max_documents: isset($data['max_documents']) ? (int) $data['max_documents'] : null,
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
