<?php

namespace Tests\Feature\Widget;

use App\Models\Site;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use InteractsWithWidget, RefreshDatabase;

    public function test_it_issues_a_visitor_token_and_stores_only_its_hash(): void
    {
        $site = Site::factory()->create();

        $response = $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders());

        $response->assertCreated()->assertJsonStructure(['data' => ['visitor_id', 'token']]);

        $token = $response->json('data.token');
        $visitor = Visitor::findOrFail($response->json('data.visitor_id'));

        $this->assertSame($site->id, $visitor->site_id);
        $this->assertSame($site->workspace_id, $visitor->workspace_id);
        $this->assertSame(Visitor::hashToken($token), $visitor->token_hash);
        $this->assertNotSame($token, $visitor->token_hash);
    }

    public function test_it_rejects_an_unknown_site_key(): void
    {
        $this->postJson('/api/v1/widget/session', ['site_key' => 'nope'], $this->widgetHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('site_key');

        $this->assertDatabaseCount('visitors', 0);
    }

    public function test_it_requires_a_site_key(): void
    {
        $this->postJson('/api/v1/widget/session', [], $this->widgetHeaders())->assertUnprocessable()->assertJsonValidationErrors('site_key');
    }
}
