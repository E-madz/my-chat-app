<?php

namespace Database\Factories;

use App\Enums\SenderType;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Message> */
class MessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'workspace_id' => fn (array $attributes) => Conversation::find($attributes['conversation_id'])->workspace_id,
            // The next number in the conversation, as SendMessage would assign it.
            'seq' => fn (array $attributes) => (int) Message::withoutGlobalScopes()->where('conversation_id', $attributes['conversation_id'])->max('seq') + 1,
            'sender_type' => SenderType::System,
            'body' => fake()->sentence(),
        ];
    }

    public function configure(): static
    {
        // Keep the conversation's counter in step, as SendMessage does.
        return $this->afterCreating(function (Message $message) {
            Conversation::withoutGlobalScopes()->whereKey($message->conversation_id)
                ->where('last_seq', '<', $message->seq)
                ->update(['last_seq' => $message->seq]);
        });
    }

    /** A message sent by the conversation's own visitor. */
    public function fromVisitor(): static
    {
        return $this->state(fn () => [
            'sender_type' => SenderType::Visitor,
            'visitor_id' => fn (array $attributes) => Conversation::find($attributes['conversation_id'])->visitor_id,
        ]);
    }
}
