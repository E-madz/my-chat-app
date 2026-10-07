<?php

namespace App\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Operator = 'operator';

    /** Higher outranks lower: owner > admin > operator. */
    public function rank(): int
    {
        return match ($this) {
            self::Owner => 3,
            self::Admin => 2,
            self::Operator => 1,
        };
    }

    /** Strictly higher: a role never outranks itself, so peers cannot manage each other. */
    public function outranks(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    /**
     * Roles that can be given through the API. `owner` is not among them: a workspace has exactly one
     * owner (made by workspace:create) and ownership transfer is not built yet.
     *
     * @return array<int, self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::Operator];
    }
}
