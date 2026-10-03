<?php

namespace App\Models;

use Database\Factories\VisitorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/**
 * An anonymous website visitor. It is Authenticatable only so the `widget` guard
 * can resolve it from its bearer token, which lets broadcast channel authorization
 * treat visitors and workspace members uniformly.
 */
#[Fillable(['workspace_id', 'site_id', 'token_hash', 'name', 'email'])]
class Visitor extends Authenticatable
{
    /** @use HasFactory<VisitorFactory> */
    use HasFactory;

    /**
     * Create a visitor and return it with the raw token. Only the SHA-256 hash is persisted,
     * so the raw token exists nowhere but in the response to the widget.
     *
     * @return array{0: self, 1: string}
     */
    public static function issueFor(Site $site): array
    {
        $token = Str::random(64);

        $visitor = self::create([
            'workspace_id' => $site->workspace_id,
            'site_id' => $site->id,
            'token_hash' => self::hashToken($token),
        ]);

        return [$visitor, $token];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}
