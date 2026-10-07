<?php

namespace App\Models;

use App\Support\OriginPolicy;
use App\Tenancy\BelongsToWorkspace;
use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['workspace_id', 'name', 'site_key', 'allowed_origins'])]
class Site extends Model
{
    /** @use HasFactory<SiteFactory> */
    use BelongsToWorkspace, HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'allowed_origins' => 'array',
        ];
    }

    /** Whether a browser Origin header may use this site's key. Fails closed when none are configured. */
    public function allowsOrigin(?string $origin): bool
    {
        return OriginPolicy::allows($this->allowed_origins, $origin);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}
