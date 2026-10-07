# برش ۰ — Walking Skeleton

**هدف:** نازک‌ترین مسیر کامل چت که از همه لایه‌ها رد می‌شود: ویجت ← API ← MySQL ← صف ← Reverb ← پنل اپراتور، و برگشت پاسخ اپراتور به ویجت.

## مسیر یک پیام

```
Widget (Vue)                 Laravel API                       Queue / Reverb              Panel (Vue)
POST /widget/messages ─────► SendMessageRequest (validation)
                             SendMessage::fromVisitor
                               DB::transaction
                                 lock visitor, find/create conversation
                                 insert message, update last_message_at
                               MessageSent::dispatch   (نگه داشته می‌شود تا commit)
                             ◄── 201 + message
                                          commit ─────────► job روی صف Redis
                                                            queue:work → Reverb ─────────► .message.sent
                                                                       └─► visitor.{id} ──► همان ویجت (dedupe با id)
```

پاسخ اپراتور همین مسیر را از پنل به ویجت می‌رود.

## اسکیما

جدول‌ها: `workspaces`، `sites`، `workspace_members`، `visitors`، `conversations`، `messages` (migration ها در `backend/database/migrations`).

| تصمیم | دلیل |
|---|---|
| `name` حداکثر ۵۰ و `slug` حداکثر ۶۰ کاراکتر | سقف‌های تعیین‌شده در بازبینی اسکیما |
| ULID برای `conversations` و `messages` | مرتب‌شده زمانی، بدون افشای تعداد رکورد، تولید بدون هماهنگی مرکزی |
| `bigint` برای بقیه | کم‌حجم و داخلی‌اند |
| `workspace_id` در همه جدول‌ها | فیلتر tenant بدون join |
| `role` و `status` به‌صورت `varchar` + PHP enum | تغییر مقدارها `ALTER` سنگین نمی‌خواهد |
| `sender_type` به‌صورت `ENUM` واقعی دیتابیس | تصمیم صریح: دیتابیس هم مقادیر نامعتبر را رد می‌کند (تست دارد) |
| `messages.visitor_id` / `workspace_member_id` به‌جای polymorphic | FK واقعی و یکپارچگی ارجاعی |
| `visitors.token_hash` (SHA-256) | توکن خام فقط دست ویجت است؛ لو رفتن دیتابیس توکن قابل استفاده نمی‌دهد |
| ایندکس `(workspace_id, last_message_at)` روی `conversations` | لیست inbox یک tenant به ترتیب آخرین فعالیت |
| بدون ایندکس اضافه روی `messages` | InnoDB کلید اصلی را به هر ایندکس ثانویه اضافه می‌کند، پس ایندکس FK روی `conversation_id` عملاً `(conversation_id, id)` است |

## مفاهیم بک‌اند این برش

1. **لایه‌بندی:** Controller فقط HTTP را به Action وصل می‌کند؛ Form Request اعتبارسنجی می‌کند؛ `App\Actions\SendMessage` منطق را دارد؛ Resource شکل پاسخ را ثابت نگه می‌دارد.
2. **Transaction و ایمنی در برابر همزمانی:** ایجاد گفتگو و ذخیره پیام در یک transaction است. با `lockForUpdate` روی visitor جلوی ساخت دو گفتگوی باز در درخواست‌های هم‌زمان گرفته می‌شود (روی SQLite بی‌اثر است و روی MySQL واقعی عمل می‌کند).
3. **`ShouldDispatchAfterCommit`:** رویداد تا commit نگه داشته می‌شود؛ هرگز برای پیامی که rollback شده broadcast نمی‌شود و subscriber پیامی را که هنوز دیده نمی‌شود نمی‌خواند.
4. **صف:** `ShouldBroadcast` یعنی انتشار کار صف است؛ بدون `queue:work` هیچ پیامی به WebSocket نمی‌رسد. این رفتار عمدی است: درخواست کاربر منتظر شبکه Reverb نمی‌ماند.
5. **Guard های درخواست‌محور:** `panel` و `widget` با `Auth::viaRequest` ساخته شده‌اند (`AppServiceProvider`). هر کدام همان bearer token را متفاوت تفسیر می‌کنند. `Visitor` برای همین Authenticatable است.
6. **مجوز کانال خصوصی:** `routes/channels.php` برای هر کانال تعیین می‌کند کدام guard اجازه دارد؛ endpoint ی `POST /api/v1/broadcasting/auth` هیچ middleware ی احراز هویت ندارد و تصمیم به callback کانال سپرده شده است.
7. **ایزولاسیون tenant:** پنل فقط گفتگوهای `workspace_id` خودش را می‌بیند. گفتگوی tenant دیگر 404 می‌دهد، نه 403، تا وجودش لو نرود.
8. **نام رویداد سفارشی:** `broadcastAs('message.sent')`؛ سمت Echo با نقطه‌ی ابتدایی (`.message.sent`) گوش داده می‌شود.
9. **Idempotent بودن در کلاینت:** پاسخ REST و پیام socket هر دو پیام را می‌آورند؛ کلاینت با `id` تکراری‌ها را حذف می‌کند.

## API (نسخه `v1`)

| متد و مسیر | احراز هویت | شرح |
|---|---|---|
| `POST /widget/session` | — (`site_key`) | ساخت visitor و دریافت توکن |
| `GET /widget/conversation` | visitor | گفتگوی باز و ۵۰ پیام آخر (ادامه بعد از رفرش) |
| `POST /widget/messages` | visitor | ارسال پیام |
| `GET /panel/me` | عضو workspace | هویت اپراتور و `workspace_id` |
| `GET /panel/conversations` | عضو workspace | لیست گفتگوهای workspace |
| `GET /panel/conversations/{id}/messages` | عضو workspace | ۵۰ پیام آخر |
| `POST /panel/conversations/{id}/messages` | عضو workspace | پاسخ اپراتور |
| `POST /broadcasting/auth` | بر اساس کانال | مجوز کانال‌های خصوصی |

خطاها همان فرمت JSON فریم‌ورک هستند (`{"message": ...}`، و برای اعتبارسنجی `422` با `errors`).

## کانال‌ها

- `private-workspace.{id}` — فقط اعضای همان workspace (guard `panel`)
- `private-visitor.{id}` — فقط همان visitor (guard `widget`)

رویداد: `message.sent` با بدنه `{ "message": { ... } }`.

## تفاوت‌ها با پلن تأییدشده (آگاهانه)

- به‌جای `private-conversation.{id}` از `private-visitor.{id}` برای ویجت استفاده شد؛ ویجت پیش از اولین پیام هنوز شناسه گفتگو ندارد. کانال گفتگو در برش ۴ (presence و typing) می‌آید.
- `GET /panel/me` اضافه شد؛ پنل برای subscribe به کانال به `workspace_id` نیاز دارد.
- ستون `messages.operator_id` به `workspace_member_id` تغییر نام یافت (هم‌نام با جدول).
- ابزار Vite/Tailwind و view ی `welcome` خود لاراول حذف شد، چون بک‌اند فقط API است.
- Reverb 1.x به guzzle 7 نیاز دارد؛ `guzzlehttp/guzzle`، `promises` و `psr7` یک major پایین آمدند (فریم‌ورک هر دو را می‌پذیرد).

## عمداً در این برش نیست

احراز هویت واقعی اپراتور (برش ۲)، اعتبارسنجی Origin و rate limit (برش ۱)، idempotency با `client_message_id` و ستون `seq` (برش ۳)، presence و typing (برش ۴)، فیلتر inbox (برش ۵)، pagination با cursor (برش ۳).

`PANEL_DEV_TOKEN` فقط برای توسعه محلی است و در برش ۲ حذف می‌شود.
