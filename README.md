# my-chat-app

یک پلتفرم پشتیبانی آنلاین و چت سازمانی (مشابه Goftino / Crisp): ویجت چت برای بازدیدکنندگان سایت‌ها و پنل برای اپراتورها.

| بخش | تکنولوژی | مسیر |
|---|---|---|
| API و WebSocket | Laravel 13 (API-only)، MySQL، Redis، Reverb | `backend/` |
| پنل اپراتور | Vue 3 + Vite | `frontend/panel/` |
| ویجت بازدیدکننده | Vue 3 + Vite | `frontend/widget/` |

توسعه به‌صورت **برش‌های عمودی** (vertical slice) انجام می‌شود. وضعیت فعلی: **برش ۳ب (چرخه‌ی عمر گفتگو، خوانده‌نشده و Seen)**. سند هر برش: [`docs/slice-0.md`](docs/slice-0.md)، [`docs/slice-1.md`](docs/slice-1.md)، [`docs/slice-2a.md`](docs/slice-2a.md)، [`docs/slice-2b.md`](docs/slice-2b.md)، [`docs/slice-2c.md`](docs/slice-2c.md)، [`docs/slice-3a.md`](docs/slice-3a.md)، [`docs/slice-3b.md`](docs/slice-3b.md)، راهنمای تست دستی برش ۳: [`docs/slice-3-testing.md`](docs/slice-3-testing.md).

## راه‌اندازی (بدون Docker)

### پیش‌نیازها
- PHP 8.3+ با اکستنشن‌های `pdo_mysql`، `redis`، `mbstring`، `xml`، `curl`، `zip`، `pcntl`
- Composer 2، Node.js 22+
- MySQL 8 (یا MariaDB 10.11+) و Redis 7، نصب‌شده روی سیستم و در حال اجرا

### بک‌اند
```sh
mysql -uroot -e "CREATE DATABASE my_chat_app CHARACTER SET utf8mb4"

cd backend
cp .env.example .env      # در صورت نیاز DB_USERNAME / DB_PASSWORD را تنظیم کنید
composer setup            # composer install + key:generate + migrate --seed
composer dev              # سرور API (:8000)، Reverb (:8080)، queue worker و لاگ‌ها
```

### فرانت‌اند (دو ترمینال جدا)
```sh
cd frontend/panel  && cp .env.example .env && npm install && npm run dev            # http://localhost:5173
cd frontend/widget && npm install && npm run build && npm run demo                  # http://localhost:5174
```

ویجت یک فایل واحد است (`frontend/widget/dist/widget.js`) و صفحه `:5174` یک «سایت مشتری» نمونه است که آن را با یک تگ `<script>` لود می‌کند. بعد از تغییر کد ویجت، `npm run build` (یا `npm run dev` برای بازسازی خودکار) را اجرا و صفحه را رفرش کنید.

### ورود به پنل
پنل صفحه ورود دارد. `db:seed` یک مالک **فقط برای توسعه محلی** می‌سازد (روی سرور واقعی seed نکنید):

| ایمیل | رمز |
|---|---|
| `owner@example.com` | `password` |

برای ساخت workspace جدید با مالکش (رمز را تعاملی می‌پرسد، یا با `--password=...`):
```sh
cd backend && php artisan workspace:create "Acme Support" boss@acme.com --owner-name="Boss"
```

### مدیریت تیم و سایت‌ها
پس از ورود، تب **Team** (همه نقش‌ها) و تب **Sites** (فقط owner و admin) را ببینید. در Sites هر سایت کلید و origin های مجاز و قطعه کد نصب ویجت را دارد؛ آدرس ویجت در قطعه کد از `VITE_WIDGET_URL` (در `frontend/panel/.env`) می‌آید. نقش‌ها و قواعد در [`docs/slice-2b.md`](docs/slice-2b.md).

### امتحان چت
وارد پنل (`:5173`) شوید، بعد در صفحه ویجت (`:5174`) روی «Chat» بزنید و پیام بفرستید؛ همان لحظه در پنل ظاهر می‌شود و می‌توانید جواب بدهید.

### نصب ویجت روی یک سایت
```html
<script src="https://your-cdn/widget.js" data-site-key="SITE_KEY" data-api-url="https://api.example.com/api/v1" async></script>
```
فقط origin هایی که در `sites.allowed_origins` ثبت شده‌اند می‌توانند از `SITE_KEY` استفاده کنند (قالب‌ها و قاعده fail-closed در [`docs/slice-1.md`](docs/slice-1.md)). seeder سایت نمونه را برای `http://localhost:5174` مجاز می‌کند.

### بعد از گرفتن کد جدید
```sh
cd backend && composer install && php artisan migrate && php artisan db:seed
```
`db:seed` لازم است: سایت‌هایی که قبل از برش ۱ ساخته شده‌اند `allowed_origins` ندارند و تا ثبت origin بسته می‌مانند.

`PANEL_DEV_TOKEN` و `VITE_PANEL_TOKEN` حذف شده‌اند؛ اگر در `.env` های محلی‌تان مانده‌اند بی‌اثرند و می‌توانید پاکشان کنید. توکن‌های منقضی را `sanctum:prune-expired` پاک می‌کند که روزانه زمان‌بندی شده است؛ در production اجرای `php artisan schedule:work` (یا cron) لازم است.

### تست و کیفیت کد
```sh
cd backend
composer test             # PHPUnit روی SQLite in-memory
vendor/bin/pint --test    # بررسی استایل
cd ../frontend/panel && npm test   # ماتریس دسترسی فرانت (node --test)
```

## ساختار پوشه‌ها
```
backend/
  app/Actions/        منطق کاربردی (مثلاً SendMessage)
  app/Enums/          مقادیر مجاز (WorkspaceRole, ConversationStatus, SenderType)
  app/Events/         رویدادهای broadcast
  app/Http/           Controller نازک، Form Request، Resource، Middleware (Origin، فعالیت visitor)
  app/Support/        منطق کوچک بدون وابستگی به فریم‌ورک (OriginPolicy)
  app/Models/
  routes/api.php      /api/v1/...
  routes/channels.php مجوز کانال‌های WebSocket
docs/                 سند هر برش: تصمیم‌ها و مفاهیم
```
