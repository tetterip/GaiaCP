<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A shadow at the top / foot of the admin's menu while it has more to scroll that way (filament.sidebar-scroll-shadows). */
class SidebarScrollShadowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_load_the_menu_shadows(): void
    {
        $this->actingAs(User::factory()->create())->get(Dashboard::getUrl())->assertOk()
            ->assertSee('data-gcp-sidebar-shadows', false)
            ->assertSee('html.gcp-nav-more-up .fi-sidebar', false)
            ->assertSee('html.gcp-nav-more-down .fi-sidebar', false)
            ->assertSee('top: var(--gcp-nav-top, 0px);', false);
    }

    public function test_the_login_page_does_not(): void
    {
        $this->get('/admin/login')->assertOk()->assertDontSee('data-gcp-sidebar-shadows', false);
    }
}
