<?php

namespace Tests\Feature\Conversations;

use App\Models\Conversation;
use App\Models\Visitor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The "one non-closed conversation per visitor" rule lives in the database, whatever the code does. */
class ActiveConversationInvariantTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_second_open_or_pending_conversation_for_one_visitor_is_rejected(): void
    {
        $visitor = Visitor::factory()->create();
        Conversation::factory()->create(['visitor_id' => $visitor->id, 'status' => 'open']);

        foreach (['open', 'pending'] as $status) {
            try {
                Conversation::factory()->create(['visitor_id' => $visitor->id, 'status' => $status]);
                $this->fail("a second {$status} conversation was accepted");
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_any_number_of_closed_conversations_may_sit_next_to_one_active(): void
    {
        $visitor = Visitor::factory()->create();
        Conversation::factory()->count(3)->create(['visitor_id' => $visitor->id, 'status' => 'closed']);
        Conversation::factory()->create(['visitor_id' => $visitor->id, 'status' => 'pending']);

        $this->assertSame(4, Conversation::where('visitor_id', $visitor->id)->count());
    }

    public function test_different_visitors_do_not_collide(): void
    {
        Conversation::factory()->count(3)->create();

        $this->assertSame(3, Conversation::count());
    }

    public function test_closing_frees_the_slot_and_reopening_takes_it_again(): void
    {
        $visitor = Visitor::factory()->create();
        $first = Conversation::factory()->create(['visitor_id' => $visitor->id]);
        $first->update(['status' => 'closed']);

        $second = Conversation::factory()->create(['visitor_id' => $visitor->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        $first->update(['status' => 'open']);
    }
}
