<?php

namespace Tests\Feature\Widget;

use App\Events\MessageSent;
use App\Models\Site;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class OriginTest extends TestCase
{
    use InteractsWithWidget, RefreshDatabase;

    public function test_a_session_is_issued_to_an_allowed_origin(): void
    {
        $site = Site::factory()->create();

        $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders())->assertCreated();
    }

    public function test_a_session_is_refused_to_another_origin(): void
    {
        $site = Site::factory()->create();

        $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders(origin: 'https://evil.test'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Origin not allowed.');

        $this->assertDatabaseCount('visitors', 0);
    }

    public function test_a_session_is_refused_without_an_origin_header(): void
    {
        $site = Site::factory()->create();

        $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key])->assertForbidden();
    }

    public function test_a_session_is_refused_to_the_null_origin(): void
    {
        $site = Site::factory()->create();

        $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders(origin: 'null'))->assertForbidden();
    }

    public function test_a_site_without_allowed_origins_refuses_everyone(): void
    {
        $unset = Site::factory()->create(['allowed_origins' => null]);
        $empty = Site::factory()->create(['allowed_origins' => []]);

        foreach ([$unset, $empty] as $site) {
            $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders())->assertForbidden();
        }

        $this->assertDatabaseCount('visitors', 0);
    }

    public function test_wildcard_origins_are_supported(): void
    {
        $site = Site::factory()->create(['allowed_origins' => ['https://*.example.com']]);
        $payload = ['site_key' => $site->site_key];

        $this->postJson('/api/v1/widget/session', $payload, $this->widgetHeaders(origin: 'https://shop.example.com'))->assertCreated();
        $this->postJson('/api/v1/widget/session', $payload, $this->widgetHeaders(origin: 'https://example.com'))->assertForbidden();
    }

    public function test_an_unknown_site_key_is_a_validation_error_whatever_the_origin(): void
    {
        $this->postJson('/api/v1/widget/session', ['site_key' => 'nope'], $this->widgetHeaders(origin: 'https://evil.test'))
            ->assertUnprocessable();
    }

    public function test_every_visitor_endpoint_checks_the_origin_of_the_visitors_site(): void
    {
        Event::fake([MessageSent::class]);
        [, $token] = Visitor::issueFor(Site::factory()->create());
        $evil = $this->widgetHeaders($token, 'https://evil.test');

        $this->getJson('/api/v1/widget/conversation', $evil)->assertForbidden();
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $evil)->assertForbidden();
        $this->patchJson('/api/v1/widget/visitor', ['name' => 'Eve'], $evil)->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
        Event::assertNotDispatched(MessageSent::class);

        $ok = $this->widgetHeaders($token);
        $this->getJson('/api/v1/widget/conversation', $ok)->assertOk();
    }

    public function test_the_token_is_checked_before_the_origin(): void
    {
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $this->widgetHeaders('wrong', 'https://evil.test'))
            ->assertUnauthorized();
    }

    public function test_a_token_does_not_work_for_a_different_sites_origin(): void
    {
        $other = Site::factory()->create(['allowed_origins' => ['https://other.test']]);
        [, $token] = Visitor::issueFor(Site::factory()->create());

        $this->getJson('/api/v1/widget/conversation', $this->widgetHeaders($token, 'https://other.test'))->assertForbidden();
        $this->assertNotNull($other);
    }

    public function test_cors_lets_any_site_call_the_api_and_exposes_retry_after(): void
    {
        $this->call('OPTIONS', '/api/v1/widget/session', server: [
            'HTTP_ORIGIN' => 'https://anything.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', '*');

        $site = Site::factory()->create();
        $response = $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders());

        $this->assertStringContainsString('Retry-After', $response->headers->get('Access-Control-Expose-Headers'));
    }
}
