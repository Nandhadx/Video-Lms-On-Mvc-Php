# Shared setup for smoke tests: fresh DB, admin + 2 instructors, PHP server, helpers. Source this file.
cd "$(dirname "${BASH_SOURCE[0]}")/.."
PASS=0; FAIL=0
ok(){ if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "  ok   $1"; else FAIL=$((FAIL+1)); echo "  FAIL $1 (expected '$3' got '$2')"; fi; }
has(){ if echo "$2" | grep -q -- "$3"; then PASS=$((PASS+1)); echo "  ok   $1"; else FAIL=$((FAIL+1)); echo "  FAIL $1 (missing '$3')"; fi; }
nohas(){ if echo "$2" | grep -q -- "$3"; then FAIL=$((FAIL+1)); echo "  FAIL $1 (unexpected '$3')"; else PASS=$((PASS+1)); echo "  ok   $1"; fi; }
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
nohup mysqld_safe --user=mysql >/tmp/mysqld.log 2>&1 &
for i in $(seq 1 30); do mysqladmin -uroot ping >/dev/null 2>&1 && break; sleep 1; done
mysql -uroot -e "DROP DATABASE IF EXISTS video_lms" && mysql -uroot < database/schema.sql && mysql -uroot < database/seed.sql
mysql -uroot -e "CREATE USER IF NOT EXISTS 'lms'@'127.0.0.1' IDENTIFIED BY 'lms'; GRANT ALL ON video_lms.* TO 'lms'@'127.0.0.1'; FLUSH PRIVILEGES;"
export DB_USER=lms DB_PASS=lms
rm -f uploads/*/[a-f0-9]*.{png,jpg,gif,webp,pdf} 2>/dev/null
php database/create_admin.php admin@example.com "AdminPass123" Ada Min >/dev/null
HASH=$(php -r 'echo password_hash("InstrPass123", PASSWORD_DEFAULT);')
mysql -uroot video_lms -e "INSERT INTO users (role_id,email,password_hash,approval_status) VALUES (2,'i1@example.com','$HASH','approved'),(2,'i2@example.com','$HASH','approved'); INSERT INTO user_profiles (user_id,first_name,last_name) VALUES (2,'Ina','One'),(3,'Ivo','Two');"
nohup php -S 127.0.0.1:8099 -t public public/router.php >/tmp/php.log 2>&1 &
sleep 2
B=http://127.0.0.1:8099
base64 -d > /tmp/t.png <<< "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=="
login(){ rm -f $1; local t=$(curl -s -c $1 -b $1 $B/login | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -c $1 -b $1 -d "_csrf=$t&email=$2&password=$3" -o /dev/null $B/login; }
csrf(){ curl -s -c $1 -b $1 "$B/$2" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
cnt(){ mysql -uroot -N video_lms -e "$1"; }
A=/tmp/ja; I1=/tmp/ji1; I2=/tmp/ji2
login $A admin@example.com AdminPass123; login $I1 i1@example.com InstrPass123; login $I2 i2@example.com InstrPass123
finish(){ echo "== php errors"; ok "no PHP warnings/fatals" "$(grep -ciE 'warning|fatal|notice|deprecated' /tmp/php.log)" 0; mysqladmin -uroot shutdown 2>/dev/null; echo; echo "RESULT: $PASS passed, $FAIL failed"; [ $FAIL -eq 0 ]; }
