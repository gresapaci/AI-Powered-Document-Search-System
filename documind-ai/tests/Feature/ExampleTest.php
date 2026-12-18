<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_the_public_landing_page(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Your documents. A world of answers.', false)
            ->assertSee('DocuMind AI — Intelligent Document Search', false);
    }

    public function test_signed_in_user_is_redirected_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect('/dashboard');
    }

    public function test_dashboard_still_requires_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }
}
