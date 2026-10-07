<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Tenancy\BelongsToWorkspace;
use Database\Factories\WorkspaceMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['workspace_id', 'name', 'email', 'password', 'role'])]
#[Hidden(['password', 'active_email'])]
class WorkspaceMember extends Authenticatable
{
    /** @use HasFactory<WorkspaceMemberFactory> */
    use BelongsToWorkspace, HasApiTokens, HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        // Removing a member is a soft delete (see the 2026_10_05 migration): the row stays so past
        // messages still say who wrote them. tokenable is a morph, so the database cannot cascade, and
        // a removed member must not keep working tokens - this also fires for a soft delete.
        static::deleting(fn (self $member) => $member->tokens()->delete());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => WorkspaceRole::class,
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
