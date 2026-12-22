# my-chat-app — Backend API

Laravel 13 API and Reverb WebSocket server powering the multi-tenant support chat platform.

For full project overview, frontend setup, API reference, and vertical slice docs, see the root [README.md](../README.md) and [`docs/`](../docs).

---

## Core Architecture

```text
app/
├── Actions/            # SendMessage, SentMessage, ConversationLifecycle
├── Console/Commands/   # CreateWorkspace (php artisan workspace:create)
├── Enums/              # WorkspaceRole, ConversationStatus, SenderType
├── Events/             # MessageSent, MessageSentToVisitor, ConversationUpdated*, VisitorUpdated
├── Http/
│   ├── Controllers/    # Thin Auth, Panel, and Widget controllers
│   ├── Middleware/     # EnsureAllowedOrigin, SetCurrentWorkspace, TouchVisitor
│   ├── Requests/       # Form Request validation
│   └── Resources/      # Explicit JSON API resources
├── Models/             # Workspace, WorkspaceMember, Site, Visitor, Conversation, Message
├── Policies/           # ConversationPolicy, SitePolicy, WorkspaceMemberPolicy
├── Queries/            # MessageWindow
├── Support/            # OriginPolicy (framework-agnostic origin matching)
└── Tenancy/            # BelongsToWorkspace, CurrentWorkspace, WorkspaceScope
```

### Key Design Decisions
- **Multi-tenancy guard**: Every authenticated operator route uses `panel.workspace` (`SetCurrentWorkspace`). `tests/Feature/Tenancy/RouteGuardTest.php` automatically fails if any operator route is missing it.
- **Dual Sanctum guards**: `auth:panel` (operators) and `auth:widget` (visitors), mirrored on private WebSocket channels in `routes/channels.php`.
- **Fail-closed origin checks**: `EnsureAllowedOrigin` and `OriginPolicy` reject requests and WebSocket subscriptions unless the `Origin` header matches `sites.allowed_origins`.
- **Idempotency & ordering**: `SendMessage` assigns per-conversation `sequence` numbers and deduplicates retries via `client_id`. See `scripts/concurrency-check.sh`.
- **Role-based authorization**: Policies enforce `WorkspaceRole` permissions across conversations, sites, and soft-deleted members.

---

## Local Setup

```sh
cp .env.example .env
composer setup          # composer install + key:generate + migrate --seed
composer dev            # API (:8000), Reverb (:8080), queue worker & logs
```

To provision a workspace from the CLI:
```sh
php artisan workspace:create "Acme Support" boss@acme.com --owner-name="Boss"
```

---

## Testing & Formatting

```sh
composer test           # PHPUnit (281 test methods on in-memory SQLite)
vendor/bin/pint --test  # Code style check
```
