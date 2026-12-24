<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Client\Pages\ContactSupport;
use App\Filament\Client\Pages\Help;
use App\Filament\Client\Pages\PublicHome;
use App\Filament\Client\Pages\WhoisLookup;
use App\Filament\Clusters\Settings\Pages\CompanySettings;
use App\Filament\Pages\Plugins;
use App\Models\Client;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Tests\TestCase;

/** Livewire's temporary uploads (livewire-tmp) are only for the upload fields a page really shows, and are cleared daily. */
class TemporaryUploadsTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = [['name' => 'x.bin', 'size' => 10, 'type' => 'application/octet-stream']];

    protected function setUp(): void
    {
        parent::setUp();
        config(['gaiacp.captcha.provider' => null, 'gaiacp.public_area.home' => true, 'gaiacp.public_area.whois' => true, 'gaiacp.public_area.contact' => true]);
    }

    public function test_visitors_cannot_upload_on_pages_without_an_upload_field(): void
    {
        Filament::setCurrentPanel('client');

        foreach ([PublicHome::class, WhoisLookup::class, ContactSupport::class] as $page) {
            Livewire::test($page)->call('_startUpload', 'anything', self::FILE, false)->assertForbidden();
            Livewire::test($page)->call('_finishUpload', 'anything', ['x'], false)->assertForbidden();
        }
    }

    public function test_clients_cannot_upload_on_pages_without_an_upload_field(): void
    {
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->create(['role' => UserRole::Client, 'client_id' => $client->id, 'email' => $client->email]));
        Filament::setCurrentPanel('client');

        Livewire::test(Help::class)->call('_startUpload', 'data.anything', self::FILE, false)->assertForbidden();
    }

    public function test_real_upload_fields_still_get_an_upload_url(): void
    {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('admin');

        Livewire::test(CompanySettings::class)
            ->call('_startUpload', 'data.company.logo', self::FILE, false)
            ->assertDispatched('upload:generatedSignedUrl');

        config(['gaiacp.plugins.uploads' => true]);
        Livewire::test(Plugins::class)
            ->mountAction('upload')
            ->call('_startUpload', 'mountedActions.0.data.zip', self::FILE, false)
            ->assertDispatched('upload:generatedSignedUrl')
            ->call('_startUpload', 'mountedActions.0.data.zip.0198f6a2-file-key', self::FILE, false) // as the browser names it
            ->assertOk()
            ->call('_startUpload', 'mountedActions.0.data.password', self::FILE, false)
            ->assertForbidden();
    }

    public function test_the_daily_command_removes_uploads_older_than_a_day(): void
    {
        $disk = FileUploadConfiguration::storage();
        $disk->put('livewire-tmp/old.bin', 'x');
        $disk->put('livewire-tmp/new.bin', 'x');
        touch($disk->path('livewire-tmp/old.bin'), now()->subDays(2)->getTimestamp());

        $this->artisan('gaiacp:prune-logs')->assertSuccessful();

        $disk->assertMissing('livewire-tmp/old.bin');
        $disk->assertExists('livewire-tmp/new.bin');
    }
}
