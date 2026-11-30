<?php

namespace Tests\Feature\Tenant;

use App\Models\Empresa;
use App\Models\Role;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Tenant\TenantPlanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TenantTestCase;

class TenantPlanTest extends TenantTestCase
{
    /** @return array<string, mixed> */
    private function datosDeUsuario(): array
    {
        return [
            'role_id' => Role::query()->where('slug', Role::OPERADOR)->value('id'),
            'name' => 'LUIS TORRES',
            'num_doc' => '87654321',
            'email' => 'luis@acme.test',
            'password' => 'secreta-123',
            'is_active' => true,
        ];
    }

    public function test_the_account_works_through_its_expiry_date(): void
    {
        $this->tenant->update(['expires_at' => today()->toDateString()]);

        $this->get('/login')->assertOk();
    }

    public function test_the_account_is_blocked_after_its_expiry_date(): void
    {
        $this->tenant->update(['expires_at' => today()->subDay()->toDateString()]);

        $this->get('/login')->assertForbidden();
        $this->actuarComo($this->usuario())->get('/dashboard')->assertForbidden();
    }

    public function test_users_cannot_be_created_beyond_the_limit(): void
    {
        $this->tenant->update(['max_users' => 1]);

        $this->actuarComo($this->usuario())
            ->post('/users', $this->datosDeUsuario())
            ->assertSessionHasErrors(['limite']);

        $this->assertSame(1, User::query()->count());
    }

    public function test_deleted_users_free_a_seat_and_cannot_be_restored_into_a_full_plan(): void
    {
        $this->tenant->update(['max_users' => 2]);
        $admin = $this->usuario();
        $eliminado = $this->usuario(Role::OPERADOR);
        $eliminado->delete();

        $this->actuarComo($admin)->post('/users', $this->datosDeUsuario())->assertSessionHasNoErrors();
        $this->post("/users/{$eliminado->id}/restore")->assertSessionHasErrors(['limite']);

        $this->assertSoftDeleted($eliminado);
    }

    public function test_companies_cannot_be_created_beyond_the_limit(): void
    {
        $this->tenant->update(['max_companies' => 1]);
        $admin = $this->usuario();

        $this->actuarComo($admin)
            ->post('/empresas', ['nombre' => 'Segunda', 'ruc' => '20999999999'])
            ->assertSessionHasErrors(['limite']);

        $this->assertSame(1, Empresa::query()->count());
    }

    public function test_a_deleted_company_cannot_be_restored_into_a_full_plan(): void
    {
        $eliminada = Empresa::factory()->create();
        $eliminada->delete();
        $this->tenant->update(['max_companies' => 1]);

        $this->actuarComo($this->usuario())
            ->post('/empresas/restaurar', ['id' => $eliminada->id])
            ->assertSessionHasErrors(['limite']);

        $this->assertSoftDeleted($eliminada);
    }

    private function serie(string $tipo = Serie::TIPO_BOLETA): Serie
    {
        return Sucursal::factory()->create()->series()->create([
            'tipo_documento' => $tipo,
            'codigo_serie' => 'X001',
            'numero_actual' => 1,
        ]);
    }

    private function usados(): int
    {
        return app(TenantPlanService::class)->cupoComprobantes($this->tenant)['usados'];
    }

    public function test_an_exhausted_quota_stops_issuing_until_it_is_recharged(): void
    {
        $this->tenant->update(['max_documents' => 1]);
        $serie = $this->serie();

        $this->assertSame(1, $serie->incrementNumber());
        $this->assertThrows(fn () => $serie->incrementNumber(), ValidationException::class);
        $this->assertSame(2, $serie->fresh()->numero_actual);
        $this->assertSame(1, $this->usados());

        $this->tenant->update(['max_documents' => 2]);

        $this->assertSame(2, $serie->incrementNumber());
    }

    public function test_sale_notes_do_not_use_the_quota(): void
    {
        $this->tenant->update(['max_documents' => 0]);

        $this->assertSame(1, $this->serie(Serie::TIPO_NOTA_VENTA)->incrementNumber());
        $this->assertSame(0, $this->usados());
    }

    public function test_an_unlimited_plan_still_counts_what_it_issues(): void
    {
        $serie = $this->serie(Serie::TIPO_FACTURA);

        $serie->incrementNumber();
        $serie->incrementNumber();

        $this->assertSame(2, $this->usados());
    }

    public function test_a_failed_issue_returns_the_document_to_the_quota(): void
    {
        $serie = $this->serie();

        $this->assertThrows(fn () => DB::transaction(function () use ($serie): void {
            $serie->incrementNumber();

            throw new RuntimeException('Falla al guardar el comprobante');
        }), RuntimeException::class);

        $this->assertSame(0, $this->usados());
        $this->assertSame(1, $serie->fresh()->numero_actual);
    }
}
