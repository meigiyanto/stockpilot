<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_see_the_landing_page(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Know exactly what is in stock')
            ->assertSee('Start a free workspace')
            ->assertDontSee('Demo Company');
    }

    public function test_signed_in_users_are_sent_to_their_workspaces(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('workspaces.index'));
    }
}
