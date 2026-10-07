<?php

namespace Database\Factories;

use App\Models\Site;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Site> */
class SiteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => fake()->domainName(),
            'site_key' => Str::random(32),
            'allowed_origins' => ['https://widget.test'],
        ];
    }
}
