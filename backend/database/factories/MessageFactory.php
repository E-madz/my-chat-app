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
            'sender_type' => SenderType::System,
            'body' => fake()->sentence(),
        ];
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
