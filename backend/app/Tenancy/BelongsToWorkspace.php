<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Marks a model as owned by a workspace (it has a `workspace_id` column).
 *
 * While a current workspace is set, queries are confined to it, new rows get its id, and creating
 * a row for a different workspace is refused. Use `withoutGlobalScopes()` deliberately - and
 * rarely - when code must see across tenants.
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope);

        static::creating(function (Model $model): void {
            $current = app(CurrentWorkspace::class)->id();

            if ($current === null) {
                return;
            }

            if ($model->getAttribute('workspace_id') === null) {
                $model->setAttribute('workspace_id', $current);
            } elseif ((int) $model->getAttribute('workspace_id') !== $current) {
                throw new LogicException('Refusing to create a '.class_basename($model).' in another workspace.');
            }
        });
    }
}
