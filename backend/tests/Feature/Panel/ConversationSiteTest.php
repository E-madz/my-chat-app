<?php

namespace Tests\Feature\Panel;

use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class ConversationSiteTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    /** @return array<string, array{WorkspaceRole}> */
    public static function roles(): array
    {
        return array_combine(
            array_map(fn ($r) => $r->value, WorkspaceRole::cases()),
            array_map(fn ($r) => [$r], WorkspaceRole::cases()),
        );
    }

    #[DataProvider('roles')]
    public function test_every_role_sees_which_site_a_conversation_is_on_but_never_its_key(WorkspaceRole $role): void
    {
        $member = WorkspaceMember::factory()->create(['role' => $role]);
        $shop = Site::factory()->create(['workspace_id' => $member->workspace_id, 'name' => 'Shop']);
        $blog = Site::factory()->create(['workspace_id' => $member->workspace_id, 'name' => 'Blog']);
        foreach ([$shop, $blog] as $site) {
            Conversation::factory()->create(['visitor_id' => Visitor::factory()->create(['site_id' => $site->id])->id]);
        }

        $response = $this->getJson('/api/v1/panel/conversations', $this->panelHeaders($member))->assertOk();

        $this->assertEqualsCanonicalizing(['Shop', 'Blog'], array_column(array_column($response->json('data'), 'site'), 'name'));
        $this->assertSame([$shop->id, $blog->id], collect($response->json('data'))->pluck('site_id')->sort()->values()->all());
        $this->assertStringNotContainsString($shop->site_key, $response->getContent());
        $this->assertStringNotContainsString($blog->site_key, $response->getContent());
        $this->assertSame(['id', 'name'], array_keys($response->json('data.0.site')));
    }

    public function test_the_list_does_not_run_a_query_per_conversation(): void
    {
        $member = WorkspaceMember::factory()->create();
        $site = Site::factory()->create(['workspace_id' => $member->workspace_id]);
        foreach (range(1, 6) as $i) {
            Conversation::factory()->create(['visitor_id' => Visitor::factory()->create(['site_id' => $site->id])->id]);
        }
        $headers = $this->panelHeaders($member);

        // The first request with a token also records that token's last use; warm up so only the
        // list itself is measured.
        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk();

        DB::enableQueryLog();
        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk();
        $withSix = count(DB::getQueryLog());

        foreach (range(1, 6) as $i) {
            Conversation::factory()->create(['visitor_id' => Visitor::factory()->create(['site_id' => $site->id])->id]);
        }
        DB::flushQueryLog();
        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk();

        $this->assertSame($withSix, count(DB::getQueryLog()), 'the number of queries must not grow with the number of conversations');
    }
}
