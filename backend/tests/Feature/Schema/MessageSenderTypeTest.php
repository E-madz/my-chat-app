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
}
