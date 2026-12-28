<?php

namespace Tests\Feature;

use App\Filament\Client\Pages\Auth\Login as ClientLogin;
use App\Http\Middleware\AuthenticateApiKey;
use App\Providers\AppServiceProvider;
use App\Support\DomainSearch;
use Filament\Facades\Filament;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

/** What limits visitors who send request after request: per network for IPv6 (one connection has a whole /64), and for webhooks and the log. */
class VisitorLimitsTest extends TestCase
{
    use RefreshDatabase;

    private function comingFrom(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_changing_ipv6_address_within_a_network_does_not_reset_a_route_limit(): void
    {
        foreach (range(1, 30) as $i) {
            $this->comingFrom('2001:db8:1:2::'.dechex($i))->postJson('/csp-report', [])->assertNoContent();
        }

        $this->comingFrom('2001:db8:1:2::ffff')->postJson('/csp-report', [])->assertTooManyRequests();
        $this->comingFrom('2001:db8:1:3::1')->postJson('/csp-report', [])->assertNoContent();
    }

    public function test_wrong_api_keys_count_per_network(): void
    {
        config(['gaiacp.login_security.enabled' => false]);

        foreach (range(1, AuthenticateApiKey::FAILURES_PER_MINUTE) as $i) {
            $this->comingFrom('2001:db8:1:2::'.dechex($i))->withToken('gcp_wrong')->getJson('/api/v1/clients')->assertUnauthorized();
        }

        $this->comingFrom('2001:db8:1:2::ffff')->withToken('gcp_wrong')->getJson('/api/v1/clients')->assertTooManyRequests();
        $this->comingFrom('2001:db8:1:3::1')->withToken('gcp_wrong')->getJson('/api/v1/clients')->assertUnauthorized();
    }

    public function test_searches_and_login_tries_count_per_network(): void
    {
        Filament::setCurrentPanel('client');
        $keys = function (string $ip): array {
            request()->server->set('REMOTE_ADDR', $ip);

            return [DomainSearch::limiterKey(), (new ReflectionMethod(ClientLogin::class, 'getRateLimitKey'))->invoke(new ClientLogin, 'authenticate')];
        };

        $this->assertSame($keys('2001:db8:1:2::1'), $keys('2001:db8:1:2::2'));
        $this->assertNotSame($keys('2001:db8:1:2::1')[0], $keys('2001:db8:1:3::1')[0]);
        $this->assertNotSame($keys('2001:db8:1:2::1')[1], $keys('2001:db8:1:3::1')[1]);
        $this->assertNotSame($keys('203.0.113.1'), $keys('203.0.113.2'));
    }

    public function test_every_webhook_is_limited_per_sender(): void
    {
        foreach (range(1, AppServiceProvider::WEBHOOKS_PER_MINUTE) as $i) {
            $this->assertNotSame(429, $this->comingFrom('203.0.113.1')->postJson('/webhooks/paypal', ['event_type' => 'CHECKOUT.ORDER.APPROVED'])->status());
        }

        $this->comingFrom('203.0.113.1')->postJson('/webhooks/paypal')->assertTooManyRequests();
        $this->assertNotSame(429, $this->comingFrom('203.0.113.1')->postJson('/webhooks/stripe')->status(), 'each provider has its own count');
        $this->assertNotSame(429, $this->comingFrom('203.0.113.2')->postJson('/webhooks/paypal')->status());

        $this->travel(61)->seconds();
        $this->assertNotSame(429, $this->comingFrom('203.0.113.1')->postJson('/webhooks/paypal')->status());
    }

    public function test_the_same_error_again_and_again_is_logged_a_few_times_a_minute(): void
    {
        $logged = 0;
        Event::listen(MessageLogged::class, function (MessageLogged $message) use (&$logged) {
            $logged += str_starts_with($message->message, 'Flood') ? 1 : 0;
        });
        $flood = fn () => array_map(fn (int $i) => app(ExceptionHandler::class)->report(new RuntimeException("Flood {$i}")), range(1, 50));

        $flood();
        $this->assertSame(10, $logged);

        app(ExceptionHandler::class)->report(new RuntimeException('Flood of another kind'));
        $this->assertSame(11, $logged, 'an error from another place is still logged');

        $this->travel(61)->seconds();
        $flood();
        $this->assertSame(21, $logged);
    }
}
