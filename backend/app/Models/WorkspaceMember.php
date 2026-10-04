<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Tenancy\BelongsToWorkspace;
use Database\Factories\WorkspaceMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['workspace_id', 'name', 'email', 'password', 'role'])]
#[Hidden(['password'])]
class WorkspaceMember extends Authenticatable
{
    /** @use HasFactory<WorkspaceMemberFactory> */
    use BelongsToWorkspace, HasApiTokens, HasFactory;

    protected static function booted(): void
    {
        // tokenable is a morph, so the database cannot cascade: a removed member must not keep
        // working tokens.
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
