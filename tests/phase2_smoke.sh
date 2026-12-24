#!/usr/bin/env bash
# Phase 2 smoke tests. Starts its own MariaDB + PHP server, builds a fresh DB, exercises the app over HTTP.
cd "$(dirname "$0")/.."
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
rm -f uploads/questions/*.{png,jpg,gif,webp} 2>/dev/null
php database/create_admin.php admin@example.com "AdminPass123" Ada Min >/dev/null
HASH=$(php -r 'echo password_hash("InstrPass123", PASSWORD_DEFAULT);')
mysql -uroot video_lms -e "INSERT INTO users (role_id,email,password_hash,approval_status) VALUES (2,'i1@example.com','$HASH','approved'),(2,'i2@example.com','$HASH','approved'); INSERT INTO user_profiles (user_id,first_name,last_name) VALUES (2,'Ina','One'),(3,'Ivo','Two');"
nohup php -S 127.0.0.1:8099 -t public public/router.php >/tmp/php.log 2>&1 &
sleep 2
B=http://127.0.0.1:8099
base64 -d > /tmp/t.png <<< "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=="
echo "not an image" > /tmp/fake.png

login(){ rm -f $1; local t=$(curl -s -c $1 -b $1 $B/login | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -c $1 -b $1 -d "_csrf=$t&email=$2&password=$3" -o /dev/null $B/login; }
csrf(){ curl -s -c $1 -b $1 "$B/$2" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
A=/tmp/ja; I1=/tmp/ji1; I2=/tmp/ji2
login $A admin@example.com AdminPass123; login $I1 i1@example.com InstrPass123; login $I2 i2@example.com InstrPass123
cnt(){ mysql -uroot -N video_lms -e "$1"; }

echo "== create text question (type 1)"
T=$(csrf $A admin/questions/create)
code=$(curl -s -b $A -c $A -o /dev/null -w "%{http_code}" -F _csrf=$T -F "title=What is 2+2?" -F type_id=1 -F difficulty=low -F status=published \
  -F "options[0][text]=3" -F "options[1][text]=4" -F "options[1][correct]=1" -F "options[2][text]=5" $B/admin/questions)
ok "create redirects" $code 302
ok "question row" "$(cnt "select count(*) from questions where title='What is 2+2?'")" 1
ok "3 options saved" "$(cnt "select count(*) from question_options where question_id=1")" 3
ok "1 correct option" "$(cnt "select count(*) from question_options where question_id=1 and is_correct=1")" 1

echo "== validation"
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=No correct" -F type_id=1 -F difficulty=low -F "options[0][text]=a" -F "options[1][text]=b" $B/admin/questions
ok "no-correct rejected" "$(cnt "select count(*) from questions where title='No correct'")" 0
page=$(curl -s -b $A -c $A $B/admin/questions/create); has "error flashed" "$page" "Mark at least one option as correct"
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Two correct single" -F type_id=1 -F difficulty=low -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" -F "options[1][correct]=1" $B/admin/questions
ok "2 correct w/o multi rejected" "$(cnt "select count(*) from questions where title='Two correct single'")" 0
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Multi ok" -F type_id=1 -F difficulty=high -F allow_multiple_answers=1 -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" -F "options[1][correct]=1" -F "options[2][text]=c" $B/admin/questions
ok "multi-answer accepted" "$(cnt "select count(*) from questions where title='Multi ok'")" 1

echo "== image types + upload security"
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Needs image" -F type_id=2 -F difficulty=medium -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" $B/admin/questions
ok "type 2 w/o image rejected" "$(cnt "select count(*) from questions where title='Needs image'")" 0
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Fake image" -F type_id=2 -F difficulty=medium -F "question_image=@/tmp/fake.png;type=image/png" -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" $B/admin/questions
ok "text file disguised as png rejected" "$(cnt "select count(*) from questions where title='Fake image'")" 0
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Real image" -F type_id=2 -F difficulty=medium -F "question_image=@/tmp/t.png;type=image/png" -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" $B/admin/questions
IMG=$(cnt "select image from questions where title='Real image'")
ok "image stored with hash name" "$(echo $IMG | grep -cE '^questions/[a-f0-9]{32}\.png$')" 1
ok "file on disk" "$(ls uploads/$IMG >/dev/null 2>&1 && echo yes)" yes
ok "media served" "$(curl -s -b $A -o /dev/null -w '%{http_code} %{content_type}' $B/media/$IMG)" "200 image/png"
ok "media needs login" "$(curl -s -o /dev/null -w '%{http_code}' $B/media/$IMG)" 302
ok "path traversal blocked" "$(curl -s -b $A -o /dev/null -w '%{http_code}' "$B/media/questions/..%2F..%2Fconfig%2Fdatabase.php")" 404
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Image options" -F type_id=3 -F difficulty=critical -F "options[0][correct]=1" -F "options[0][text]=" -F "option_images[0]=@/tmp/t.png;type=image/png" -F "options[1][text]=" -F "option_images[1]=@/tmp/t.png;type=image/png" $B/admin/questions
ok "type 3 image options saved" "$(cnt "select count(*) from question_options o join questions q on q.id=o.question_id where q.title='Image options' and o.option_image is not null")" 2

echo "== edit keeps option ids, removes dropped option"
QID=1; IDS=$(cnt "select group_concat(id order by sort_order) from question_options where question_id=1"); O1=$(echo $IDS | cut -d, -f1); O2=$(echo $IDS | cut -d, -f2)
T=$(csrf $A admin/questions/1/edit)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=What is 2+2? (edited)" -F type_id=1 -F difficulty=medium -F status=published \
  -F "options[0][id]=$O2" -F "options[0][text]=four" -F "options[0][correct]=1" -F "options[1][id]=$O1" -F "options[1][text]=three" $B/admin/questions/1
ok "title updated" "$(cnt "select title from questions where id=1")" "What is 2+2? (edited)"
ok "option count now 2" "$(cnt "select count(*) from question_options where question_id=1")" 2
ok "option id preserved + reordered" "$(cnt "select id from question_options where question_id=1 order by sort_order limit 1")" $O2

echo "== grading (server side)"
OUT=$(php -r 'require "core/bootstrap.php"; use App\Services\Questions\QuestionTypeRegistry as R;
$h=R::for("text_options"); $c=Core\Database::fetchValue("select id from question_options where question_id=1 and is_correct=1"); $w=Core\Database::fetchValue("select id from question_options where question_id=1 and is_correct=0");
echo json_encode([$h->grade(1,["option_ids"=>[$c]])["is_correct"], $h->grade(1,["option_ids"=>[$w]])["is_correct"], $h->grade(1,["option_ids"=>[$c,$w]])["is_correct"], $h->grade(1,["option_ids"=>[]])["is_correct"], isset($h->publicPayload(1)["options"][0]["is_correct"])]);')
ok "correct/wrong/both/none/no-leak" "$OUT" "[true,false,false,false,false]"

echo "== listing: pagination, filter, sort"
for n in $(seq 1 14); do T=$(csrf $A admin/questions/create); curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Bulk Q $n" -F type_id=1 -F difficulty=medium -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" $B/admin/questions; done
TOTAL=$(cnt "select count(*) from questions where deleted_at is null")
p1=$(curl -s -b $A "$B/admin/questions"); has "total shown" "$p1" "$TOTAL records"
ok "page 1 has 10 rows" "$(echo "$p1" | grep -c 'class="row-check"')" 10
p2=$(curl -s -b $A "$B/admin/questions?page=2"); ok "page 2 has remainder" "$(echo "$p2" | grep -c 'class="row-check"')" $((TOTAL-10))
pf=$(curl -s -b $A "$B/admin/questions?difficulty=critical"); has "filter critical" "$pf" "Image options"; nohas "filter excludes others" "$pf" "Bulk Q"
ps=$(curl -s -b $A "$B/admin/questions?q=Bulk+Q+1&sort=title&dir=asc"); has "search+sort" "$ps" "Bulk Q 1"; nohas "search excludes" "$ps" "Multi ok"
ok "SQL injection in sort is inert" "$(curl -s -b $A -o /dev/null -w '%{http_code}' "$B/admin/questions?sort=title;DROP+TABLE+users&dir=asc")" 200
ok "users table intact" "$(cnt 'select count(*) from users')" 3

echo "== instructor isolation"
T=$(csrf $I1 instructor/questions/create)
curl -s -b $I1 -c $I1 -o /dev/null -F _csrf=$T -F "title=Ina question" -F type_id=1 -F difficulty=low -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" $B/instructor/questions
MINE=$(cnt "select id from questions where title='Ina question'")
l1=$(curl -s -b $I1 $B/instructor/questions); has "i1 sees own" "$l1" "Ina question"; nohas "i1 hides admin's" "$l1" "Multi ok"
l2=$(curl -s -b $I2 $B/instructor/questions); nohas "i2 doesn't see i1's" "$l2" "Ina question"
ok "i2 edit i1's -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' $B/instructor/questions/$MINE/edit)" 404
T=$(csrf $I2 instructor/questions/create)
ok "i2 delete i1's -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' -d _csrf=$T $B/instructor/questions/$MINE/delete)" 404
ok "instructor blocked from admin area" "$(curl -s -b $I1 -o /dev/null -w '%{http_code}' $B/admin/questions)" 403
ok "admin blocked from instructor area" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/instructor/questions)" 403
mysql -uroot video_lms -e "UPDATE admin_settings SET setting_value='1' WHERE setting_key='instructor_questions_need_approval'"
T=$(csrf $I1 instructor/questions/create)
curl -s -b $I1 -c $I1 -o /dev/null -F _csrf=$T -F "title=Needs approval" -F type_id=1 -F difficulty=low -F status=published -F "options[0][text]=a" -F "options[0][correct]=1" -F "options[1][text]=b" $B/instructor/questions
ok "approval setting forces draft" "$(cnt "select status from questions where title='Needs approval'")" draft

echo "== delete protections"
ok "GET delete has no route" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/admin/questions/1/delete)" 404
ok "POST delete w/o CSRF -> 419" "$(curl -s -b $A -o /dev/null -w '%{http_code}' -X POST $B/admin/questions/1/delete)" 419
mysql -uroot video_lms -e "INSERT INTO lessons (created_by,title,slug,video_url) VALUES (1,'L','l','http://x/y.mp4'); INSERT INTO lesson_questions (lesson_id,question_id,timestamp_seconds) VALUES (1,1,30);"
T=$(csrf $A admin/questions)
curl -s -b $A -c $A -o /dev/null -d _csrf=$T $B/admin/questions/1/delete
ok "in-use question not deleted" "$(cnt "select deleted_at is null from questions where id=1")" 1
Q5=$(cnt "select id from questions where title='Bulk Q 1'")
T=$(csrf $A admin/questions); curl -s -b $A -c $A -o /dev/null -d _csrf=$T $B/admin/questions/$Q5/delete
ok "unused question soft-deleted" "$(cnt "select deleted_at is not null from questions where id=$Q5")" 1
T=$(csrf $A admin/questions); curl -s -b $A -c $A -o /dev/null -d "_csrf=$T&action=draft&ids[]=2&ids[]=3" $B/admin/questions/bulk
ok "bulk -> draft" "$(cnt "select count(*) from questions where id in (2,3) and status='draft'")" 2

echo "== categories CRUD"
T=$(csrf $A admin/question-categories)
curl -s -b $A -c $A -o /dev/null -d "_csrf=$T&name=Physics&status=active" $B/admin/question-categories
ok "category created" "$(cnt "select count(*) from question_categories where name='Physics'")" 1
T=$(csrf $A admin/question-categories)
curl -s -b $A -c $A -o /dev/null -d "_csrf=$T&name=physics&status=active" $B/admin/question-categories
ok "duplicate name rejected" "$(cnt "select count(*) from question_categories where lower(name)='physics'")" 1
CID=$(cnt "select id from question_categories where name='Physics'")
T=$(csrf $A admin/question-categories); curl -s -b $A -c $A -o /dev/null -d "_csrf=$T&name=Physics II&status=inactive" $B/admin/question-categories/$CID
ok "category updated" "$(cnt "select concat(name,'/',slug,'/',status) from question_categories where id=$CID")" "Physics II/physics-ii/inactive"
T=$(csrf $A admin/question-categories); curl -s -b $A -c $A -o /dev/null -d "_csrf=$T" $B/admin/question-categories/$CID/delete
ok "category deleted" "$(cnt "select count(*) from question_categories where id=$CID")" 0
T=$(csrf $A admin/lesson-categories); curl -s -b $A -c $A -o /dev/null -d "_csrf=$T&name=Labs" $B/admin/lesson-categories
ok "lesson category created" "$(cnt "select count(*) from lesson_categories where name='Labs'")" 1

echo "== php errors"
ok "no PHP warnings/fatals" "$(grep -ciE 'warning|fatal|notice|deprecated' /tmp/php.log)" 0
mysqladmin -uroot shutdown 2>/dev/null
echo; echo "RESULT: $PASS passed, $FAIL failed"; [ $FAIL -eq 0 ]
