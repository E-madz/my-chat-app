# my-chat-app

یک پلتفرم پشتیبانی آنلاین و چت سازمانی (مشابه Goftino / Crisp): ویجت چت برای بازدیدکنندگان سایت‌ها و پنل برای اپراتورها.

| بخش | تکنولوژی | مسیر |
|---|---|---|
| API و WebSocket | Laravel 13 (API-only)، MySQL، Redis، Reverb | `backend/` |
| پنل اپراتور | Vue 3 + Vite | `frontend/panel/` |
| ویجت بازدیدکننده | Vue 3 + Vite | `frontend/widget/` |

توسعه به‌صورت **برش‌های عمودی** (vertical slice) انجام می‌شود. وضعیت فعلی: **برش ۰ (Walking Skeleton)**، جزئیات در [`docs/slice-0.md`](docs/slice-0.md).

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
cd frontend/panel  && cp .env.example .env && npm install && npm run dev   # http://localhost:5173
cd frontend/widget && cp .env.example .env && npm install && npm run dev   # http://localhost:5174
```

حالا در صفحه ویجت (`:5174`) روی «Chat» بزنید و پیام بفرستید؛ همان لحظه در پنل (`:5173`) ظاهر می‌شود و می‌توانید جواب بدهید.

### تست و کیفیت کد
```sh
cd backend
composer test             # PHPUnit روی SQLite in-memory
vendor/bin/pint --test    # بررسی استایل
```

## ساختار پوشه‌ها
```
backend/
  app/Actions/        منطق کاربردی (مثلاً SendMessage)
  app/Enums/          مقادیر مجاز (WorkspaceRole, ConversationStatus, SenderType)
  app/Events/         رویدادهای broadcast
  app/Http/           Controller نازک، Form Request، Resource
  app/Models/
  routes/api.php      /api/v1/...
  routes/channels.php مجوز کانال‌های WebSocket
docs/                 سند هر برش: تصمیم‌ها و مفاهیم
```
