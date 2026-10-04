<?php

namespace Tests\Feature\Panel;

use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class SiteApiTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create();
    }

    private function member(WorkspaceRole $role): WorkspaceMember
    {
        return WorkspaceMember::factory()->create(['workspace_id' => $this->workspace->id, 'role' => $role]);
    }

    private function site(array $attributes = []): Site
    {
        return Site::factory()->create(['workspace_id' => $this->workspace->id, ...$attributes]);
    }

    /** @return array<string, array{WorkspaceRole, bool}> */
    public static function roles(): array
    {
        return [
            'owner' => [WorkspaceRole::Owner, true],
            'admin' => [WorkspaceRole::Admin, true],
            'operator' => [WorkspaceRole::Operator, false],
        ];
    }

    // ---- who may manage sites ------------------------------------------------------------------

    #[DataProvider('roles')]
    public function test_only_owners_and_admins_manage_sites(WorkspaceRole $role, bool $allowed): void
    {
        $headers = $this->panelHeaders($this->member($role));
        $site = $this->site(['name' => 'Before']);
        $count = fn () => Site::count();

        $this->getJson('/api/v1/panel/sites', $headers)->assertStatus($allowed ? 200 : 403);
        $this->postJson('/api/v1/panel/sites', ['name' => 'Created'], $headers)->assertStatus($allowed ? 201 : 403);
        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['name' => 'After'], $headers)->assertStatus($allowed ? 200 : 403);
        $this->deleteJson('/api/v1/panel/sites/'.$this->site()->id, [], $headers)->assertStatus($allowed ? 204 : 403);

        $this->assertSame($allowed ? 'After' : 'Before', $site->fresh()->name);
        $this->assertSame($allowed ? 2 : 2, $count());
    }

    public function test_an_operator_never_sees_a_site_key(): void
    {
        $site = $this->site();
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Operator));

        foreach ([
            $this->getJson('/api/v1/panel/sites', $headers),
            $this->patchJson("/api/v1/panel/sites/{$site->id}", ['name' => 'x'], $headers),
        ] as $response) {
            $response->assertForbidden();
            $this->assertStringNotContainsString($site->site_key, $response->getContent());
        }
    }

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/v1/panel/sites')->assertUnauthorized();
        $this->postJson('/api/v1/panel/sites', ['name' => 'x'])->assertUnauthorized();
    }

    // ---- listing -------------------------------------------------------------------------------

    public function test_it_lists_only_the_workspaces_sites_with_their_conversation_counts(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Admin));
        $busy = $this->site(['name' => 'Busy']);
        $quiet = $this->site(['name' => 'Quiet']);
        $visitor = Visitor::factory()->create(['site_id' => $busy->id]);
        // A visitor has at most one non-closed conversation, so the second one is closed.
        Conversation::factory()->create(['visitor_id' => $visitor->id]);
        Conversation::factory()->create(['visitor_id' => $visitor->id, 'status' => 'closed']);
        $foreign = Site::factory()->create(['name' => 'Foreign']);

        $response = $this->getJson('/api/v1/panel/sites', $headers)->assertOk();

        $byName = collect($response->json('data'))->keyBy('name');
        $this->assertSame(['Busy', 'Quiet'], $byName->keys()->all());
        $this->assertSame(2, $byName['Busy']['conversations_count']);
        $this->assertSame(0, $byName['Quiet']['conversations_count']);
        $this->assertStringNotContainsString($foreign->site_key, $response->getContent());
        $this->assertNotNull($quiet);
    }

    // ---- creating ------------------------------------------------------------------------------

    public function test_a_site_is_created_in_the_creators_workspace_with_a_generated_key(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $other = Workspace::factory()->create();

        $one = $this->postJson('/api/v1/panel/sites', [
            'name' => 'Shop',
            'allowed_origins' => ['https://shop.example.com'],
            'workspace_id' => $other->id,
            'site_key' => 'chosen-by-the-client',
        ], $headers)->assertCreated();
        $two = $this->postJson('/api/v1/panel/sites', ['name' => 'Blog'], $headers)->assertCreated();

        $this->assertSame($this->workspace->id, Site::findOrFail($one->json('data.id'))->workspace_id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $one->json('data.site_key'));
        $this->assertNotSame('chosen-by-the-client', $one->json('data.site_key'));
        $this->assertNotSame($one->json('data.site_key'), $two->json('data.site_key'));
        $this->assertSame([], $two->json('data.allowed_origins'), 'a site starts switched off unless origins are given');
    }

    public function test_a_new_site_works_for_the_widget_from_its_origin_and_only_that_origin(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $key = $this->postJson('/api/v1/panel/sites', ['name' => 'Shop', 'allowed_origins' => ['https://shop.example.com']], $headers)
            ->assertCreated()->json('data.site_key');

        $this->postJson('/api/v1/widget/session', ['site_key' => $key], $this->widgetHeaders(origin: 'https://shop.example.com'))->assertCreated();
        $this->postJson('/api/v1/widget/session', ['site_key' => $key], $this->widgetHeaders(origin: 'https://evil.test'))->assertForbidden();
    }

    public function test_creation_is_validated(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));

        $this->postJson('/api/v1/panel/sites', [], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/panel/sites', ['name' => str_repeat('a', 51)], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/panel/sites', ['name' => str_repeat('a', 50)], $headers)->assertCreated();
        $this->assertDatabaseCount('sites', 1);
    }

    public function test_origins_are_validated(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $bad = [
            'shop.example.com' => 'no scheme',
            'https://shop.example.com/' => 'trailing slash',
            'https://shop.example.com/page' => 'path',
            'ftp://shop.example.com' => 'wrong scheme',
            'https://*.com' => 'wildcard on a bare TLD',
            'https://*' => 'wildcard host',
            '*' => 'wildcard',
            'null' => 'literal null',
            '' => 'empty',
            'https://user@shop.example.com' => 'userinfo',
        ];

        foreach ($bad as $origin => $why) {
            $this->postJson('/api/v1/panel/sites', ['name' => 'Shop', 'allowed_origins' => [$origin]], $headers)
                ->assertUnprocessable($why)
                ->assertJsonValidationErrorFor('allowed_origins.0');
        }

        $this->postJson('/api/v1/panel/sites', ['name' => 'Shop', 'allowed_origins' => 'https://shop.example.com'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('allowed_origins');
        $this->postJson('/api/v1/panel/sites', ['name' => 'Shop', 'allowed_origins' => [['x']]], $headers)
            ->assertUnprocessable();
        $this->postJson('/api/v1/panel/sites', ['name' => 'Shop', 'allowed_origins' => array_map(fn ($i) => "https://s{$i}.example.com", range(1, 21))], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('allowed_origins');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_good_origins_are_accepted_and_stored_normalised(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));

        $response = $this->postJson('/api/v1/panel/sites', ['name' => 'Shop', 'allowed_origins' => [
            ' HTTPS://Shop.Example.com ',
            'https://shop.example.com',
            'https://*.example.org',
            'http://localhost:5174',
        ]], $headers)->assertCreated();

        $this->assertSame(
            ['https://shop.example.com', 'https://*.example.org', 'http://localhost:5174'],
            $response->json('data.allowed_origins'),
            'trimmed, lower-cased, de-duplicated',
        );
    }

    public function test_twenty_origins_are_the_maximum(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));

        $this->postJson('/api/v1/panel/sites', ['name' => 'Shop', 'allowed_origins' => array_map(fn ($i) => "https://s{$i}.example.com", range(1, 20))], $headers)
            ->assertCreated();
    }

    // ---- updating ------------------------------------------------------------------------------

    public function test_origins_and_name_can_be_changed_and_take_effect_at_once(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Admin));
        $site = $this->site(['allowed_origins' => ['https://old.example.com']]);
        $session = fn (string $origin) => $this->postJson('/api/v1/widget/session', ['site_key' => $site->site_key], $this->widgetHeaders(origin: $origin));

        $session('https://old.example.com')->assertCreated();
        $session('https://new.example.com')->assertForbidden();

        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['allowed_origins' => ['https://new.example.com']], $headers)
            ->assertOk()
            ->assertJsonPath('data.allowed_origins', ['https://new.example.com']);

        $session('https://old.example.com')->assertForbidden();
        $session('https://new.example.com')->assertCreated();

        // Emptying the list switches the site off.
        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['allowed_origins' => []], $headers)->assertOk()->assertJsonPath('data.allowed_origins', []);
        $session('https://new.example.com')->assertForbidden();
    }

    public function test_a_partial_update_keeps_the_rest(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Admin));
        $site = $this->site(['name' => 'Keep', 'allowed_origins' => ['https://keep.example.com']]);

        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['name' => 'Renamed'], $headers)->assertOk();
        $this->assertSame(['https://keep.example.com'], $site->fresh()->allowed_origins);

        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['allowed_origins' => ['https://other.example.com']], $headers)->assertOk();
        $this->assertSame('Renamed', $site->fresh()->name);
    }

    public function test_the_key_and_workspace_of_a_site_never_change(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $site = $this->site();
        $key = $site->site_key;
        $other = Workspace::factory()->create();

        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['name' => 'Same', 'site_key' => 'new-key', 'workspace_id' => $other->id], $headers)->assertOk();

        $this->assertSame($key, $site->fresh()->site_key);
        $this->assertSame($this->workspace->id, $site->fresh()->workspace_id);
    }

    public function test_updates_are_validated(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $site = $this->site(['name' => 'Fine', 'allowed_origins' => ['https://fine.example.com']]);

        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['name' => ''], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['name' => str_repeat('a', 51)], $headers)->assertUnprocessable();
        $this->patchJson("/api/v1/panel/sites/{$site->id}", ['allowed_origins' => ['nonsense']], $headers)->assertUnprocessable();

        $this->assertSame('Fine', $site->fresh()->name);
        $this->assertSame(['https://fine.example.com'], $site->fresh()->allowed_origins);
    }

    // ---- deleting ------------------------------------------------------------------------------

    public function test_a_site_without_conversations_can_be_deleted(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $site = $this->site();
        Visitor::factory()->create(['site_id' => $site->id]); // an anonymous visit that never chatted

        $this->deleteJson("/api/v1/panel/sites/{$site->id}", [], $headers)->assertNoContent();

        $this->assertModelMissing($site);
        $this->assertDatabaseCount('visitors', 0);
    }

    public function test_a_site_with_conversations_is_refused_with_a_conflict(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $site = $this->site();
        $conversation = Conversation::factory()->create(['visitor_id' => Visitor::factory()->create(['site_id' => $site->id])->id]);

        $this->deleteJson("/api/v1/panel/sites/{$site->id}", [], $headers)
            ->assertStatus(409)
            ->assertJsonPath('message', 'This site has conversations and cannot be deleted. Clear its allowed origins to switch it off.');

        $this->assertModelExists($site);
        $this->assertModelExists($conversation);
    }

    // ---- other workspaces ----------------------------------------------------------------------

    #[DataProvider('roles')]
    public function test_sites_of_other_workspaces_do_not_exist_for_any_role(WorkspaceRole $role): void
    {
        $headers = $this->panelHeaders($this->member($role));
        $foreign = Site::factory()->create(['name' => 'Untouched']);

        $this->patchJson("/api/v1/panel/sites/{$foreign->id}", ['name' => 'Hacked'], $headers)->assertNotFound();
        $this->patchJson("/api/v1/panel/sites/{$foreign->id}", ['allowed_origins' => ['https://evil.test']], $headers)->assertNotFound();
        $this->deleteJson("/api/v1/panel/sites/{$foreign->id}", [], $headers)->assertNotFound();
        $this->patchJson('/api/v1/panel/sites/999999', ['name' => 'x'], $headers)->assertNotFound();

        $this->assertSame('Untouched', $foreign->fresh()->name);
        $this->assertModelExists($foreign);
    }
}
