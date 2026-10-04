# راهنمای تست دستی جامع (E2E) — برش ۳ (۳الف + ۳ب)

این راهنما کل برش ۳ را از دید کاربر و از دید دیتابیس/API بررسی می‌کند. هر سناریو «کارها» و «نتیجه‌ی مورد انتظار» دارد. اگر نتیجه فرق کرد، همان‌جا متوقف شوید و بگویید کدام مرحله و چه دیدید.

**موضوع‌ها:** شماره‌ی پیام (`seq`)، ارسال idempotent (`client_message_id`)، صفحه‌بندی و بازیابی بعد از قطعی، چرخه‌ی عمر گفتگو (open / pending / closed)، خوانده‌نشده در سطح تیم، «Seen»، بستن و بازکردن، و قید «حداکثر یک گفتگوی فعال برای هر بازدیدکننده».

---

## ۰) آماده‌سازی

### ۰.۱ کد و سرویس‌ها
```sh
git pull
cd backend && composer install && php artisan migrate     # migration های ۳الف و ۳ب
cd ../frontend/panel  && npm install && npm run build
cd ../widget && npm install && npm run build               # بعد از هر تغییر ویجت، دوباره build + رفرش
```
MySQL و Redis روشن باشند. بعد در ترمینال‌های جدا (یا `composer dev` که همه را اجرا می‌کند):

| سرویس | دستور | آدرس |
|---|---|---|
| API | `php artisan serve --port=8000` | :8000 |
| WebSocket | `php artisan reverb:start` | :8080 |
| صف | `php artisan queue:work redis --tries=1` | — |
| پنل | `cd frontend/panel && npm run dev` | http://127.0.0.1:5173 |
| سایت نمونه + ویجت | `cd frontend/widget && npm run demo` | http://localhost:5174 |

> بدون worker صف هیچ پیام realtime ای نمی‌رسد (پیام ذخیره می‌شود ولی زنده پخش نمی‌شود).

### ۰.۲ دیتابیس تمیز
```sh
cd backend && php artisan migrate:fresh --seed
```
مالک نمونه: `owner@example.com` / `password`.

### ۰.۳ سه «بازیگر»
| نام | چیست |
|---|---|
| **پنل ۱** | پنجره‌ی عادی مرورگر → http://127.0.0.1:5173 → ورود با owner |
| **پنل ۲** | پنجره‌ی incognito (یا مرورگر دیگر) → همان آدرس → همان کاربر |
| **ویجت** | یک پنجره‌ی دیگر → http://localhost:5174 → روی «Chat» بزنید (اگر فرم نام/ایمیل آمد، Skip) |

پنجره‌ی پنل ۱ و ویجت را **کنار هم** بگذارید که هر دو را ببینید.

### ۰.۴ ابزار خط فرمان
```sh
export API=http://localhost:8000/api/v1
export ORIGIN=http://localhost:5174
export SITE_KEY=demo-site-key-local
sql() { mariadb -uroot my_chat_app -e "$1"; }        # اگر MySQL دارید: mysql -uroot my_chat_app -e "$1"

# توکن اپراتور
export OP=$(curl -s -X POST $API/auth/login -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"owner@example.com","password":"password"}' | sed -E 's/.*"token":"([^"]+)".*/\1/')
# یک بازدیدکننده‌ی جدید (جدا از ویجت مرورگر)
export VT=$(curl -s -X POST $API/widget/session -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Origin: $ORIGIN" \
  -d "{\"site_key\":\"$SITE_KEY\"}" | sed -E 's/.*"token":"([^"]+)".*/\1/')
echo "OP=${OP:0:12}…  VT=${VT:0:12}…"
vpost() { curl -s -w '\n→ HTTP %{http_code}\n' -X POST $API/widget/messages -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Origin: $ORIGIN" -H "Authorization: Bearer $VT" -d "$1"; }
opost() { curl -s -w '\n→ HTTP %{http_code}\n' -X POST "$API/panel/conversations/$1/$2" -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Authorization: Bearer $OP" -d "${3:-{\}}"; }
```
(برای `jq` لازم نیست؛ خروجی‌ها را با چشم می‌خوانید.)

---

# بخش الف — برش ۳الف

## الف۱) ترتیب و شماره‌ی پیام (`seq`)
**کارها (با UI):** از ویجت پیام‌های `a1`، `a2`، `a3` را بفرستید. در پنل ۱ گفتگو را باز کنید و `r1` را جواب بدهید. دوباره از ویجت `a4`.

**انتظار:** همه جا به همین ترتیب. بعد:
```sh
sql "select seq, sender_type, body from messages order by seq;"
sql "select id, last_seq, status from conversations;"
```
- `seq` برابر 1، 2، 3، 4، 5 است؛ بدون حفره و بدون تکرار، بین بازدیدکننده و اپراتور مشترک.
- `last_seq` گفتگو برابر 5 است.

## الف۲) ارسال idempotent با `client_message_id` (curl)
```sh
KEY=$(cat /proc/sys/kernel/random/uuid)       # در macOS: uuidgen | tr A-Z a-z
vpost "{\"body\":\"hello curl\",\"client_message_id\":\"$KEY\"}"     # ۱) بار اول
vpost "{\"body\":\"hello curl\",\"client_message_id\":\"$KEY\"}"     # ۲) تکرار (retry)
vpost "{\"body\":\"something else\",\"client_message_id\":\"$KEY\"}" # ۳) همان کلید، متن دیگر
vpost '{"body":"no key"}'                                             # ۴) بدون کلید
vpost '{"body":"bad key","client_message_id":"short"}'                # ۵) کلید نامعتبر
```
**انتظار:**
1. `HTTP 201` و پیام (با `seq`، `client_message_id`).
2. `HTTP 200` و **همان `id` و همان `seq`** (پیام تازه ساخته نشد).
3. `HTTP 409` با پیام «already used for a different message».
4. `HTTP 422` — `client_message_id` الزامی است.
5. `HTTP 422` — فرمت (۸ تا ۳۶ نویسه‌ی حرف/عدد/`-`/`_`).

```sh
sql "select count(*) as n from messages where client_message_id='$KEY';"     # باید 1 باشد
```
همین را برای اپراتور هم امتحان کنید (شناسه‌ی گفتگو را از `sql "select id from conversations"` بردارید):
```sh
CID=<id گفتگو>; K2=$(cat /proc/sys/kernel/random/uuid)
opost $CID messages "{\"body\":\"op reply\",\"client_message_id\":\"$K2\"}"   # 201
opost $CID messages "{\"body\":\"op reply\",\"client_message_id\":\"$K2\"}"   # 200، همان پیام
opost $CID messages "{\"body\":\"other\",\"client_message_id\":\"$K2\"}"       # 409
```
**انتظار:** همان الگو؛ و پیام در پنل ۱ فقط یک بار دیده می‌شود.

## الف۳) ارسال خوش‌بینانه، شکست و Retry در UI
**کارها (ویجت):** DevTools مرورگر ویجت → Network → گزینه‌ی **Offline** را روشن کنید. پیام `offline msg` را بفرستید.

**انتظار:** حباب پیام کم‌رنگ می‌شود و بعد قرمز با «Not sent · Retry». دیتابیس هنوز آن را ندارد:
```sh
sql "select count(*) from messages where body='offline msg';"    # 0
```
**کارها:** Offline را خاموش کنید و روی **Retry** بزنید.

**انتظار:** حباب عادی می‌شود، «Not sent» می‌رود، **فقط یک** پیام در دیتابیس (`count = 1`) و در پنل ۱ فقط یک بار.

همین را در **پنل ۱** برای یک جواب اپراتور تکرار کنید (Offline → Send → Retry).

## الف۴) دابل‌کلیک
در ویجت متنی بنویسید و روی Send **دوبار پشت‌سرهم و سریع** کلیک کنید (یا Enter را چند بار بزنید). **انتظار:** فقط یک پیام.

## الف۵) «Load earlier messages» (۱۲۰ پیام)
گفتگوی فعلی را با ۱۲۰ پیام پر کنید:
```sh
cd backend && php artisan tinker --execute='
$c = App\Models\Conversation::withoutGlobalScopes()->latest("id")->first();
foreach (range(1, 120) as $i) {
  App\Models\Message::withoutGlobalScopes()->create(["workspace_id"=>$c->workspace_id,"conversation_id"=>$c->id,"visitor_id"=>$c->visitor_id,"sender_type"=>"visitor","body"=>"bulk $i","seq"=>$c->last_seq+$i]);
}
$c->update(["last_seq"=>$c->last_seq+120]);
'
```
(این پیام‌ها رویداد realtime ندارند؛ صفحه را رفرش کنید.)

**انتظار — ویجت:** رفرش کنید → «Chat» → فقط **۵۰ پیام آخر** (`bulk 71..120`) و بالای لیست «Load earlier messages». روی آن بزنید → ۵۰ تای قبلی اضافه می‌شود و **جای اسکرول عوض نمی‌شود** (همان پیامی که می‌خواندید می‌ماند). تا جایی ادامه دهید که دکمه ناپدید شود (همه‌ی پیام‌ها، با پیام‌های اولیه‌ی `a1…`).

**انتظار — پنل ۱:** گفتگو را باز کنید: ۵۰ پیام آخر و دکمه‌ی «Load earlier messages»؛ همان رفتار.

## الف۶) صفحه‌بندی API
```sh
curl -s "$API/widget/messages?limit=3" -H 'Accept: application/json' -H "Origin: $ORIGIN" -H "Authorization: Bearer $VT"
```
برای بازدیدکننده‌ی curl، چند پیام بفرستید و بعد (پیام‌های `seq` ۱ تا N):
```sh
w() { curl -s "$API/widget/messages$1" -H 'Accept: application/json' -H "Origin: $ORIGIN" -H "Authorization: Bearer $VT"; echo; }
w '?limit=2'                  # دو پیام آخر؛ meta.has_more_before = true
w '?limit=2&before_seq=3'     # seq 1 و 2 (قدیمی‌تر از 3)
w '?after_seq=1&limit=2'      # seq 2 و 3؛ meta.has_more_after اگر پیام بعدی هست
w '?before_seq=2&after_seq=1' # 422 (فقط یکی)
w '?limit=0'                  # 422
w '?limit=101'                # 422 (سقف 100)
```
**انتظار:** همیشه از قدیمی به جدید مرتب؛ `meta.last_seq` برابر آخرین شماره؛ ورودی‌های بد 422.

## الف۷) بازیابی بعد از قطع اتصال
**پنل ۱ آفلاین:** گفتگو را در پنل ۱ باز بگذارید. DevTools پنل ۱ → **Offline**. از ویجت دو پیام `gap-1` و `gap-2` بفرستید. (در پنل ۱ چیزی نمی‌آید.) Offline را خاموش کنید.

**انتظار:** ظرف چند ثانیه (زمان وصل‌شدن دوباره‌ی WebSocket) **هر دو** پیام، **به ترتیب** و **یک‌بار** ظاهر می‌شوند.

**ویجت آفلاین:** برعکس: ویجت Offline، از پنل ۱ جواب `gap-reply` بدهید، ویجت را Online کنید → جواب ظاهر می‌شود، یک‌بار.

## الف۸) حریم خصوصی payload بازدیدکننده
```sh
w '?limit=5'
```
**انتظار:** هر پیام فقط این کلیدها را دارد: `id, conversation_id, seq, sender_type, client_message_id, body, created_at`. در پیام‌های **اپراتور** `client_message_id` برابر `null` است و هیچ `sender`/`workspace_member_id` نیست. (در پنل، پیام‌های اپراتور نام فرستنده دارند.)

---

# بخش ب — برش ۳ب

برای وضوح، از اینجا با دیتابیس تمیز شروع کنید (`php artisan migrate:fresh --seed`)، پنل ۱، پنل ۲ و ویجت را دوباره باز کنید (ویجت: اگر قبلاً باز بوده، localStorage همان بازدیدکننده را نگه می‌دارد؛ برای بازدیدکننده‌ی تازه یک پنجره‌ی incognito جدید بسازید).

وضعیت را همیشه می‌توانید با این ببینید:
```sh
sql "select left(id,8) id, visitor_id v, status, last_seq, team_read_seq tr, visitor_read_seq vr, closed_at from conversations;"
```

## ب۱) چرخه‌ی وضعیت: open ⇄ pending
1. ویجت: `hello` بفرستید. → پنل ۱: گفتگو در تب **Active** با برچسب سبز **open**.
2. پنل ۱: گفتگو را باز کنید و `hi` جواب بدهید. → برچسب **pending** (زرد) در هدر و فهرست؛ `status=pending` در دیتابیس.
3. دوباره جواب بدهید (`more`). → همچنان pending.
4. ویجت: `thanks` بفرستید. → برگشت به **open**.

## ب۲) خوانده‌نشده در سطح تیم (دو پنل)
1. پنل ۱ و ۲ هر دو روی صفحه‌ی اصلی (گفتگویی انتخاب نشده).
2. ویجت: دو پیام `u1`، `u2`. → در **هر دو پنل** نشان قرمز **۱** و بعد **۲** کنار نام بازدیدکننده.
3. در پنل ۱ گفتگو را باز کنید. → نشان در **هر دو پنل** ناپدید می‌شود (خوانده‌شدن در سطح تیم است).
4. `sql "select team_read_seq, last_seq from conversations;"` → برابرند.
5. جواب‌های خود اپراتور هرگز نشان نمی‌سازند: پنل ۱ جواب بدهد → پنل ۲ نشان نمی‌گیرد.

## ب۳) «Seen» در هر دو جهت
1. **دیده‌شدن پیام بازدیدکننده توسط تیم:** (ب۲-۳) را که انجام دادید، در **ویجت** زیر **آخرین** پیام بازدیدکننده نوشته‌ی کوچک **Seen** هست (فقط یک جا، نه زیر همه).
2. **دیده‌شدن جواب توسط بازدیدکننده:** وقتی ویجت **باز** است و پنل ۱ جواب می‌دهد، زیر همان جواب در پنل ۱ **Seen** ظاهر می‌شود.
3. **ویجت بسته:** پنجره‌ی چت ویجت را ببندید (×). از پنل ۱ جواب `ping` بدهید. → روی دکمه‌ی ویجت نشان قرمز **۱**؛ در پنل ۱ زیر `ping` هنوز **Seen نیست**. ویجت را باز کنید → نشان می‌رود و در پنل ۱ زیر `ping` **Seen** ظاهر می‌شود (و فقط یک «Seen»، روی جدیدترین جواب دیده‌شده).
4. **تب پنهان:** در پنل ۱ یک تب دیگر مرورگر باز کنید (پنل را پنهان کنید). از ویجت پیام بفرستید. → پنل ۱ نشان را دارد ولی خوانده نمی‌شود (در ویجت «Seen» نمی‌آید). به تب پنل برگردید → خوانده می‌شود و «Seen» در ویجت می‌آید.
```sh
sql "select team_read_seq, visitor_read_seq, last_seq from conversations;"
```

## ب۴) بستن (Close)
1. پنل ۱: گفتگوی باز → **Close conversation**.
2. **انتظار:**
   - برچسب **closed** (خاکستری)، دکمه به **Reopen** تبدیل می‌شود، ورودی و دکمه‌ی Send غیرفعال با متن راهنما.
   - گفتگو از تب Active **هر دو پنل** حذف می‌شود و در تب **Closed** هست.
   - ویجت (بدون رفرش) پیام «This conversation was closed by our team…» را نشان می‌دهد.
3. `sql "select status, closed_at, closed_by from conversations;"` → `closed`، زمان، شناسه‌ی عضو.
4. دوباره **Close** (از طریق API): `opost $CID close` → `HTTP 200` و `closed_at` عوض **نمی‌شود** (idempotent).
5. جواب دادن به گفتگوی بسته از API:
```sh
opost $CID messages "{\"body\":\"too late\",\"client_message_id\":\"$(cat /proc/sys/kernel/random/uuid)\"}"    # HTTP 409
```

## ب۵) بازدیدکننده بعد از بسته‌شدن = گفتگوی جدید
1. (گفتگوی ب۴ بسته است.) از ویجت `new topic` بفرستید.
2. **انتظار:** ویجت تاریخچه‌ی قبلی را پاک می‌کند و فقط `new topic` را نشان می‌دهد؛ یادداشت بسته‌شدن می‌رود. پنل ۱ در تب Active یک گفتگوی **جدید** با نشان ۱ دارد؛ گفتگوی قدیمی در Closed می‌ماند.
```sh
sql "select left(id,8) id, visitor_id, status, last_seq from conversations;"     # دو ردیف از یک visitor: یکی closed، یکی open
sql "select left(conversation_id,8) c, seq, body from messages order by conversation_id, seq;"   # شماره‌گذاری گفتگوی جدید از 1 شروع می‌شود
```

## ب۶) بازکردن (Reopen) و قاعده‌ی «یک گفتگوی فعال»
1. پنل ۱ → تب **Closed** → گفتگوی قدیمی → **Reopen**.
2. **انتظار:** خطای قرمز «This visitor already has an active conversation.»؛ هیچ چیز تغییر نمی‌کند (`HTTP 409`).
3. گفتگوی جدید (Active) را **Close** کنید. حالا گفتگوی قدیمی را **Reopen** کنید → وضعیت **open**، به تب Active برمی‌گردد، `closed_at`/`closed_by` خالی.
4. ویجت را رفرش کنید → «Chat» → تاریخچه‌ی **گفتگوی قدیمی** دوباره دیده می‌شود (نه `new topic`).

## ب۷) قید دیتابیس (آخرین خط دفاع)
در حالتی که یک بازدیدکننده گفتگوی فعال دارد، مستقیماً در SQL یک گفتگوی فعال دوم برایش بسازید:
```sh
sql "select id, workspace_id, site_id, visitor_id from conversations where status<>'closed' limit 1;"
sql "insert into conversations (id, workspace_id, site_id, visitor_id, status, created_at, updated_at) values ('01TESTDUP0000000000000000A', <workspace_id>, <site_id>, <visitor_id>, 'open', now(), now());"
```
**انتظار:** `ERROR 1062 Duplicate entry … for key 'conversations_active_visitor_id_unique'`. با `status='closed'` همان insert **موفق** می‌شود (و بعداً پاکش کنید: `delete from conversations where id='01TESTDUP0000000000000000A';`).

## ب۸) بسته‌شدن در حالت آفلاین ویجت
1. ویجت: DevTools → **Offline**.
2. پنل ۱: گفتگوی فعال را Close کنید.
3. ویجت هنوز یادداشت بسته‌شدن را ندارد. Online کنید.
4. **انتظار:** ظرف چند ثانیه یادداشت «This conversation was closed…» ظاهر می‌شود (وضعیت بعد از اتصال دوباره از سرور گرفته می‌شود).

## ب۹) فهرست و فیلتر وضعیت (API)
```sh
curl -s "$API/panel/conversations?status=active" -H "Authorization: Bearer $OP" -H 'Accept: application/json'   # فقط open+pending
curl -s "$API/panel/conversations?status=closed" -H "Authorization: Bearer $OP" -H 'Accept: application/json'   # فقط closed
curl -s "$API/panel/conversations?status=bogus"  -H "Authorization: Bearer $OP" -H 'Accept: application/json'   # 422
```
**انتظار:** هر آیتم `status`, `unread_count`, `team_read_seq`, `visitor_read_seq`, `last_seq`, `closed_at` دارد.

## ب۱۰) cursor خواندن (API)
```sh
opost $CID read '{"seq":99999}'    # به last_seq محدود می‌شود، نه 99999
opost $CID read '{"seq":0}'        # cursor برنمی‌گردد عقب (team_read_seq کم نمی‌شود)
opost $CID read '{}'               # 422
opost $CID read '{"seq":-1}'       # 422
```
**انتظار:** `team_read_seq` فقط بالا می‌رود و از `last_seq` بیشتر نمی‌شود.

## ب۱۱) جداسازی workspace ها
```sh
cd backend && php artisan workspace:create "Other Co" other@example.com --owner-name="Other Owner" --password="other-password-123"
OP2=$(curl -s -X POST $API/auth/login -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"other@example.com","password":"other-password-123"}' | sed -E 's/.*"token":"([^"]+)".*/\1/')
for a in close reopen; do curl -s -o /dev/null -w "$a → %{http_code}\n" -X POST "$API/panel/conversations/$CID/$a" -H "Authorization: Bearer $OP2" -H 'Accept: application/json'; done
curl -s -o /dev/null -w "read → %{http_code}\n" -X POST "$API/panel/conversations/$CID/read" -H "Authorization: Bearer $OP2" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"seq":1}'
```
**انتظار:** هر سه `404` (نه 403) و وضعیت گفتگو دست‌نخورده. بدون توکن: `401`.

## ب۱۲) هم‌زمانی واقعی (اختیاری، دیتابیس را پاک می‌کند)
```sh
cd backend && bash scripts/concurrency-check.sh 8015
```
**انتظار:** آخرش `All concurrency checks passed.` سناریوهای A–D شماره‌گذاری و idempotency (برش ۳الف)، E (پیام‌های هم‌زمان بازدیدکننده در رقابت با Reopen؛ هرگز دو گفتگوی فعال) و F (جواب‌های اپراتور در رقابت با Close) هستند. اگر خطای «the server is not running several workers» داد، همین نشان می‌دهد سرور تک‌پردازه است و تست بی‌معنی می‌شود؛ این اسکریپت خودش آن را تشخیص می‌دهد.

## ب۱۳) تست‌های خودکار
```sh
cd backend && composer test && vendor/bin/pint --test        # ۳۶۷ تست
cd ../frontend/panel && npm test
```

---

## چک‌لیست خلاصه

| # | مورد | ✔ |
|---|---|---|
| الف۱ | `seq` بی‌حفره و مشترک بین طرفین | |
| الف۲ | retry همان کلید → 200 و همان پیام؛ متن دیگر → 409؛ بدون کلید → 422 | |
| الف۳ | آفلاین → «Not sent» → Retry → یک پیام | |
| الف۴ | دابل‌کلیک → یک پیام | |
| الف۵ | ۵۰ پیام آخر + Load earlier بدون پرش اسکرول (ویجت و پنل) | |
| الف۶ | `before_seq` / `after_seq` / `limit` و خطاهای 422 | |
| الف۷ | بعد از قطعی، پیام‌های جامانده به ترتیب و یک‌بار می‌آیند | |
| الف۸ | payload بازدیدکننده بدون هویت اپراتور | |
| ب۱ | open ⇄ pending | |
| ب۲ | خوانده‌نشده‌ی تیمی روی دو پنل | |
| ب۳ | Seen دوطرفه، نشان ویجت بسته، تب پنهان | |
| ب۴ | Close: UI، دیتابیس، idempotent، 409 برای جواب | |
| ب۵ | پیام بعد از Close → گفتگوی جدید با `seq` از ۱ | |
| ب۶ | Reopen: 409 در تداخل، موفق وقتی جا باز است | |
| ب۷ | قید دیتابیس (1062) | |
| ب۸ | Close در حالت آفلاین ویجت بازیابی می‌شود | |
| ب۹ | فیلتر `status` | |
| ب۱۰ | cursor خواندن فقط جلو و محدود | |
| ب۱۱ | workspace دیگر: 404 | |
| ب۱۲ | اسکریپت هم‌زمانی سبز | |

## اگر چیزی کار نکرد
- پیام‌ها فقط بعد از رفرش می‌آیند → worker صف یا Reverb اجرا نیست.
- ویجت «Chat» نشان نمی‌دهد → `npm run build` ویجت را اجرا نکرده‌اید یا origin مجاز نیست (`http://localhost:5174`).
- `409` برای ارسال از curl بازدیدکننده → همان `client_message_id` را با متن دیگر فرستاده‌اید؛ برای هر پیام جدید کلید جدید بسازید.
- `429` → محدودیت نرخ (مثلاً ۲۰ پیام در دقیقه برای هر بازدیدکننده)؛ یک دقیقه صبر کنید.
