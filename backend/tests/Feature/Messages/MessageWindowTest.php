<?php

namespace Tests\Feature\Messages;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class MessageWindowTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    private WorkspaceMember $member;

    private Conversation $conversation;

    /** @var array<string, string> */
    private array $panel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = WorkspaceMember::factory()->create();
        $this->conversation = Conversation::factory()->create(['workspace_id' => $this->member->workspace_id]);
        $this->panel = $this->panelHeaders($this->member);
    }

    /** Messages "m1" ... "mN", numbered 1..N. */
    private function conversationWith(int $count, ?Conversation $conversation = null): void
    {
        $conversation ??= $this->conversation;

        foreach (range(1, $count) as $n) {
            Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'seq' => $n, 'body' => "m{$n}"]);
        }
    }

    private function panelWindow(string $query = '', ?Conversation $conversation = null)
    {
        $conversation ??= $this->conversation;

        return $this->getJson("/api/v1/panel/conversations/{$conversation->id}/messages{$query}", $this->panel);
    }

    private function bodies($response): array
    {
        return array_column($response->json('data'), 'body');
    }

    public function test_the_latest_fifty_come_back_oldest_first_with_a_flag_for_more(): void
    {
        $this->conversationWith(120);

        $response = $this->panelWindow()->assertOk();

        $this->assertCount(50, $response->json('data'));
        $this->assertSame('m71', $response->json('data.0.body'));
        $this->assertSame('m120', $response->json('data.49.body'));
        $this->assertTrue($response->json('meta.has_more_before'));
        $this->assertSame(120, $response->json('meta.last_seq'));
    }

    public function test_a_short_conversation_has_nothing_more_before_it(): void
    {
        $this->conversationWith(3);

        $response = $this->panelWindow()->assertOk();

        $this->assertSame(['m1', 'm2', 'm3'], $this->bodies($response));
        $this->assertFalse($response->json('meta.has_more_before'));
    }

    public function test_exactly_a_full_page_does_not_claim_there_is_more(): void
    {
        $this->conversationWith(50);

        $this->assertFalse($this->panelWindow()->json('meta.has_more_before'));
    }

    public function test_one_more_than_a_page_does(): void
    {
        $this->conversationWith(51);

        $response = $this->panelWindow();

        $this->assertSame('m2', $response->json('data.0.body'));
        $this->assertTrue($response->json('meta.has_more_before'));
    }

    public function test_walking_back_with_before_seq_reaches_the_beginning_without_overlap(): void
    {
        $this->conversationWith(120);
        $all = [];

        $page = $this->panelWindow();
        $all = [...$this->bodies($page)];
        $guard = 0;
        while ($page->json('meta.has_more_before') && $guard++ < 10) {
            $page = $this->panelWindow('?before_seq='.$page->json('data.0.seq'));
            $all = [...$this->bodies($page), ...$all];
        }

        $this->assertSame(array_map(fn ($n) => "m{$n}", range(1, 120)), $all, 'every message exactly once, in order');
        $this->assertSame(2, $guard, '120 messages = the latest page plus two steps back (21-70, then 1-20)');
    }

    public function test_before_seq_and_limit_select_the_expected_window(): void
    {
        $this->conversationWith(30);

        $response = $this->panelWindow('?before_seq=11&limit=4')->assertOk();

        $this->assertSame(['m7', 'm8', 'm9', 'm10'], $this->bodies($response));
        $this->assertTrue($response->json('meta.has_more_before'));
        $this->assertSame(['m1', 'm2'], $this->bodies($this->panelWindow('?before_seq=3')));
        $this->assertSame([], $this->bodies($this->panelWindow('?before_seq=1')));
    }

    public function test_after_seq_returns_what_was_missed_oldest_first(): void
    {
        $this->conversationWith(10);

        $response = $this->panelWindow('?after_seq=7')->assertOk();

        $this->assertSame(['m8', 'm9', 'm10'], $this->bodies($response));
        $this->assertFalse($response->json('meta.has_more_after'));
        $this->assertSame(10, $response->json('meta.last_seq'));
        $this->assertSame([], $this->bodies($this->panelWindow('?after_seq=10')), 'nothing newer');
        $this->assertCount(10, $this->panelWindow('?after_seq=0')->json('data'));
    }

    public function test_catching_up_in_pages_flags_when_there_is_more(): void
    {
        $this->conversationWith(25);

        $first = $this->panelWindow('?after_seq=0&limit=10');
        $second = $this->panelWindow('?after_seq='.$first->json('data.9.seq').'&limit=10');
        $third = $this->panelWindow('?after_seq='.$second->json('data.9.seq').'&limit=10');

        $this->assertTrue($first->json('meta.has_more_after'));
        $this->assertTrue($second->json('meta.has_more_after'));
        $this->assertFalse($third->json('meta.has_more_after'));
        $this->assertSame(['m21', 'm22', 'm23', 'm24', 'm25'], $this->bodies($third));
    }

    public function test_the_query_is_validated(): void
    {
        $this->conversationWith(3);

        foreach (['?before_seq=0', '?before_seq=-3', '?before_seq=abc', '?after_seq=-1', '?after_seq=x', '?limit=0', '?limit=101', '?limit=abc', '?before_seq=2&after_seq=1'] as $query) {
            $this->panelWindow($query)->assertUnprocessable();
        }

        $this->panelWindow('?limit=100')->assertOk();
        $this->panelWindow('?limit=1')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_window_never_leaks_into_a_conversation_it_does_not_belong_to(): void
    {
        $this->conversationWith(5);
        $other = Conversation::factory()->create(['workspace_id' => $this->member->workspace_id]);
        $this->conversationWith(2, $other);

        $this->assertCount(5, $this->panelWindow()->json('data'));
        $this->assertCount(2, $this->panelWindow('', $other)->json('data'));
    }

    public function test_another_workspaces_conversation_is_not_found(): void
    {
        $foreign = Conversation::factory()->create();
        $this->conversationWith(2, $foreign);

        $this->panelWindow('', $foreign)->assertNotFound();
        $this->panelWindow('?before_seq=2', $foreign)->assertNotFound();
        $this->panelWindow('?after_seq=0', $foreign)->assertNotFound();
    }

    public function test_the_operator_view_names_the_authors_without_a_query_per_message(): void
    {
        $author = WorkspaceMember::factory()->create(['workspace_id' => $this->member->workspace_id, 'name' => 'Alice']);
        foreach (range(1, 6) as $n) {
            Message::factory()->create(['conversation_id' => $this->conversation->id, 'sender_type' => 'operator', 'workspace_member_id' => $author->id, 'seq' => $n]);
        }
        $this->panelWindow(); // warm up: the first request with a token also records its use

        DB::enableQueryLog();
        $few = $this->panelWindow('?limit=2')->assertJsonPath('data.0.sender.name', 'Alice');
        $queriesFew = count(DB::getQueryLog());
        DB::flushQueryLog();
        $many = $this->panelWindow('?limit=6');
        $queriesMany = count(DB::getQueryLog());

        $this->assertSame($queriesFew, $queriesMany, 'the number of queries must not grow with the number of messages');
        $this->assertCount(6, $many->json('data'));
        $this->assertNotNull($few);
    }

    // ---- the visitor's side --------------------------------------------------------------------------

    public function test_the_widget_gets_the_latest_page_with_a_flag_and_the_counter_on_load(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $conversation = Conversation::factory()->create(['visitor_id' => $visitor->id]);
        $this->conversationWith(70, $conversation);

        $response = $this->getJson('/api/v1/widget/conversation', $headers)->assertOk();

        $this->assertCount(50, $response->json('data.messages'));
        $this->assertSame('m21', $response->json('data.messages.0.body'));
        $this->assertTrue($response->json('data.has_more_before'));
        $this->assertSame(70, $response->json('data.last_seq'));
    }

    public function test_the_widget_can_page_back_and_catch_up_in_its_own_conversation(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $conversation = Conversation::factory()->create(['visitor_id' => $visitor->id]);
        $this->conversationWith(30, $conversation);

        $earlier = $this->getJson('/api/v1/widget/messages?before_seq=11&limit=3', $headers)->assertOk();
        $later = $this->getJson('/api/v1/widget/messages?after_seq=28', $headers)->assertOk();

        $this->assertSame(['m8', 'm9', 'm10'], array_column($earlier->json('data'), 'body'));
        $this->assertTrue($earlier->json('meta.has_more_before'));
        $this->assertSame(['m29', 'm30'], array_column($later->json('data'), 'body'));
        $this->assertFalse($later->json('meta.has_more_after'));
    }

    public function test_the_widget_window_has_the_minimal_visitor_shape(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $conversation = Conversation::factory()->create(['visitor_id' => $visitor->id]);
        $author = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id, 'name' => 'Alice Secret']);
        Message::factory()->create(['conversation_id' => $conversation->id, 'sender_type' => 'operator', 'workspace_member_id' => $author->id, 'seq' => 1, 'client_message_id' => 'operators-private-id']);

        $response = $this->getJson('/api/v1/widget/messages?after_seq=0', $headers)->assertOk();

        $this->assertSame(['id', 'conversation_id', 'seq', 'sender_type', 'client_message_id', 'body', 'created_at'], array_keys($response->json('data.0')));
        $this->assertNull($response->json('data.0.client_message_id'));
        $this->assertStringNotContainsString('Alice Secret', $response->getContent());
        $this->assertStringNotContainsString('operators-private-id', $response->getContent());
    }

    public function test_a_visitor_sees_only_their_own_conversation_and_none_means_empty(): void
    {
        $site = Site::factory()->create();
        [$alice, $aliceHeaders] = $this->visitorWithHeaders($site);
        [, $bobHeaders] = $this->visitorWithHeaders($site);
        $conversation = Conversation::factory()->create(['visitor_id' => $alice->id]);
        $this->conversationWith(3, $conversation);

        $this->assertCount(3, $this->getJson('/api/v1/widget/messages?after_seq=0', $aliceHeaders)->json('data'));
        $this->getJson('/api/v1/widget/messages?after_seq=0', $bobHeaders)->assertOk()->assertExactJson(['data' => [], 'meta' => ['has_more_before' => false, 'last_seq' => 0]]);
    }

    public function test_the_widget_window_is_authenticated_origin_checked_and_validated(): void
    {
        [, $headers] = $this->visitorWithHeaders();
        [, $token] = Visitor::issueFor(Site::factory()->create());

        $this->getJson('/api/v1/widget/messages', $this->widgetHeaders())->assertUnauthorized();
        $this->getJson('/api/v1/widget/messages', $this->widgetHeaders($token, 'https://evil.test'))->assertForbidden();
        $this->getJson('/api/v1/widget/messages?limit=101', $headers)->assertUnprocessable();
        $this->getJson('/api/v1/widget/messages?before_seq=2&after_seq=1', $headers)->assertUnprocessable();
    }
}
