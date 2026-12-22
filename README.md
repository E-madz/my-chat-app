# my-chat-app

A multi-tenant, real-time customer support chat platform (similar to Crisp / Goftino), consisting of a **Laravel 13 API + WebSocket backend**, an **operator panel**, and a **single-file embeddable visitor widget**.

Built using **vertical slices** with a focus on backend engineering fundamentals: workspace-scoped multi-tenancy, fail-closed origin enforcement, real-time broadcasting, message sequencing/idempotency, role-based authorization, and extensive automated testing.

---

## Tech Stack

| Component | Technology | Path |
|---|---|---|
| **API & WebSockets** | PHP `^8.3`, Laravel `^13.17`, Sanctum `^4.3`, Laravel Reverb `^1.12`, MySQL 8+, Redis 7 | `backend/` |
| **Operator Panel** | Vue `^3.5`, Vite `^7.0`, Laravel Echo `^2.0`, `pusher-js` | `frontend/panel/` |
| **Visitor Widget** | Vue `^3.5` (Custom Element bundle), Vite `^7.0`, Laravel Echo `^2.0` | `frontend/widget/` |
| **Testing & Style** | PHPUnit `^12.5` (**281 test methods**), Laravel Pint `^1.27`, Node `--test` (panel permissions) | `backend/tests/`, `frontend/panel/test/` |

---

## Backend Engineering Highlights

- **Workspace-Scoped Multi-Tenancy**:
  - `BelongsToWorkspace` trait, `WorkspaceScope` global scope, and `CurrentWorkspace` context ensure all tenant-owned data stays isolated per workspace.
  - `SetCurrentWorkspace` middleware (`panel.workspace`) guards every authenticated operator route; a dedicated automated test (`tests/Feature/Tenancy/RouteGuardTest.php`) fails the build if any route omits it.
- **Dual Guards & Real-Time WebSockets (Laravel Reverb)**:
  - Separate Sanctum authentication guards for operators (`auth:panel`) and visitors (`auth:widget`).
  - Authorized private channels in `backend/routes/channels.php`:
    - `workspace.{workspaceId}` — restricted to authenticated members of that workspace.
    - `visitor.{visitorId}` — restricted to the matching visitor **and** an origin allowed by their site.
  - Real-time events: `MessageSent`, `MessageSentToVisitor`, `ConversationUpdated`, `ConversationUpdatedForVisitor`, and `VisitorUpdated`.
- **Fail-Closed Origin Enforcement**:
  - `OriginPolicy` and `EnsureAllowedOrigin` middleware validate the `Origin` header against `sites.allowed_origins` on both REST endpoints and WebSocket channel authorization. Sites without configured origins fail closed (`403`).
- **Message Ordering, Idempotency & Lifecycle**:
  - `SendMessage` action handles per-conversation message `sequence` numbers and `client_id` idempotency to prevent duplicate sends and ordering races (accompanied by `backend/scripts/concurrency-check.sh`).
  - `ConversationLifecycle` and `MessageWindow` manage open/closed/reopened state transitions, read cursors, unread counts, and paginated message windows.
- **Role-Based Authorization & Soft Deletes**:
  - Backed PHP enums (`WorkspaceRole`, `ConversationStatus`, `SenderType`) paired with explicit Laravel Policies (`ConversationPolicy`, `SitePolicy`, `WorkspaceMemberPolicy`).
  - Soft deletes on `workspace_members` preserve message/audit history when members are removed.
- **Middleware Ordering & Rate Limiting**:
  - Widget routes enforce strict ordering: authenticate (`401`) → verify origin (`403`) → record visitor activity (`widget.touch`) → route-specific throttle (`429`).
  - Dedicated named limiters for auth (`auth-login`, `auth-password`), panel (`panel`), and widget (`widget-session`, `widget-read`, `widget-messages`, `widget-profile`).
- **Automated Test Coverage**:
  - **281 PHPUnit test methods** across Feature and Unit suites (`Auth`, `Broadcasting`, `Console`, `Conversations`, `Messages`, `Panel`, `Policies`, `Schema`, `Tenancy`, `Widget`, `OriginPolicy`, `WorkspaceRole`).
  - Frontend permission matrix tested with Node's built-in test runner (`node --test`).

---

## Architecture Overview

```text
my-chat-app/
├── backend/
│   ├── app/
│   │   ├── Actions/          # SendMessage, SentMessage, ConversationLifecycle
│   │   ├── Console/Commands/ # CreateWorkspace (php artisan workspace:create)
│   │   ├── Enums/            # WorkspaceRole, ConversationStatus, SenderType
│   │   ├── Events/           # Broadcast events for panel & widget channels
│   │   ├── Http/
│   │   │   ├── Controllers/  # Thin Auth, Panel, and Widget controllers
│   │   │   ├── Middleware/   # EnsureAllowedOrigin, SetCurrentWorkspace, TouchVisitor
│   │   │   ├── Requests/     # Form Request validation
│   │   │   └── Resources/    # API response transformers
│   │   ├── Models/           # Workspace, WorkspaceMember, Site, Visitor, Conversation, Message
│   │   ├── Policies/         # ConversationPolicy, SitePolicy, WorkspaceMemberPolicy
│   │   ├── Queries/          # MessageWindow
│   │   ├── Support/          # Framework-agnostic helpers (OriginPolicy)
│   │   └── Tenancy/          # BelongsToWorkspace, CurrentWorkspace, WorkspaceScope
│   ├── routes/
│   │   ├── api.php           # /api/v1/{widget,auth,panel}
│   │   └── channels.php      # Authorized WebSocket channels
│   ├── scripts/              # concurrency-check.sh
│   └── tests/                # 281 PHPUnit test methods
├── frontend/
│   ├── panel/                # Vue 3 operator dashboard
│   └── widget/               # Single-file embeddable visitor widget (dist/widget.js)
└── docs/                     # Vertical slice specs & design decisions
```

---

## API Overview

All API routes are mounted under `/api/v1`.

### Widget (`/api/v1/widget`)
| Method | Endpoint | Description |
|---|---|---|
| `POST` | `/session` | Start or resume a visitor session (origin-checked & throttled) |
| `GET` | `/conversation` | Fetch current visitor conversation |
| `GET` | `/messages` | Fetch paginated message window |
| `POST` | `/messages` | Send a visitor message |
| `POST` | `/read` | Update visitor read cursor |
| `PATCH` | `/visitor` | Update visitor identity/profile fields |

### Auth (`/api/v1/auth`)
| Method | Endpoint | Description |
|---|---|---|
| `POST` | `/login` | Authenticate operator and issue Sanctum token |
| `GET` | `/me` | Get authenticated member & workspace info |
| `POST` | `/logout` | Revoke current access token |
| `PUT` | `/password` | Change operator password |

### Operator Panel (`/api/v1/panel`)
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/conversations` | List workspace conversations |
| `POST` | `/conversations/{conversation}/close` | Close conversation |
| `POST` | `/conversations/{conversation}/reopen` | Reopen conversation |
| `POST` | `/conversations/{conversation}/read` | Mark conversation read (advance read cursor) |
| `GET` | `/conversations/{conversation}/messages` | Fetch message window |
| `POST` | `/conversations/{conversation}/messages` | Send operator reply |
| `GET` / `POST` | `/members` | List or create workspace members |
| `PATCH` / `DELETE` | `/members/{member}` | Update role/details or soft-delete member |
| `GET` / `POST` | `/sites` | List or create sites (owner/admin) |
| `PATCH` / `DELETE` | `/sites/{site}` | Update allowed origins/settings or delete site |

---

## Vertical Slice Docs

Current milestone: **Slice 3b (Conversation lifecycle, unread counts & read cursors / Seen)**.

Design decisions and trade-offs for each slice are documented in `docs/`:
- [`docs/slice-0.md`](docs/slice-0.md) — Foundation & schema
- [`docs/slice-1.md`](docs/slice-1.md) — Widget sessions & fail-closed origin policy
- [`docs/slice-2a.md`](docs/slice-2a.md) — Panel auth & workspace tenancy
- [`docs/slice-2b.md`](docs/slice-2b.md) — Team & site management (roles/policies)
- [`docs/slice-2c.md`](docs/slice-2c.md) — Messaging reliability & hardening
- [`docs/slice-3a.md`](docs/slice-3a.md) — Real-time updates & message windows
- [`docs/slice-3b.md`](docs/slice-3b.md) — Conversation lifecycle, unread & Seen
- [`docs/slice-3-testing.md`](docs/slice-3-testing.md) — Manual testing guide for Slice 3

---

## Local Setup (without Docker)

### Prerequisites
- PHP 8.3+ with `pdo_mysql`, `redis`, `mbstring`, `xml`, `curl`, `zip`, `pcntl`
- Composer 2, Node.js 22+
- MySQL 8+ (or MariaDB 10.11+) and Redis 7 running locally

### 1. Backend
```sh
mysql -uroot -e "CREATE DATABASE my_chat_app CHARACTER SET utf8mb4"

cd backend
cp .env.example .env      # Set DB_USERNAME / DB_PASSWORD if needed
composer setup            # composer install + key:generate + migrate --seed
composer dev              # API (:8000), Reverb (:8080), queue worker & logs
```

### 2. Frontends (two separate terminals)
```sh
cd frontend/panel  && cp .env.example .env && npm install && npm run dev            # http://localhost:5173
cd frontend/widget && npm install && npm run build && npm run demo                  # http://localhost:5174
```

The widget builds into a single file (`frontend/widget/dist/widget.js`) and `:5174` serves a sample customer page that embeds it with a `<script>` tag.

### 3. Local Dev Login & Workspace CLI
`db:seed` creates a **local-development-only** owner account (do not seed in production):

| Email | Password |
|---|---|
| `owner@example.com` | `password` |

To create a new workspace and owner interactively (or pass `--password=...`):
```sh
cd backend && php artisan workspace:create "Acme Support" boss@acme.com --owner-name="Boss"
```

### Embedding the Widget
```html
<script src="https://your-cdn/widget.js" data-site-key="SITE_KEY" data-api-url="https://api.example.com/api/v1" async></script>
```
Only origins listed in `sites.allowed_origins` can use `SITE_KEY` (the seeder permits `http://localhost:5174` for local testing).

### Notes for Existing Clones & Production
- After pulling updates: `cd backend && composer install && php artisan migrate && php artisan db:seed` (required so seeded sites have `allowed_origins`).
- Expired Sanctum tokens are pruned daily by `sanctum:prune-expired`; run `php artisan schedule:work` (or cron) in production.

---

## Testing & Code Style

```sh
cd backend
composer test                        # 281 PHPUnit test methods (in-memory SQLite)
vendor/bin/pint --test               # Code style check

cd ../frontend/panel
npm test                             # Permission matrix tests (node --test)
```
