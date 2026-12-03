<?php

namespace Tests\Feature\Central;

use App\Models\IaApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IaApiKeysTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = 'http://admin.facturaya.test/admin/ia';

    public function test_guests_cannot_manage_the_keys(): void
    {
        $this->get(self::PANEL)->assertRedirectContains('/login');
        $this->postJson(self::PANEL.'/claves', ['nombre' => 'X'])->assertUnauthorized();

        $this->assertSame(0, IaApiKey::query()->count());
    }

    public function test_a_key_is_stored_encrypted_and_only_shown_masked(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(self::PANEL.'/claves', [
                'nombre' => 'Cuenta 1',
                'proveedor' => 'gemini',
                'modelo' => 'gemini-2.5-flash',
                'api_key' => 'AIzaSecretaDePrueba1234',
                'activo' => true,
            ])
            ->assertOk()
            ->assertJsonPath('clave.clave', 'AIza••••1234')
            ->assertJsonMissing(['api_key' => 'AIzaSecretaDePrueba1234']);

        $this->assertSame('AIzaSecretaDePrueba1234', IaApiKey::query()->sole()->api_key);
        $this->assertStringNotContainsString('Secreta', (string) DB::table('ia_api_keys')->value('api_key'));
    }
}
