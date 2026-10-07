<?php

namespace Tests\Feature\Widget;

use App\Events\MessageSent;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([MessageSent::class]);

        // Generous defaults so each test lowers only the limit it exercises.
        config(['chat.rate_limits' => [
            'widget_session_ip' => 1000,
            'widget_session_site' => 1000,
            'widget_messages' => 1000,
            'widget_profile' => 1000,
            'widget_read' => 1000,
            'panel' => 1000,
        ]]);
    }

    private function openSession(Site $site, string $ip = '198.51.100.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders());
    }

    public function test_sessions_are_limited_per_ip(): void
    {
        config(['chat.rate_limits.widget_session_ip' => 2]);
        $site = Site::factory()->create();

        $this->openSession($site)->assertCreated();
        $this->openSession($site)->assertCreated();
        $this->openSession($site)->assertStatus(429)->assertHeader('Retry-After');

        $this->openSession($site, '198.51.100.2')->assertCreated();
        $this->assertDatabaseCount('visitors', 3);
    }

    public function test_sessions_are_limited_per_site_across_ips(): void
    {
        config(['chat.rate_limits.widget_session_site' => 2]);
        $site = Site::factory()->create();

        $this->openSession($site, '198.51.100.1')->assertCreated();
        $this->openSession($site, '198.51.100.2')->assertCreated();
        $this->openSession($site, '198.51.100.3')->assertStatus(429);

        $this->openSession(Site::factory()->create(), '198.51.100.3')->assertCreated();
    }

    public function test_messages_are_limited_per_visitor(): void
    {
        config(['chat.rate_limits.widget_messages' => 2]);
        [, $alice] = $this->visitorWithHeaders();
        [, $bob] = $this->visitorWithHeaders();

        $this->postJson('/api/v1/widget/messages', ['body' => '1', 'client_message_id' => fake()->uuid()], $alice)->assertCreated();
        $this->postJson('/api/v1/widget/messages', ['body' => '2', 'client_message_id' => fake()->uuid()], $alice)->assertCreated();
        $this->postJson('/api/v1/widget/messages', ['body' => '3', 'client_message_id' => fake()->uuid()], $alice)->assertStatus(429)->assertHeader('Retry-After');

        $this->postJson('/api/v1/widget/messages', ['body' => 'hi', 'client_message_id' => fake()->uuid()], $bob)->assertCreated();
        $this->assertDatabaseCount('messages', 3);
    }

    public function test_the_message_limit_is_lifted_after_a_minute(): void
    {
        config(['chat.rate_limits.widget_messages' => 1]);
        [, $headers] = $this->visitorWithHeaders();

        $this->postJson('/api/v1/widget/messages', ['body' => '1', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();
        $this->postJson('/api/v1/widget/messages', ['body' => '2', 'client_message_id' => fake()->uuid()], $headers)->assertStatus(429);

        $this->travel(61)->seconds();

        $this->postJson('/api/v1/widget/messages', ['body' => '3', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();
    }

    public function test_profile_updates_and_reads_are_limited_per_visitor(): void
    {
        config(['chat.rate_limits.widget_profile' => 1, 'chat.rate_limits.widget_read' => 1]);
        [, $headers] = $this->visitorWithHeaders();

        $this->patchJson('/api/v1/widget/visitor', ['name' => 'A'], $headers)->assertOk();
        $this->patchJson('/api/v1/widget/visitor', ['name' => 'B'], $headers)->assertStatus(429);

        $this->getJson('/api/v1/widget/conversation', $headers)->assertOk();
        $this->getJson('/api/v1/widget/conversation', $headers)->assertStatus(429);
    }

    public function test_the_panel_is_limited_per_member(): void
    {
        config(['chat.rate_limits.panel' => 2]);
        $member = WorkspaceMember::factory()->create();
        $headers = $this->panelHeaders($member);

        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk();
        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk();
        $this->getJson('/api/v1/panel/conversations', $headers)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_unauthenticated_requests_do_not_consume_a_visitors_budget(): void
    {
        config(['chat.rate_limits.widget_messages' => 1]);
        [$visitor, $headers] = $this->visitorWithHeaders();

        $this->postJson('/api/v1/widget/messages', ['body' => 'x', 'client_message_id' => fake()->uuid()], $this->widgetHeaders('wrong'))->assertUnauthorized();

        $this->postJson('/api/v1/widget/messages', ['body' => 'x', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();
        $this->assertNotNull($visitor);
        $this->assertInstanceOf(Visitor::class, $visitor);
    }
}
