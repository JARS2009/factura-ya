<?php

namespace App\DTOs\User;

final readonly class UpdateUserDTO
{
    public function __construct(
        public int $role_id,
        public string $name,
        public string $email,
        public ?string $num_doc = null,
        public ?string $telefono = null,
        public ?string $password = null,
        public bool $is_active = true,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            role_id: (int) $data['role_id'],
            name: $data['name'],
            email: $data['email'],
            num_doc: $data['num_doc'] ?? null,
            telefono: $data['telefono'] ?? null,
            password: isset($data['password']) && $data['password'] !== '' ? $data['password'] : null,
            is_active: (bool) ($data['is_active'] ?? true),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = get_object_vars($this);
        if ($data['password'] === null) {
            unset($data['password']);
        }

        return $data;
    }
}
