<?php

namespace Tests\Feature\Widget;

use App\Events\MessageSent;
use App\Events\VisitorUpdated;
use App\Models\Site;
use App\Models\Visitor;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class VisitorIdentityTest extends TestCase
{
    use InteractsWithWidget, RefreshDatabase;

    private function openSession(Site $site, array $payload = [], array $server = [], array $headers = [])
    {
        return $this->withServerVariables($server)->postJson(
            '/api/v1/widget/session',
            ['site_key' => $site->site_key, ...$payload],
            [...$this->widgetHeaders(), ...$headers],
        );
    }

    public function test_the_session_records_who_the_visitor_is(): void
    {
        $site = Site::factory()->create();

        $response = $this->openSession(
            $site,
            ['page_url' => 'https://shop.example.com/pricing?plan=pro'],
            ['REMOTE_ADDR' => '203.0.113.7'],
            ['User-Agent' => 'Mozilla/5.0 TestBrowser'],
        )->assertCreated();

        $visitor = Visitor::findOrFail($response->json('data.visitor_id'));

        $this->assertSame('203.0.113.7', $visitor->ip_address);
        $this->assertSame('Mozilla/5.0 TestBrowser', $visitor->user_agent);
        $this->assertSame('https://shop.example.com/pricing?plan=pro', $visitor->initial_url);
        $this->assertNotNull($visitor->last_seen_at);
    }

    public function test_the_page_url_is_optional(): void
    {
        $response = $this->openSession(Site::factory()->create())->assertCreated();

        $this->assertNull(Visitor::findOrFail($response->json('data.visitor_id'))->initial_url);
    }

    public function test_the_user_agent_is_truncated_to_fit_its_column(): void
    {
        $response = $this->openSession(Site::factory()->create(), headers: ['User-Agent' => str_repeat('a', 400)])->assertCreated();

        $this->assertSame(255, strlen(Visitor::findOrFail($response->json('data.visitor_id'))->user_agent));
    }

    public function test_an_ipv6_address_fits_the_ip_column(): void
    {
        $address = '2001:0db8:85a3:0000:0000:8a2e:0370:7334';

        $response = $this->openSession(Site::factory()->create(), server: ['REMOTE_ADDR' => $address])->assertCreated();

        $this->assertSame($address, Visitor::findOrFail($response->json('data.visitor_id'))->ip_address);
    }

    public function test_it_rejects_an_invalid_page_url(): void
    {
        $site = Site::factory()->create();

        foreach (['javascript:alert(1)', 'not a url', 'ftp://example.com/file', 'https://example.com/'.str_repeat('a', 2100)] as $url) {
            $this->openSession($site, ['page_url' => $url])->assertUnprocessable()->assertJsonValidationErrors('page_url');
        }

        $this->assertDatabaseCount('visitors', 0);
    }

    public function test_activity_is_recorded_at_most_once_per_interval(): void
    {
        Event::fake([MessageSent::class]);
        [$visitor, $headers] = $this->visitorWithHeaders();
        $recent = now()->subMinute()->startOfSecond();
        $visitor->forceFill(['last_seen_at' => $recent])->save();

        $this->getJson('/api/v1/widget/conversation', $headers)->assertOk();
        $this->assertEquals($recent, $visitor->fresh()->last_seen_at);

        $visitor->forceFill(['last_seen_at' => now()->subMinutes(10)])->save();
        $updatedAt = $visitor->fresh()->updated_at;

        $this->getJson('/api/v1/widget/conversation', $headers)->assertOk();

        $fresh = $visitor->fresh();
        $this->assertTrue($fresh->last_seen_at->gt(now()->subMinute()));
        $this->assertEquals($updatedAt, $fresh->updated_at, 'presence must not bump updated_at');
    }

    public function test_a_token_idle_for_less_than_the_ttl_still_works(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['last_seen_at' => now()->subDays(29)])->save();

        $this->getJson('/api/v1/widget/conversation', $headers)->assertOk();
    }

    public function test_a_token_idle_for_longer_than_the_ttl_is_rejected(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['last_seen_at' => now()->subDays(31)])->save();

        $this->getJson('/api/v1/widget/conversation', $headers)->assertUnauthorized();
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $headers)->assertUnauthorized();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_the_ttl_falls_back_to_creation_time_when_never_seen(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['last_seen_at' => null, 'created_at' => now()->subDays(31)])->save();

        $this->getJson('/api/v1/widget/conversation', $headers)->assertUnauthorized();
    }

    public function test_the_ttl_is_configurable(): void
    {
        config(['chat.visitor_token_ttl_days' => 7]);
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['last_seen_at' => now()->subDays(8)])->save();

        $this->getJson('/api/v1/widget/conversation', $headers)->assertUnauthorized();
    }

    public function test_the_visitor_can_set_and_clear_their_name_and_email(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();

        $this->patchJson('/api/v1/widget/visitor', ['name' => 'Sara', 'email' => 'sara@example.com'], $headers)
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $visitor->id, 'name' => 'Sara', 'email' => 'sara@example.com']]);

        $this->assertSame('Sara', $visitor->fresh()->name);

        $this->patchJson('/api/v1/widget/visitor', ['name' => null, 'email' => null], $headers)->assertOk();

        $this->assertNull($visitor->fresh()->name);
        $this->assertNull($visitor->fresh()->email);
    }

    public function test_a_partial_update_keeps_the_other_field(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['name' => 'Sara', 'email' => 'sara@example.com'])->save();

        $this->patchJson('/api/v1/widget/visitor', ['name' => 'Sarah'], $headers)->assertOk();

        $this->assertSame('Sarah', $visitor->fresh()->name);
        $this->assertSame('sara@example.com', $visitor->fresh()->email);
    }

    public function test_the_profile_is_validated(): void
    {
        [, $headers] = $this->visitorWithHeaders();

        $this->patchJson('/api/v1/widget/visitor', ['name' => str_repeat('a', 51)], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson('/api/v1/widget/visitor', ['email' => 'not-an-email'], $headers)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patchJson('/api/v1/widget/visitor', ['name' => str_repeat('a', 50)], $headers)->assertOk();
    }

    public function test_the_visitor_cannot_change_server_recorded_fields(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['ip_address' => '203.0.113.7'])->save();

        $this->patchJson('/api/v1/widget/visitor', [
            'ip_address' => '10.0.0.1',
            'site_id' => 999,
            'workspace_id' => 999,
            'token_hash' => 'x',
        ], $headers)->assertOk();

        $fresh = $visitor->fresh();
        $this->assertSame('203.0.113.7', $fresh->ip_address);
        $this->assertSame($visitor->site_id, $fresh->site_id);
        $this->assertSame($visitor->workspace_id, $fresh->workspace_id);
        $this->assertSame($visitor->token_hash, $fresh->token_hash);
    }

    public function test_updating_the_profile_requires_a_token(): void
    {
        $this->patchJson('/api/v1/widget/visitor', ['name' => 'Sara'], $this->widgetHeaders())->assertUnauthorized();
    }

    public function test_the_conversation_endpoint_returns_the_profile_and_public_realtime_settings(): void
    {
        config(['chat.realtime' => ['key' => 'pub-key', 'host' => 'ws.example.com', 'port' => 443, 'scheme' => 'https']]);
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['name' => 'Sara'])->save();

        $this->getJson('/api/v1/widget/conversation', $headers)
            ->assertOk()
            ->assertJsonPath('data.visitor', ['id' => $visitor->id, 'name' => 'Sara', 'email' => null])
            ->assertJsonPath('data.realtime', ['key' => 'pub-key', 'host' => 'ws.example.com', 'port' => 443, 'scheme' => 'https'])
            ->assertJsonMissingPath('data.realtime.secret');
    }

    public function test_operators_are_told_when_a_visitor_changes_their_profile(): void
    {
        Event::fake([VisitorUpdated::class]);
        [$visitor, $headers] = $this->visitorWithHeaders();

        $this->patchJson('/api/v1/widget/visitor', ['name' => 'Sara', 'email' => 'sara@example.com'], $headers)->assertOk();

        Event::assertDispatchedTimes(VisitorUpdated::class, 1);
        Event::assertDispatched(VisitorUpdated::class, fn (VisitorUpdated $e) => $e->visitor->is($visitor) && $e->visitor->name === 'Sara');
    }

    public function test_nothing_is_broadcast_when_nothing_changed(): void
    {
        Event::fake([VisitorUpdated::class]);
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['name' => 'Sara'])->save();

        $this->patchJson('/api/v1/widget/visitor', ['name' => 'Sara'], $headers)->assertOk();
        $this->patchJson('/api/v1/widget/visitor', [], $headers)->assertOk();

        Event::assertNotDispatched(VisitorUpdated::class);
    }

    public function test_recording_activity_is_not_mistaken_for_a_profile_change(): void
    {
        // A stale last_seen_at makes the request record activity before the profile is saved.
        Event::fake([VisitorUpdated::class]);
        [$visitor, $headers] = $this->visitorWithHeaders();
        $visitor->forceFill(['name' => 'Sara', 'last_seen_at' => now()->subMinutes(10)])->save();
        $updatedAt = $visitor->fresh()->updated_at;

        $this->patchJson('/api/v1/widget/visitor', ['name' => 'Sara'], $headers)->assertOk();

        Event::assertNotDispatched(VisitorUpdated::class);
        $this->assertTrue($visitor->fresh()->last_seen_at->gt(now()->subMinute()), 'activity should still be recorded');
        $this->assertEquals($updatedAt, $visitor->fresh()->updated_at);
    }

    public function test_nothing_is_broadcast_for_an_invalid_update(): void
    {
        Event::fake([VisitorUpdated::class]);
        [, $headers] = $this->visitorWithHeaders();

        $this->patchJson('/api/v1/widget/visitor', ['email' => 'nope'], $headers)->assertUnprocessable();

        Event::assertNotDispatched(VisitorUpdated::class);
    }

    public function test_the_visitor_update_goes_to_the_workspace_channel_only(): void
    {
        [$visitor] = $this->visitorWithHeaders();
        $visitor->forceFill(['name' => 'Sara', 'ip_address' => '203.0.113.7'])->save();
        $event = new VisitorUpdated($visitor);

        // The payload carries the IP address, so it must never be sent to the visitor's own channel.
        $this->assertEquals([new PrivateChannel("workspace.{$visitor->workspace_id}")], $event->broadcastOn());
        $this->assertSame('visitor.updated', $event->broadcastAs());
        $this->assertSame('Sara', $event->broadcastWith()['visitor']['name']);
        $this->assertSame('203.0.113.7', $event->broadcastWith()['visitor']['ip_address']);
        $this->assertArrayNotHasKey('token_hash', $event->broadcastWith()['visitor']);
    }
}
