#!/usr/bin/env bash
#
# Real-concurrency check for message numbering, idempotency and the conversation lifecycle.
#
# PHPUnit runs on SQLite inside one process, where row locks never contend, so it cannot show that two
# requests arriving at the same moment get distinct, gap-free `seq` numbers or that a retry racing the
# original is stored once. This script can: it starts a multi-worker PHP server against the REAL database
# from backend/.env (MySQL/MariaDB) and fires parallel requests with curl.
#
# WARNING: it runs `migrate:fresh --seed` - it WIPES the configured database. Local development only.
#
# Needs: MySQL/MariaDB (as configured in .env), Redis, curl, xargs, python3.
# Usage: scripts/concurrency-check.sh [port]      (default 8010)

set -u
cd "$(dirname "$0")/.."

PORT="${1:-8010}"
API="http://127.0.0.1:${PORT}/api/v1"
ORIGIN="http://localhost:5174"
SITE_KEY="demo-site-key-local"
SERVER_PID=""
FAILURES=0

cleanup() { [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null; }
trap cleanup EXIT

pass() { echo "   ok   $1"; }
fail() { echo "   FAIL $1"; FAILURES=$((FAILURES + 1)); }
check() { if [ "$2" = "$3" ]; then pass "$1 ($2)"; else fail "$1: expected '$3', got '$2'"; fi; }
sql() { php artisan tinker --execute="echo \Illuminate\Support\Facades\DB::selectOne(\"$1\")->v;" 2>/dev/null | tr -d '\n'; }

echo "This wipes the database in backend/.env. Press Ctrl+C within 3 seconds to cancel."; sleep 3

php artisan migrate:fresh --seed --force >/dev/null 2>&1 || { echo "migrate:fresh failed"; exit 2; }
redis-cli flushall >/dev/null 2>&1 || true

# `artisan serve` ignores PHP_CLI_SERVER_WORKERS unless --no-reload is given and silently runs ONE
# worker otherwise; every "concurrent" result would then be a serial one. So verify, don't assume.
PHP_CLI_SERVER_WORKERS=${WORKERS:-12} php artisan serve --no-reload --port="$PORT" >/dev/null 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:${PORT}/up" && break; sleep 0.5; done

JSON=(-H "Accept: application/json" -H "Content-Type: application/json")

# Count the server's worker processes instead of timing requests (timings are noisy). The PHP built-in
# server forks one process per worker; fewer than MIN_WORKERS means requests would be handled one at a
# time and every "concurrent" result below would really be a serial one.
MIN_WORKERS=4
descendants() {
  ps -eo pid=,ppid=,comm= | awk -v root="$1" '
    { parent[$1] = $2; name[$1] = $3 }
    END { for (p in parent) { q = p; while (q in parent) { if (parent[q] == root) { if (name[p] ~ /php/) n++; break } q = parent[q] } } print n + 0 }'
}
sleep 1
WORKER_PROCESSES=$(descendants "$SERVER_PID")
echo "   server worker processes: $WORKER_PROCESSES (need at least $MIN_WORKERS)"
if [ "$WORKER_PROCESSES" -lt "$MIN_WORKERS" ]; then
  echo "ABORT: the server is not running several workers, so this check would prove nothing."
  exit 2
fi

visitor_token() { curl -s -X POST "$API/widget/session" "${JSON[@]}" -H "Origin: $ORIGIN" -d "{\"site_key\":\"$SITE_KEY\"}" | sed -E 's/.*"token":"([^"]+)".*/\1/'; }
OP=$(curl -s -X POST "$API/auth/login" "${JSON[@]}" -d '{"email":"owner@example.com","password":"password"}' | sed -E 's/.*"token":"([^"]+)".*/\1/')
export API OP ORIGIN
post_v() { curl -s -o /dev/null -w "%{http_code}\n" -X POST "$API/widget/messages" -H "Accept: application/json" -H "Content-Type: application/json" -H "Origin: $ORIGIN" -H "Authorization: Bearer $1" -d "{\"body\":\"$2\",\"client_message_id\":\"$3\"}"; }
post_o() { curl -s -o /dev/null -w "%{http_code}\n" -X POST "$API/panel/conversations/$1/messages" -H "Accept: application/json" -H "Content-Type: application/json" -H "Authorization: Bearer $OP" -d "{\"body\":\"$2\",\"client_message_id\":\"$3\"}"; }
export -f post_v post_o
newid() { cat /proc/sys/kernel/random/uuid; }; export -f newid
counts() { sort | uniq -c | awk '{printf "%s x%s  ", $2, $1}'; }

echo "A. 18 parallel FIRST messages of a brand-new visitor (one conversation must result)"
V1=$(visitor_token)
statuses=$(seq 1 18 | xargs -P 18 -I{} bash -c 'post_v '"$V1"' "first-{}" $(newid)' | counts)
check "all accepted" "$statuses" "201 x18  "
check "conversations created" "$(sql "select count(*) v from conversations")" "1"
check "seq numbers 1..18, no gaps" "$(sql "select concat(min(seq),'-',max(seq),'/',count(distinct seq)) v from messages")" "1-18/18"
check "conversation counter" "$(sql "select last_seq v from conversations limit 1")" "18"

echo "B. 60 operator replies + visitor messages into ONE conversation at once"
CID=$(sql "select id v from conversations limit 1")
( seq 1 60 | xargs -P 30 -I{} bash -c 'post_o '"$CID"' "o-{}" $(newid)' > /tmp/conc-ops.$$ ) &
OPS_PID=$!
( seq 1 2  | xargs -P 2  -I{} bash -c 'post_v '"$V1"' "v-{}" $(newid)' > /tmp/conc-vis.$$ ) &
VIS_PID=$!
# Wait for these two only: a bare `wait` would also wait for the background server and never return.
wait "$OPS_PID" "$VIS_PID"
check "operator replies all accepted" "$(counts < /tmp/conc-ops.$$)" "201 x60  "
rm -f /tmp/conc-ops.$$ /tmp/conc-vis.$$
total=$(sql "select count(*) v from messages where conversation_id='$CID'")
check "numbers are unique" "$(sql "select count(distinct seq) v from messages where conversation_id='$CID'")" "$total"
check "numbers have no gaps" "$(sql "select max(seq) v from messages where conversation_id='$CID'")" "$total"
check "counter equals the last number" "$(sql "select last_seq v from conversations where id='$CID'")" "$total"

echo "C. 18 parallel requests carrying the SAME client_message_id (visitor)"
V2=$(visitor_token); SAME=$(newid)
statuses=$(seq 1 18 | xargs -P 18 -I{} bash -c 'post_v '"$V2"' "same" '"$SAME" | counts)
check "one created, the rest are replays" "$statuses" "200 x17  201 x1  "
check "stored once" "$(sql "select count(*) v from messages where client_message_id='$SAME'")" "1"

echo "D. 40 parallel requests carrying the SAME client_message_id (operator)"
CID2=$(sql "select conversation_id v from messages where client_message_id='$SAME'"); SAME2=$(newid)
statuses=$(seq 1 40 | xargs -P 30 -I{} bash -c 'post_o '"$CID2"' "same-op" '"$SAME2" | counts)
check "one created, the rest are replays" "$statuses" "200 x39  201 x1  "
check "stored once" "$(sql "select count(*) v from messages where client_message_id='$SAME2'")" "1"
check "no number was wasted on the replays" "$(sql "select group_concat(seq order by seq) v from messages where conversation_id='$CID2'")" "1,2"

op_post() { curl -s -o /dev/null -w "%{http_code}\n" -X POST "$API/panel/conversations/$1/$2" -H "Accept: application/json" -H "Content-Type: application/json" -H "Authorization: Bearer $OP" -d '{}'; }
export -f op_post

# The rate limiters share the cache: reset their counters so earlier scenarios do not trip them.
redis-cli flushall >/dev/null 2>&1
echo "E. a closed conversation: 15 visitor messages and 10 reopen requests at once (the visitor may never end up with two active conversations)"
V3=$(visitor_token)
post_v "$V3" "before close" "$(newid)" >/dev/null
OLD=$(sql "select c.id v from conversations c join messages m on m.conversation_id=c.id where m.body='before close'")
op_post "$OLD" close >/dev/null
( seq 1 15 | xargs -P 15 -I{} bash -c 'post_v '"$V3"' "after-{}" $(newid)' > /tmp/conc-e-vis.$$ ) &
EV=$!
( seq 1 10 | xargs -P 10 -I{} bash -c 'op_post '"$OLD"' reopen' > /tmp/conc-e-op.$$ ) &
EO=$!
wait "$EV" "$EO"
check "every visitor message accepted" "$(counts < /tmp/conc-e-vis.$$)" "201 x15  "
check "reopen answered 200 or 409, never an error" "$(grep -vcE '^(200|409)$' /tmp/conc-e-op.$$)" "0"
rm -f /tmp/conc-e-vis.$$ /tmp/conc-e-op.$$
VID=$(sql "select visitor_id v from conversations where id='$OLD'")
check "at most one non-closed conversation for the visitor" "$(sql "select count(*) v from conversations where visitor_id=$VID and status<>'closed'")" "1"
check "all 16 messages stored" "$(sql "select count(*) v from messages where visitor_id=$VID")" "16"
check "numbers gap-free in every conversation" "$(sql "select count(*) v from conversations c where c.last_seq <> (select count(*) from messages m where m.conversation_id=c.id) or c.last_seq <> (select coalesce(max(seq),0) from messages m where m.conversation_id=c.id)")" "0"

redis-cli flushall >/dev/null 2>&1
echo "F. 30 operator replies racing 5 close requests on one conversation"
V4=$(visitor_token); post_v "$V4" "open it" "$(newid)" >/dev/null
CID4=$(sql "select c.id v from conversations c join messages m on m.conversation_id=c.id where m.body='open it'")
( seq 1 30 | xargs -P 30 -I{} bash -c 'post_o '"$CID4"' "r-{}" $(newid)' > /tmp/conc-f-rep.$$ ) &
FR=$!
( sleep 0.12; seq 1 5 | xargs -P 5 -I{} bash -c 'op_post '"$CID4"' close' > /tmp/conc-f-close.$$ ) &
FC=$!
wait "$FR" "$FC"
check "replies are accepted (201) or refused because closed (409), never an error" "$(grep -vcE '^(201|409)$' /tmp/conc-f-rep.$$)" "0"
check "closing always succeeds" "$(counts < /tmp/conc-f-close.$$)" "200 x5  "
accepted=$(grep -c '^201$' /tmp/conc-f-rep.$$)
echo "   (replies accepted before the close: $accepted of 30)"
check "the close landed in the middle of the replies (so this was a real race)" "$([ "$accepted" -gt 0 ] && [ "$accepted" -lt 30 ] && echo yes || echo no)" "yes"
rm -f /tmp/conc-f-rep.$$ /tmp/conc-f-close.$$
check "exactly the accepted replies were stored" "$(sql "select count(*) v from messages where conversation_id='$CID4' and sender_type='operator'")" "$accepted"
check "the conversation ends closed" "$(sql "select status v from conversations where id='$CID4'")" "closed"
check "numbers gap-free" "$(sql "select concat(last_seq,'/',(select count(*) from messages where conversation_id='$CID4'),'/',(select max(seq) from messages where conversation_id='$CID4')) v from conversations where id='$CID4'")" "$((accepted + 1))/$((accepted + 1))/$((accepted + 1))"

echo
if [ "$FAILURES" -eq 0 ]; then echo "All concurrency checks passed."; else echo "$FAILURES check(s) FAILED."; exit 1; fi
