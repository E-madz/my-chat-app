<?php

namespace Database\Factories;

use App\Models\Site;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Visitor> */
class VisitorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'site_id' => Site::factory(),
            // Keep the tenant consistent with the site, as the application always does.
            'workspace_id' => fn (array $attributes) => Site::find($attributes['site_id'])->workspace_id,
            'token_hash' => Visitor::hashToken(Str::random(64)),
        ];
    }
}
