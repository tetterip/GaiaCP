<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Health\SystemHealth;
use App\Support\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use ReflectionProperty;
use Tests\TestCase;

class VersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_version_comes_from_the_version_file(): void
    {
        $this->assertSame(trim(file_get_contents(base_path('VERSION'))), Version::current());
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', Version::current());
    }

    public function test_the_changelog_has_a_section_for_the_version(): void
    {
        // bin/build-release.sh takes the release notes from it and refuses to build without one
        $this->assertStringContainsString('## ['.Version::current().'] - ', file_get_contents(base_path('CHANGELOG.md')));
    }

    public function test_signed_in_pages_show_the_version_and_the_login_page_does_not(): void
    {
        // Filament's asset URLs carry their own version numbers, so look for the footer's version tag
        $shown = '<span class="gcp-version">'.Version::current().'</span>';

        $this->get('/admin/login')->assertOk()->assertDontSee('<span class="gcp-version">', false);

        $this->actingAs(User::factory()->create());
        $this->get('/admin')->assertOk()->assertSeeInOrder(['Powered by', 'GaiaCP'])->assertSee($shown, false)
            ->assertDontSee('<span class="gcp-stage"', false); // stable: no stage badge
    }

    public function test_the_admin_footer_links_to_the_website_github_and_its_issues(): void
    {
        $star = 'class="gcp-star" href="'.Version::REPOSITORY_URL.'"';

        $this->get('/admin/login')->assertOk()->assertDontSee($star, false)->assertDontSee('class="gcp-links"', false);
        $this->get('/login')->assertOk()->assertDontSee($star, false)->assertDontSee('class="gcp-links"', false); // never in the client area

        $this->actingAs(User::factory()->create());
        $this->get('/admin')->assertOk()->assertSee($star, false)->assertSee(__('Star on GitHub'))
            ->assertSeeInOrder(['class="gcp-links"', 'href="'.Version::WEBSITE_URL.'"', $star, 'href="'.Version::ISSUES_URL.'"'], false)
            ->assertSee(__('GaiaCP website'))->assertSee(__('Report a problem or ask a question'))
            ->assertSee('target="_blank" rel="noopener"', false);
    }

    public function test_it_says_how_far_along_gaiacp_is(): void
    {
        // Stable since 1.0.0: no stage anywhere
        $this->assertNull(Version::stage());
        $this->assertNull(Version::stageLabel());
        $this->assertStringNotContainsString('**Beta.**', file_get_contents(base_path('README.md')));
        $this->assertStringNotContainsString('beta', file_get_contents(base_path('SECURITY.md')));

        $this->get('/admin/login')->assertOk()->assertDontSee('<span class="gcp-stage"', false); // only signed in

        Artisan::call('about', ['--only' => 'gaiacp']);
        $this->assertStringContainsString('stable', Artisan::output());

        // A pre-release says its stage, read from its version
        try {
            (new ReflectionProperty(Version::class, 'current'))->setValue(null, '1.1.0-beta.1');
            $this->assertSame('beta', Version::stage());
            $this->assertSame('Beta', Version::stageLabel());

            $this->actingAs(User::factory()->create());
            $this->get('/admin')->assertOk()->assertSee('<span class="gcp-stage"', false);

            (new ReflectionProperty(Version::class, 'current'))->setValue(null, '2.0.0-alpha');
            $this->assertSame('Alpha', Version::stageLabel());
        } finally {
            Version::forget();
        }
    }

    public function test_system_health_and_artisan_about_name_it(): void
    {
        $check = app(SystemHealth::class)->checks()->firstWhere('name', 'GaiaCP version');
        $this->assertSame(Version::current(), $check?->value);

        Artisan::call('about', ['--only' => 'gaiacp']);
        $this->assertStringContainsString(Version::current(), Artisan::output());
    }
}
