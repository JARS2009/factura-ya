<?php

namespace Tests\Feature;

use Tests\TenantTestCase;

class DashboardTest extends TenantTestCase
{
    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $response = $this->actuarComo($this->usuario())->get(route('dashboard'));
        $response->assertOk();
    }
}
