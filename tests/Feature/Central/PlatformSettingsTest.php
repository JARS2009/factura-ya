<?php

namespace Tests\Feature\Central;

use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = 'http://admin.facturaya.test/admin/configuracion';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.facturalo.user_token' => null, 'services.apiperu.token' => null]);
    }

    private function actuarComoAdmin(): static
    {
        return $this->actingAs(User::factory()->create());
    }

    private function token(string $clave): string
    {
        return app(PlatformSettingService::class)->token($clave);
    }

    public function test_guests_cannot_see_or_change_the_settings(): void
    {
        $this->get(self::PANEL)->assertRedirectContains('/login');
        $this->put(self::PANEL, ['apiperu_token' => 'intruso'])->assertRedirectContains('/login');

        $this->assertDatabaseEmpty('platform_settings');
    }

    public function test_the_tokens_are_stored_encrypted_and_never_sent_back(): void
    {
        $this->actuarComoAdmin()
            ->put(self::PANEL, [
                'facturalo_user_token' => 'user_sk_secreto',
                'apiperu_token' => 'apiperu-secreto',
            ])
            ->assertRedirect(self::PANEL)
            ->assertSessionHasNoErrors();

        $this->assertSame('user_sk_secreto', $this->token(PlatformSetting::FACTURALO_TOKEN));
        $this->assertSame('apiperu-secreto', $this->token(PlatformSetting::APIPERU_TOKEN));
        $this->assertStringNotContainsString('secreto', DB::table('platform_settings')->pluck('value')->implode(' '));

        $respuesta = $this->get(self::PANEL)->assertInertia(fn (Assert $page) => $page
            ->component('admin/configuracion/Index')
            ->where('estado.facturalo_user_token.origen', 'panel')
            ->where('estado.apiperu_token.origen', 'panel'));

        $respuesta->assertDontSee('user_sk_secreto')->assertDontSee('apiperu-secreto');
    }

    public function test_an_empty_field_keeps_the_saved_token(): void
    {
        PlatformSetting::query()->create(['key' => PlatformSetting::APIPERU_TOKEN, 'value' => 'anterior']);

        $this->actuarComoAdmin()
            ->put(self::PANEL, ['facturalo_user_token' => 'user_sk_nuevo', 'apiperu_token' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame('anterior', $this->token(PlatformSetting::APIPERU_TOKEN));
    }

    public function test_a_company_token_is_not_accepted_as_the_account_token(): void
    {
        $this->actuarComoAdmin()
            ->put(self::PANEL, ['facturalo_user_token' => 'sk_test_de_una_empresa'])
            ->assertSessionHasErrors([
                'facturalo_user_token' => 'Usa el token de la cuenta de Facturalo: empieza con user_sk_.',
            ]);

        $this->assertDatabaseEmpty('platform_settings');
        $this->assertNull(session()->getOldInput('facturalo_user_token'));
    }

    public function test_removing_a_saved_token_falls_back_to_the_environment(): void
    {
        config(['services.apiperu.token' => 'del-entorno']);
        PlatformSetting::query()->create(['key' => PlatformSetting::APIPERU_TOKEN, 'value' => 'del-panel']);

        $this->assertSame('del-panel', $this->token(PlatformSetting::APIPERU_TOKEN));

        $this->actuarComoAdmin()
            ->delete(self::PANEL.'/'.PlatformSetting::APIPERU_TOKEN)
            ->assertRedirect(self::PANEL);

        $this->assertSame('del-entorno', $this->token(PlatformSetting::APIPERU_TOKEN));

        $this->get(self::PANEL)->assertInertia(fn (Assert $page) => $page
            ->where('estado.apiperu_token.origen', 'entorno')
            ->where('estado.facturalo_user_token.origen', null));
    }
}
