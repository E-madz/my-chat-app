<?php

namespace Tests\Feature\Messages;

use App\Enums\ConversationStatus;
use App\Events\MessageSent;
use App\Events\MessageSentToVisitor;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Site;
use App\Models\WorkspaceMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    private const ID = '0a1b2c3d-1111-2222-3333-444455556666';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
    }

    private function send(array $headers, string $body, ?string $id = self::ID)
    {
        return $this->postJson('/api/v1/widget/messages', array_filter(['body' => $body, 'client_message_id' => $id]), $headers);
    }

    // ---- visitors --------------------------------------------------------------------------------

    public function test_a_retry_returns_the_original_message_and_stores_and_broadcasts_nothing_more(): void
    {
        [, $headers] = $this->visitorWithHeaders();

        $first = $this->send($headers, 'Hello')->assertCreated();
        $retry = $this->send($headers, 'Hello')->assertOk();

        $this->assertSame($first->json('data'), $retry->json('data'), 'the retry is the same message, byte for byte');
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame(1, Conversation::sole()->last_seq, 'a retry does not use up a number');
        Event::assertDispatchedTimes(MessageSent::class, 1);
        Event::assertDispatchedTimes(MessageSentToVisitor::class, 1);
    }

    public function test_a_retry_is_recognised_up_front_and_writes_nothing(): void
    {
        // The unique index would also catch a duplicate, but only after attempting the insert (and
        // rolling back). The lookup makes a retry a pure read - even when it arrives after the
        // conversation was closed, when a naive retry would first try to open a new one.
        [, $headers] = $this->visitorWithHeaders();
        $this->send($headers, 'Hello')->assertCreated();
        Conversation::sole()->update(['status' => ConversationStatus::Closed]);

        DB::enableQueryLog();
        $this->send($headers, 'Hello')->assertOk();
        $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => preg_match('/^\s*(insert|update|delete)\s/i', $q) && ! str_contains($q, 'personal_access_tokens') && ! str_contains($q, 'last_seen_at'));

        $this->assertSame([], $writes->values()->all(), 'a retry must not attempt any write');
    }

    public function test_an_operator_retry_writes_nothing_either(): void
    {
        $member = WorkspaceMember::factory()->create();
        $conversation = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);
        $this->reply($member, $conversation, 'On it')->assertCreated();
        $this->reply($member, $conversation, 'On it')->assertOk(); // warm up the token-use write

        DB::enableQueryLog();
        $this->reply($member, $conversation, 'On it')->assertOk();
        $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => preg_match('/^\s*(insert|update|delete)\s/i', $q) && ! str_contains($q, 'personal_access_tokens'));

        $this->assertSame([], $writes->values()->all(), 'a retry must not attempt any write');
    }

    public function test_many_retries_still_leave_one_message(): void
    {
        [, $headers] = $this->visitorWithHeaders();

        foreach (range(1, 5) as $i) {
            $this->send($headers, 'Hello')->assertStatus($i === 1 ? 201 : 200);
        }

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_the_same_id_with_different_content_is_a_conflict(): void
    {
        [, $headers] = $this->visitorWithHeaders();
        $this->send($headers, 'Hello')->assertCreated();

        $this->send($headers, 'Something else')->assertStatus(409)
            ->assertJsonPath('message', 'This client_message_id was already used for a different message.');

        $this->assertSame('Hello', Message::sole()->body);
    }

    public function test_a_retry_after_the_conversation_was_closed_is_still_a_retry(): void
    {
        [, $headers] = $this->visitorWithHeaders();
        $original = $this->send($headers, 'Hello')->assertCreated()->json('data.id');
        Conversation::sole()->update(['status' => ConversationStatus::Closed]);

        $this->send($headers, 'Hello')->assertOk()->assertJsonPath('data.id', $original);

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_two_visitors_may_use_the_same_id(): void
    {
        $site = Site::factory()->create();
        [, $alice] = $this->visitorWithHeaders($site);
        [, $bob] = $this->visitorWithHeaders($site);

        $this->send($alice, 'From Alice')->assertCreated();
        $this->send($bob, 'From Bob')->assertCreated();

        $this->assertDatabaseCount('messages', 2);
    }

    public function test_another_visitor_cannot_replay_or_read_a_message_by_guessing_its_id(): void
    {
        $site = Site::factory()->create();
        [, $alice] = $this->visitorWithHeaders($site);
        [, $bob] = $this->visitorWithHeaders($site);
        $this->send($alice, 'Alice secret')->assertCreated();

        // Bob reuses Alice's id: it is simply Bob's own new message, and nothing of Alice's comes back.
        $response = $this->send($bob, 'Bob says hi')->assertCreated();

        $this->assertSame('Bob says hi', $response->json('data.body'));
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_the_id_is_required_and_checked(): void
    {
        [, $headers] = $this->visitorWithHeaders();

        $this->send($headers, 'Hi', null)->assertUnprocessable()->assertJsonValidationErrors('client_message_id');
        $this->send($headers, 'Hi', '')->assertUnprocessable()->assertJsonValidationErrors('client_message_id');
        $this->send($headers, 'Hi', 'short')->assertUnprocessable()->assertJsonValidationErrors('client_message_id');
        $this->send($headers, 'Hi', str_repeat('a', 37))->assertUnprocessable()->assertJsonValidationErrors('client_message_id');
        $this->send($headers, 'Hi', 'has spaces in it!')->assertUnprocessable()->assertJsonValidationErrors('client_message_id');
        $this->send($headers, 'Hi', "semi;colon-----'")->assertUnprocessable();
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => ['x']], $headers)->assertUnprocessable();

        $this->send($headers, 'Hi', str_repeat('a', 8))->assertCreated();                       // shortest accepted
        $this->send($headers, 'Hi 2', '01HZX3K9M2Q8W5R7T6Y4P1N0AB')->assertCreated();           // a ULID
        $this->send($headers, 'Hi 3', str_repeat('b', 36))->assertCreated();                     // longest accepted
        $this->assertDatabaseCount('messages', 3);
    }

    public function test_the_database_refuses_a_duplicate_key_for_the_same_visitor_even_around_the_api(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $this->send($headers, 'Hello')->assertCreated();
        $conversation = Conversation::sole();

        $this->expectException(UniqueConstraintViolationException::class);

        Message::factory()->fromVisitor()->create([
            'conversation_id' => $conversation->id,
            'visitor_id' => $visitor->id,
            'client_message_id' => self::ID,
            'seq' => 2,
        ]);
    }

    // ---- operators -------------------------------------------------------------------------------

    private function reply(WorkspaceMember $member, Conversation $conversation, string $body, string $id = self::ID)
    {
        return $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => $body, 'client_message_id' => $id], $this->panelHeaders($member));
    }

    public function test_an_operator_retry_is_recognised_too(): void
    {
        $member = WorkspaceMember::factory()->create();
        $conversation = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);

        $first = $this->reply($member, $conversation, 'On it')->assertCreated();
        $retry = $this->reply($member, $conversation, 'On it')->assertOk();

        $this->assertSame($first->json('data.id'), $retry->json('data.id'));
        $this->assertDatabaseCount('messages', 1);
        Event::assertDispatchedTimes(MessageSent::class, 1);
    }

    public function test_an_operator_reusing_an_id_for_other_content_or_another_conversation_is_a_conflict(): void
    {
        $member = WorkspaceMember::factory()->create();
        $one = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);
        $two = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);
        $this->reply($member, $one, 'On it')->assertCreated();

        $this->reply($member, $one, 'Different')->assertStatus(409);
        $this->reply($member, $two, 'On it')->assertStatus(409);

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_two_operators_may_use_the_same_id_and_so_may_a_visitor_and_an_operator(): void
    {
        $alice = WorkspaceMember::factory()->create();
        $bob = WorkspaceMember::factory()->create(['workspace_id' => $alice->workspace_id]);
        $conversation = Conversation::factory()->create(['workspace_id' => $alice->workspace_id]);
        $this->reply($alice, $conversation, 'From Alice')->assertCreated();
        $this->reply($bob, $conversation, 'From Bob')->assertCreated();

        [, $headers] = $this->visitorWithHeaders();
        $this->send($headers, 'From a visitor')->assertCreated();

        $this->assertDatabaseCount('messages', 3);
    }

    public function test_the_operator_id_is_checked_and_a_foreign_conversation_is_still_404_first(): void
    {
        $member = WorkspaceMember::factory()->create();
        $mine = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);
        $foreign = Conversation::factory()->create();
        $headers = $this->panelHeaders($member);

        $this->postJson("/api/v1/panel/conversations/{$mine->id}/messages", ['body' => 'Hi'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('client_message_id');
        $this->postJson("/api/v1/panel/conversations/{$foreign->id}/messages", [], $headers)->assertNotFound();
        $this->postJson("/api/v1/panel/conversations/{$foreign->id}/messages", ['body' => 'Hi', 'client_message_id' => self::ID], $headers)->assertNotFound();
    }

    public function test_a_replayed_operator_message_never_shows_the_visitor_anything_new(): void
    {
        $member = WorkspaceMember::factory()->create();
        $conversation = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);

        $this->reply($member, $conversation, 'On it');
        $this->reply($member, $conversation, 'On it');

        Event::assertDispatchedTimes(MessageSentToVisitor::class, 1);
    }
}
