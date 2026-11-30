<?php

namespace Tests\Feature\Tenant;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class DniLookupTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_the_name_is_filled_from_the_dni_api(): void
    {
        config(['services.apiperu.url' => 'https://apiperu.test/api', 'services.apiperu.token' => 'token-de-prueba']);
        Http::fake(['apiperu.test/api/dni' => Http::response([
            'success' => true,
            'data' => ['nombres' => 'ROSA', 'apellido_paterno' => 'QUISPE', 'apellido_materno' => 'HUAMAN'],
        ])]);

        $this->actingAs($this->usuario())
            ->getJson('/api/dni/45871236')
            ->assertOk()
            ->assertJson(['success' => true, 'nombre_completo' => 'ROSA QUISPE HUAMAN']);

        Http::assertSent(fn ($request) => $request['dni'] === '45871236'
            && $request->hasHeader('Authorization', 'Bearer token-de-prueba'));
    }

    public function test_a_missing_token_is_reported_without_calling_the_api(): void
    {
        config(['services.apiperu.token' => '']);

        $this->actingAs($this->usuario())
            ->getJson('/api/dni/45871236')
            ->assertJson(['success' => false, 'error' => 'La consulta de DNI no está configurada: falta el token de ApiPeru en la plataforma.']);
    }

    public function test_the_token_saved_in_the_central_panel_is_used_by_the_clients(): void
    {
        config(['services.apiperu.url' => 'https://apiperu.test/api', 'services.apiperu.token' => 'del-entorno']);
        PlatformSetting::query()->create(['key' => PlatformSetting::APIPERU_TOKEN, 'value' => 'del-panel']);
        Http::fake(['apiperu.test/api/dni' => Http::response(['success' => true, 'data' => []])]);

        $this->actingAs($this->usuario())->getJson('/api/dni/45871236');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer del-panel'));
    }

    public function test_guests_cannot_query_dni_data(): void
    {
        $this->getJson('/api/dni/45871236')->assertUnauthorized();
    }
}
