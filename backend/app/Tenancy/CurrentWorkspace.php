<?php

namespace App\Tenancy;

use Closure;

/**
 * The workspace the current request acts for. Bound as a scoped singleton, so it is reset for
 * every request and job.
 *
 * It is set by the SetCurrentWorkspace middleware for authenticated panel requests. While it is
 * set, WorkspaceScope confines queries on tenant-owned models to that workspace. While it is not
 * (widget requests, queue workers, artisan) nothing is filtered - those code paths state the
 * workspace explicitly. That is why every panel route must carry the middleware; a test enforces it.
 */
class CurrentWorkspace
{
    private ?int $id = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function set(int $id): void
    {
        $this->id = $id;
    }

    public function clear(): void
    {
        $this->id = null;
    }

    /** Run a callback as a workspace and always restore the previous state (also if it throws). */
    public function runAs(int $id, Closure $callback): mixed
    {
        $previous = $this->id;
        $this->id = $id;

        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
