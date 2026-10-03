<?php

namespace Database\Factories;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'visitor_id' => Visitor::factory(),
            'site_id' => fn (array $attributes) => Visitor::find($attributes['visitor_id'])->site_id,
            'workspace_id' => fn (array $attributes) => Visitor::find($attributes['visitor_id'])->workspace_id,
            'status' => ConversationStatus::Open,
            'last_message_at' => now(),
        ];
    }
}
