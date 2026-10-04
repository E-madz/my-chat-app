# برش ۲الف — ورود اپراتور و ایزولاسیون workspace

**هدف:** جای `PANEL_DEV_TOKEN` یک ورود واقعی بنشیند، هر درخواست پنل به workspace عضو وارد شده محدود شود، و ایزولاسیون بین tenant ها «ساختاری و تست‌شده» باشد. مدیریت تیم و سایت‌ها و Policy های آن در برش ۲ب است.

## احراز هویت: Sanctum با توکن bearer

| endpoint | کار |
|---|---|
| `POST /auth/login` | ایمیل و رمز ← توکن |
| `GET /auth/me` | عضو وارد شده (جای `GET /panel/me`) |
| `POST /auth/logout` | باطل کردن همین توکن (دستگاه‌های دیگر می‌مانند) |
| `PUT /auth/password` | تغییر رمز؛ همه توکن‌های دیگر آن عضو باطل می‌شود |

- guard ی `panel` اکنون `driver: sanctum` است؛ کانال `workspace.{id}` و `/broadcasting/auth` بدون تغییر کار می‌کنند چون به نام guard ارجاع دارند.
- **توکن bearer و نه کوکی:** با Echo و با CORS ی `*` ی لازم ویجت سازگار است و CSRF ندارد. بهایش: توکن دست JS است (XSS؛ پایین ببینید).
- توکن ۷ روز اعتبار دارد (`chat.panel_token_ttl_days`)؛ هر توکن هنگام ورود `expires_at` می‌گیرد و `sanctum.expiration` null می‌ماند. `sanctum:prune-expired` روزانه زمان‌بندی شده.
- توکن در دیتابیس فقط به‌صورت هش SHA-256 ذخیره می‌شود. پیشوند `cht_` برای ابزارهای secret scanning.
- `sanctum.guard = []`: fallback ی کوکی/session خاموش است (guard ی `web` نداریم). فقط هدر `Authorization: Bearer` معتبر است؛ توکن در query یا schema دیگر پذیرفته نمی‌شود (تست دارد).
- توکن visitor و توکن اپراتور دو سیستم جدا هستند و در هیچ جهتی نمی‌چرخند (تست دارد، از جمله روی کانال‌ها).

### امنیت ورود
- **Brute force:** ۵ تلاش در دقیقه برای هر ایمیل+IP و ۲۰ در دقیقه برای هر IP (`auth-login`)؛ تلاش موفق هم می‌شمارد. تغییر رمز هم ۵ در دقیقه.
- **User enumeration:** رمز غلط و ایمیل ناشناخته یک پاسخ و یک پیام دارند (422).
- **Timing:** در هر دو حالت دقیقاً یک `Hash::check` انجام می‌شود (برای ایمیل ناشناخته روی یک hash ساختگی که در کش نگه‌داری می‌شود). تست تعداد فراخوانی را می‌شمارد.
- `Hash::needsRehash` هنگام ورود؛ ایمیل به lowercase نرمال می‌شود؛ رمز حداکثر ۲۵۵ و حداقل ۱۰ کاراکتر (`chat.password_min_length`).
- حذف عضو (`WorkspaceMember::deleting`) توکن‌هایش را هم پاک می‌کند، چون رابطه morph است و دیتابیس cascade ندارد.

## ایزولاسیون tenant (دفاع چندلایه)

1. **Global Scope** (`App\Tenancy\BelongsToWorkspace`) روی `Conversation`، `Message`، `Site`، `Visitor` و `WorkspaceMember`. هنگامی که «workspace جاری» تنظیم باشد، همه query ها به آن محدود می‌شوند، ردیف جدید `workspace_id` می‌گیرد و ساخت ردیف برای workspace دیگر `LogicException` می‌دهد.
2. **`SetCurrentWorkspace`** (alias: `panel.workspace`) بعد از `auth:panel` workspace عضو را روی `CurrentWorkspace` (singleton با scope ی درخواست) می‌گذارد و در پایان، حتی با exception، برمی‌گرداند.
3. **فیلتر صریح** در controller و **Policy** (`ConversationPolicy`: هر سه نقش گفتگوهای workspace خودشان را می‌بینند و جواب می‌دهند؛ هیچ نقشی گفتگوی workspace دیگر را). گفتگوی workspace دیگر 404 می‌دهد، نه 403.

**ضعف ذاتی global scope:** وقتی workspace جاری تنظیم نشده (ویجت، job، artisan) هیچ فیلتری اعمال نمی‌شود (fail-open) و آن کدها workspace را صریح می‌دهند. برای اینکه فراموش کردن middleware روی یک route بی‌صدا scope را خاموش نکند:

- `RouteGuardTest` ساختاری است: هر route ی `api/v1/panel/*` و `api/v1/auth/*` (جز login) و هر route ی دارای `auth:panel` باید `panel.workspace` داشته باشد و بعد از auth بیاید.
- `TenantIsolationSweepTest` همه route های پنل را که id می‌گیرند با id یک workspace دیگر صدا می‌زند و 404 انتظار دارد؛ route با پارامتر جدید و بدون نگاشت، تست را عمداً قرمز می‌کند. لیست‌ها هم نباید هیچ داده‌ای از workspace دیگر داشته باشند.
- مدل‌های صف‌شده بدون scope بازیابی می‌شوند (تست دارد)، چون worker ها workspace جاری ندارند.

## فرانت پنل
صفحه ورود، نوار بالا (نام، نقش، تغییر رمز، خروج)، مدیریت 401 (هر 401 احراز‌شده نشست را پاک و به ورود برمی‌گرداند)، پایان خودکار نشست در `expires_at`. Echo بعد از ورود با توکن جدید ساخته و هنگام خروج قطع می‌شود. `VITE_PANEL_TOKEN` و `PANEL_DEV_TOKEN` و guard ی `panel-token` حذف شدند.

## `workspace:create`
`php artisan workspace:create "Acme" boss@acme.com --owner-name=Boss` یک workspace و مالکش را می‌سازد (نام ≤ ۵۰، slug یکتا، رمز تعاملی یا `--password`). ثبت‌نام عمومی بعداً.

## محدودیت‌های شناخته‌شده (صادقانه)

- **WebSocket بازِ قبلی با باطل شدن توکن بسته نمی‌شود.** REST فوراً 401 می‌دهد، ولی سوکتی که پیش‌تر کانال را احراز کرده تا قطع اتصال بعدی پیام‌ها را می‌گیرد؛ در تست مرورگر دیده شد (بعد از رفرش، ورود دوباره لازم است و احراز کانال دوباره چک می‌شود). برای مهاجمی که توکن دزدیده و سوکت خودش را باز نگه داشته، خروج قربانی کافی نیست. راه‌حل درست قطع اتصال سمت سرور با Pusher user-authentication است که با presence در برش ۴ می‌آید.
- **توکن در `localStorage`** در برابر XSS آسیب‌پذیر است. پنل فقط متن ساده رندر می‌کند ولی CSP نداریم.
- نمایش خطای 422 ورود برای رمز غلط با ظاهر «validation» است (قرارداد لاراول)، نه 401.
- پیش از اولین ورودِ یک ایمیل ناشناخته، ساخت hash ساختگی یک بار هزینه اضافی دارد (بعد از آن در کش است).

## تفاوت‌ها با طرح تأییدشده
- `PUT /auth/password` و UI ی تغییر رمز در ۲الف آمد (در طرح زیر «احراز هویت» بود).
- `GET /panel/me` به `GET /auth/me` رفت و ایمیل هم در پاسخ است (`MemberResource`).
- `Visitor` هم `BelongsToWorkspace` گرفت.
- ستون `name` ی جدول توکن‌ها `varchar(50)` است (Sanctum پیش‌فرض `text` می‌سازد).
- در جدول نقش‌ها، ویرایش/ساخت/حذف عضو و سایت‌ها طبق تصمیم شما به ۲ب رفتند.

## عمداً در ۲الف نیست
مدیریت تیم و سایت‌ها (API و UI) و Policy های آن‌ها (در [`slice-2b.md`](slice-2b.md) انجام شد)، ایمیل دعوت و بازیابی رمز، 2FA، ثبت‌نام عمومی، قطع اتصال WebSocket هنگام ابطال توکن.
