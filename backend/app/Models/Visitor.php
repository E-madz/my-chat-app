<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use App\Tenancy\BelongsToWorkspace;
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
#[Fillable(['workspace_id', 'site_id', 'token_hash', 'name', 'email', 'ip_address', 'user_agent', 'initial_url', 'last_seen_at'])]
class Visitor extends Authenticatable
{
    /** @use HasFactory<VisitorFactory> */
    use BelongsToWorkspace, HasFactory;

    /**
     * Create a visitor and return it with the raw token. Only the SHA-256 hash is persisted,
     * so the raw token exists nowhere but in the response to the widget.
     *
     * @param  array<string, mixed>  $attributes  identity details captured at session start
     * @return array{0: self, 1: string}
     */
    public static function issueFor(Site $site, array $attributes = []): array
    {
        $token = Str::random(64);

        $visitor = self::create([
            ...$attributes,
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    /** A token that has been idle for longer than the configured window is no longer accepted. */
    public function isTokenExpired(): bool
    {
        $lastActivity = $this->last_seen_at ?? $this->created_at;

        return $lastActivity->lt(now()->subDays(config('chat.visitor_token_ttl_days')));
    }

    /** Record activity, at most once per configured interval so reads do not turn into writes. */
    public function touchLastSeen(): void
    {
        $interval = config('chat.visitor_touch_interval_minutes');

        if ($this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes($interval))) {
            return;
        }

        $now = now();

        // Plain query: no model events, and updated_at is not bumped by mere presence.
        self::whereKey($this->id)->update(['last_seen_at' => $now]);

        // Already persisted above: mirror it on this instance without leaving it dirty, so a later
        // save() on the same request does not write it again or report it as a change.
        $this->last_seen_at = $now;
        $this->syncOriginalAttribute('last_seen_at');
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

    /** The visitor's one non-closed (open or pending) conversation, if any. */
    public function activeConversation(): ?Conversation
    {
        return $this->conversations()->whereIn('status', ConversationStatus::active())->latest('id')->first();
    }
}
