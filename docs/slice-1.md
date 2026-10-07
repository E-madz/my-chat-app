# برش ۱ — نصب ویجت و شناسایی بازدیدکننده

**هدف:** ویجت با یک تگ `<script>` روی سایت مشتری نصب شود، فقط دامنه‌های مجاز بتوانند از `site_key` استفاده کنند، جلوی سیل درخواست گرفته شود، و بازدیدکننده «شناسنامه» داشته باشد که اپراتور ببیند.

## نصب

```html
<script src="https://cdn.example.com/widget.js" data-site-key="..." data-api-url="https://api.example.com/api/v1" async></script>
```

- ویجت یک فایل واحد است (IIFE، حدود ۱۵۵KB / ۵۳KB پس از gzip). Vue و Echo و pusher-js داخل آن هستند.
- در یک **Shadow DOM** رندر می‌شود (`defineCustomElement`)؛ CSS سایت مشتری روی آن اثر نمی‌گذارد و CSS ویجت بیرون نمی‌زند. `:host { all: initial }` جلوی ارث‌بری فونت و رنگ از صفحه را هم می‌گیرد.
- تنظیمات WebSocket لازم نیست در تگ بیاید: API آن‌ها را در پاسخ `GET /widget/conversation` می‌دهد (`chat.realtime`، عمومی هستند).
- `window.Pusher` صفحه مشتری دست‌نخورده می‌ماند. `pusher-js` هنگام import آن را می‌نویسد؛ `preserve-globals.js` مقدار اولیه را پیش از آن ذخیره و `embed.js` پس از آن بازیابی می‌کند (در E2E با یک `window.Pusher` متعلق به مشتری تست شده).

## اعتبارسنجی Origin

`sites.allowed_origins` (JSON، nullable) فهرست origin های مجاز است. منطق در `App\Support\OriginPolicy` است (بدون وابستگی به فریم‌ورک، با تست واحد).

| قاعده | نتیجه |
|---|---|
| `https://shop.example.com` | فقط همان scheme+host+port |
| `https://*.example.com` | هر زیردامنه (چندسطحی)، **نه** خود `example.com` |
| پورت پیش‌فرض (۸۰/۴۴۳) | با نبودن پورت یکسان است |
| `http://localhost:5174` | پورت صریح باید دقیق باشد |
| فهرست null یا خالی | **همه رد می‌شوند** (fail closed) |
| هدر `Origin` نبودن، `null`، مسیر/اسلش پایانی/userinfo در origin | رد |
| الگوی نامعتبر، `*.com`، `*.127.0.0.1` | نادیده گرفته می‌شود (هرگز تطبیق نمی‌دهد) |

کجا اعمال می‌شود:

- **REST:** middleware ی `EnsureAllowedOrigin` → `403 {"message":"Origin not allowed."}`. برای `POST /widget/session` سایت از `site_key` پیدا می‌شود (کلید ناشناخته 422 می‌دهد، نه 403)؛ برای بقیه از سایت visitor احراز‌شده.
- **کانال خصوصی:** callback ی `visitor.{id}` در `routes/channels.php` همان قاعده را اعمال می‌کند.
- ترتیب middleware: توکن (401) ← origin (403) ← ثبت فعالیت ← rate limit (429).

**محدودیت مهم:** `Origin` را کلاینت غیرمرورگری (curl) می‌تواند جعل کند. این لایه جلوی **استفاده سایت‌های دیگر از کلید عمومی در مرورگر** را می‌گیرد، نه مهاجم هدفمند. مرز امنیتی توکن و rate limit است.

**CORS** عمداً `*` است (`config/cors.php`): ویجت روی هر سایتی اجرا می‌شود و هیچ کوکی‌ای استفاده نمی‌شود (توکن در هدر است)، پس CORS کنترل دسترسی نیست؛ کنترل همان Origin در سرور است. هدر `Retry-After` برای خواندن در مرورگر expose شده.

## Rate limiting

با `RateLimiter::for` در `AppServiceProvider`؛ مقدارها در `config/chat.php → rate_limits` (در دقیقه). پاسخ `429` همراه `Retry-After`. شمارنده‌ها در کش (Redis) هستند.

| limiter | endpoint | کلید | مقدار |
|---|---|---|---|
| `widget-session` | `POST /widget/session` | IP | ۱۰ |
| `widget-session` | همان | `site_key` | ۱۲۰ |
| `widget-messages` | `POST /widget/messages` | visitor | ۲۰ |
| `widget-profile` | `PATCH /widget/visitor` | visitor | ۱۰ |
| `widget-read` | `GET /widget/conversation` | visitor | ۶۰ |
| `panel` | همه endpoint های پنل | عضو | ۱۲۰ |

## هویت بازدیدکننده

ستون‌های جدید در `visitors`: `ip_address` varchar(45)، `user_agent` varchar(255)، `initial_url` varchar(2048)، `last_seen_at`. در `sites`: `allowed_origins`. (migration های ۰۰۰۷ و ۰۰۰۸؛ migration های قبلی ویرایش نشدند.)

- هنگام ساخت session ذخیره می‌شود: IP خام، user agent (بریده‌شده به ۲۵۵)، `page_url` (باید `http(s)` باشد، حداکثر ۲۰۴۸).
- **IP داده شخصی است.** برای مسدودسازی و نمایش به اپراتور نگه‌داری می‌شود؛ ویجت و visitor هرگز آن را نمی‌بینند. پشت reverse proxy/load balancer، `$request->ip()` آدرس proxy را می‌دهد مگر `trustProxies` تنظیم شود. این برای deploy باید انجام شود.
- **انقضا:** توکنی که ۳۰ روز فعالیت نداشته (`chat.visitor_token_ttl_days`) مثل ناشناخته 401 می‌دهد و ویجت بی‌صدا visitor جدید می‌شود. همین قاعده برای احراز کانال هم اعمال می‌شود چون در guard است.
- **`last_seen_at`** حداکثر هر ۵ دقیقه (`chat.visitor_touch_interval_minutes`) با یک `UPDATE` ساده بدون event و بدون تغییر `updated_at` به‌روز می‌شود؛ تا هر خواندن یک نوشتن نشود.
- `PATCH /widget/visitor`: فقط `name` (حداکثر ۵۰) و `email`؛ فیلدهای ثبت‌شده توسط سرور (IP، site، توکن) قابل تغییر نیستند (تست دارد).
- **تغییر پروفایل زنده به پنل می‌رسد.** `PATCH /widget/visitor` اگر چیزی واقعاً تغییر کرده باشد رویداد `visitor.updated` را روی کانال `workspace.{id}` منتشر می‌کند و پنل نام و ایمیل را در لیست و هدر گفتگوی باز بدون رفرش به‌روز می‌کند. (در ابتدای این برش این را عمداً به برش ۴ موکول کرده بودم؛ در تست دستی معلوم شد اپراتور وسط گفتگو باید بداند طرف مقابلش کیست، پس اضافه شد.) این رویداد **فقط** روی کانال workspace می‌رود، چون payload اپراتور شامل IP و user agent است و نباید به کانال خود visitor برسد (تست دارد). اگر چیزی عوض نشده باشد یا اعتبارسنجی رد شود، رویدادی منتشر نمی‌شود.
- پنل در `GET /panel/conversations` نام، ایمیل، IP، مرورگر، صفحه و آخرین فعالیت را می‌گیرد؛ `token_hash` هرگز.

## مفاهیم بک‌اند این برش

1. **Origin در مقابل CORS در مقابل احراز هویت** — سه چیز متفاوت با سه هدف.
2. **Fail closed** — نبودن پیکربندی یعنی «رد»، نه «اجازه».
3. **Rate limiting** — چند limiter روی یک route (IP و site)، کلید مناسب هر endpoint، و اینکه چرا باید بعد از احراز هویت قرار بگیرد.
4. **ترتیب middleware** — هر لایه پاسخ مخصوص خودش دارد (401، 403، 429) و ترتیب معنای خطا را تعیین می‌کند.
5. **عمر توکن و کاهش نوشتن** — انقضا بر اساس عدم فعالیت و throttle کردن `last_seen_at`.
6. **Migration جدید به‌جای ویرایش قدیمی** — دیتابیسی که برش ۰ را دارد با `migrate` ارتقا می‌یابد (در این برش روی داده واقعی تست شد).
7. **حریم خصوصی** — IP چیست، چه کسی می‌بیند، پشت proxy چه می‌شود.
8. **تعبیه در صفحه دیگران** — Shadow DOM، عدم آلوده کردن globals، یک فایل واحد.

## تفاوت‌ها با طرح تأییدشده (آگاهانه)

- اعتبارسنجی Origin در **middleware** (برای پاسخ 403 معنادار) و callback کانال است، نه داخل guard (که فقط 401 می‌داد). نتیجه همان است: REST و کانال هر دو پوشش داده شدند.
- limiter ی `widget-read` (۶۰ در دقیقه) روی `GET /widget/conversation` اضافه شد؛ بدون آن یک endpoint ی خواندنی بدون سقف می‌ماند.
- تنظیمات realtime در پاسخ `GET /widget/conversation` می‌آید تا تگ نصب فقط دو attribute داشته باشد.
- `config/cors.php` منتشر شد (برای expose کردن `Retry-After`)؛ مقدار `*` ماند.
- ویجت دیگر dev server و `.env` ندارد: `npm run build` (یا `npm run dev` = بازسازی خودکار) و `npm run demo` برای سرو `dist/`.

## عمداً در این برش نیست

تأیید هویت visitor از سمت سایت مشتری با HMAC (برش ۸)، مدیریت site ها و origin ها از پنل (بعد از احراز هویت اپراتور، برش ۲)، CAPTCHA و تشخیص ربات، بلاک‌لیست IP (داده‌اش را داریم، ساز‌وکارش نه)، محدودسازی Origin در خود Reverb (فهرست پویا پشتیبانی نمی‌شود؛ با احراز کانال پوشش داده می‌شود).
