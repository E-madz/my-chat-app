<?php

namespace Tests\Feature\Conversations;

use App\Events\ConversationUpdated;
use App\Events\ConversationUpdatedForVisitor;
use App\Events\MessageSent;
use App\Events\MessageSentToVisitor;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class ReadCursorTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    /** A conversation with `$visitor` visitor messages and `$operator` operator replies, interleaved visitor-first. */
    private function conversation(WorkspaceMember $member, int $visitor, int $operator = 0): Conversation
    {
        $c = Conversation::factory()->create(['workspace_id' => $member->workspace_id, 'team_read_seq' => 0]);
        for ($i = 0; $i < $visitor; $i++) {
            Message::factory()->fromVisitor()->create(['conversation_id' => $c->id]);
        }
        for ($i = 0; $i < $operator; $i++) {
            Message::factory()->create(['conversation_id' => $c->id, 'sender_type' => 'operator', 'workspace_member_id' => $member->id]);
        }

        return $c->refresh();
    }

    private function read(WorkspaceMember $member, Conversation $c, int $seq)
    {
        return $this->postJson("/api/v1/panel/conversations/{$c->id}/read", ['seq' => $seq], $this->panelHeaders($member));
    }

    public function test_unread_counts_only_visitor_messages_after_the_teams_cursor(): void
    {
        $member = WorkspaceMember::factory()->create();
        $c = $this->conversation($member, visitor: 3, operator: 2); // seq 1-3 visitor, 4-5 operator

        $this->assertSame(3, $c->unreadCount(), "the operator's own replies are never unread");

        $this->read($member, $c, 2)->assertOk()->assertJsonPath('data.unread_count', 1)->assertJsonPath('data.team_read_seq', 2);
        $this->read($member, $c, 5)->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_the_listing_carries_unread_counts_without_a_query_per_conversation(): void
    {
        $member = WorkspaceMember::factory()->create();
        $two = $this->conversation($member, 2, operator: 3);
        $this->conversation($member, 4);
        $headers = $this->panelHeaders($member);
        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk(); // warm-up (token bookkeeping)

        DB::enableQueryLog();
        $data = $this->getJson('/api/v1/panel/conversations', $headers)->assertOk()->json('data');
        $withTwo = count(DB::getQueryLog());

        foreach (range(1, 6) as $_) {
            $this->conversation($member, 1);
        }
        DB::flushQueryLog();
        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk();
        $withEight = count(DB::getQueryLog());

        $this->assertSame($withTwo, $withEight, 'the number of queries must not grow with the number of conversations');
        $this->assertSame(2, collect($data)->firstWhere('id', $two->id)['unread_count']);
        $this->assertEqualsCanonicalizing([2, 4], array_column($data, 'unread_count'));
    }

    public function test_the_cursor_never_moves_backwards_and_is_clamped_to_the_last_message(): void
    {
        $member = WorkspaceMember::factory()->create();
        $c = $this->conversation($member, 3);

        $this->read($member, $c, 99)->assertOk()->assertJsonPath('data.team_read_seq', 3);
        $this->read($member, $c, 1)->assertOk()->assertJsonPath('data.team_read_seq', 3);
        $this->assertSame(3, $c->fresh()->team_read_seq);
    }

    public function test_reading_validates_the_cursor(): void
    {
        $member = WorkspaceMember::factory()->create();
        $c = $this->conversation($member, 1);

        $this->postJson("/api/v1/panel/conversations/{$c->id}/read", [], $this->panelHeaders($member))->assertStatus(422)->assertJsonValidationErrors('seq');
        $this->read($member, $c, -1)->assertStatus(422);
        $this->postJson("/api/v1/panel/conversations/{$c->id}/read", ['seq' => 'abc'], $this->panelHeaders($member))->assertStatus(422);
    }

    public function test_reading_something_new_tells_everyone_and_reading_nothing_new_tells_no_one(): void
    {
        Event::fake([ConversationUpdated::class, ConversationUpdatedForVisitor::class]);
        $member = WorkspaceMember::factory()->create();
        $c = $this->conversation($member, 2);

        $this->read($member, $c, 2)->assertOk();
        Event::assertDispatchedTimes(ConversationUpdated::class, 1);
        Event::assertDispatchedTimes(ConversationUpdatedForVisitor::class, 1);

        $this->read($member, $c, 2)->assertOk();
        $this->read($member, $c, 1)->assertOk();
        Event::assertDispatchedTimes(ConversationUpdated::class, 1);
        Event::assertDispatchedTimes(ConversationUpdatedForVisitor::class, 1);
    }

    public function test_the_visitors_cursor_is_theirs_and_moves_only_forward(): void
    {
        Event::fake([ConversationUpdated::class, ConversationUpdatedForVisitor::class]);
        [$visitor, $widget] = $this->visitorWithHeaders();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id]);
        $c = Conversation::factory()->create(['visitor_id' => $visitor->id]);
        foreach (range(1, 3) as $_) {
            Message::factory()->create(['conversation_id' => $c->id, 'sender_type' => 'operator', 'workspace_member_id' => $member->id]);
        }

        $this->postJson('/api/v1/widget/read', ['seq' => 2], $widget)->assertOk()->assertJsonPath('data.id', $c->id);
        $this->assertSame(2, $c->fresh()->visitor_read_seq);
        $this->assertSame(0, $c->fresh()->team_read_seq, "the visitor reading does not touch the team's cursor");

        $this->postJson('/api/v1/widget/read', ['seq' => 1], $widget)->assertOk();
        $this->assertSame(2, $c->fresh()->visitor_read_seq);

        Event::assertDispatchedTimes(ConversationUpdated::class, 1);
        Event::assertNotDispatched(ConversationUpdatedForVisitor::class);
    }

    public function test_a_visitor_without_a_conversation_just_gets_null(): void
    {
        [, $widget] = $this->visitorWithHeaders();

        $this->postJson('/api/v1/widget/read', ['seq' => 1], $widget)->assertOk()->assertJsonPath('data', null);
    }

    public function test_the_widget_state_leaks_nothing_internal(): void
    {
        [$visitor, $widget] = $this->visitorWithHeaders();
        $c = Conversation::factory()->create(['visitor_id' => $visitor->id, 'team_read_seq' => 0]);
        Message::factory()->fromVisitor()->create(['conversation_id' => $c->id]);

        $this->postJson('/api/v1/widget/read', ['seq' => 0], $widget)->assertOk()
            ->assertJsonPath('data', ['id' => $c->id, 'status' => 'open', 'team_read_seq' => 0]);
    }

    public function test_message_events_carry_the_conversation_state(): void
    {
        $member = WorkspaceMember::factory()->create();
        $c = $this->conversation($member, 2);
        $message = $c->messages()->latest('seq')->first();

        $operatorPayload = (new MessageSent($message))->broadcastWith();
        $visitorPayload = (new MessageSentToVisitor($message))->broadcastWith();

        $this->assertSame(
            ['id', 'status', 'last_seq', 'last_message_at', 'team_read_seq', 'visitor_read_seq', 'unread_count', 'closed_at'],
            array_keys($operatorPayload['conversation']),
        );
        $this->assertSame(2, $operatorPayload['conversation']['unread_count']);
        $this->assertSame(['id', 'status', 'team_read_seq'], array_keys($visitorPayload['conversation']));
    }
}
