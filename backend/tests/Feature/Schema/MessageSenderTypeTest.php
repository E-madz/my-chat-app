<?php

namespace Tests\Feature\Schema;

use App\Models\Conversation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessageSenderTypeTest extends TestCase
{
    use RefreshDatabase;

    private function insertMessage(string $senderType): void
    {
        $conversation = Conversation::factory()->create();

        DB::table('messages')->insert([
            'id' => (string) Str::ulid(),
            'workspace_id' => $conversation->workspace_id,
            'conversation_id' => $conversation->id,
            'seq' => 1,
            'sender_type' => $senderType,
            'body' => 'x',
        ]);
    }

    public function test_the_database_rejects_an_unknown_sender_type(): void
    {
        $this->expectException(QueryException::class);

        $this->insertMessage('robot');
    }

    public function test_the_database_accepts_the_known_sender_types(): void
    {
        foreach (['visitor', 'operator', 'system'] as $type) {
            $this->insertMessage($type);
        }

        $this->assertDatabaseCount('messages', 3);
    }

    public function test_numbers_are_unique_per_conversation_and_a_forgotten_one_is_caught(): void
    {
        $conversation = Conversation::factory()->create();
        $row = fn (?int $seq) => array_filter([
            'id' => (string) Str::ulid(),
            'workspace_id' => $conversation->workspace_id,
            'conversation_id' => $conversation->id,
            'seq' => $seq,
            'sender_type' => 'system',
            'body' => 'x',
        ], fn ($v) => $v !== null);

        DB::table('messages')->insert($row(1));
        DB::table('messages')->insert($row(2));

        try {
            DB::table('messages')->insert($row(2));
            $this->fail('a duplicate seq was accepted');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Forgetting seq stores the placeholder 0 once; the next forgotten one collides.
        DB::table('messages')->insert($row(null));
        $this->expectException(QueryException::class);
        DB::table('messages')->insert($row(null));
    }
}
