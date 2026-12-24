#!/usr/bin/env bash
source "$(dirname "$0")/_common.sh"

echo "== VideoService / TimeFormat units"
U=$(php -r 'require "core/bootstrap.php"; use App\Services\{VideoService as V, TimeFormat as T};
$u=["https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=5","https://youtu.be/dQw4w9WgXcQ","https://youtube.com/embed/dQw4w9WgXcQ","https://youtube.com/watch?v=bad","https://vimeo.com/76979871","https://player.vimeo.com/video/76979871","https://vimeo.com/channels/staffpicks/76979871","https://cdn.x.com/a/b.mp4?token=1","https://x.com/page","javascript:alert(1)","ftp://x.com/a.mp4","https://evil.com/watch?v=dQw4w9WgXcQ","https://youtube.evil.com/watch?v=dQw4w9WgXcQ"];
echo implode(",", array_map(fn($x)=>V::parse($x)["ok"]?V::parse($x)["provider"]:"X", $u));
echo "|", implode(",", array_map(fn($x)=>var_export(T::parse($x),true), ["90","1:30","01:02:03","0:00","","abc","1:75","75:00"]));
echo "|", T::format(90), ",", T::format(3723);')
ok "url parsing" "${U%%|*}" "youtube,youtube,youtube,X,vimeo,vimeo,vimeo,mp4,X,X,X,X,X"
ok "time parsing" "${U#*|}" "90,90,3723,0,NULL,NULL,NULL,4500|1:30,1:02:03"

# seed questions: 1 admin published, 2 admin draft, 3 i1 published, 4 i2 published
mysql -uroot video_lms -e "INSERT INTO questions (created_by,type_id,title,difficulty,status) VALUES (1,1,'Admin Q published',  'low','published'),(1,1,'Admin Q draft','low','draft'),(2,1,'I1 Q published','low','published'),(3,1,'I2 Q published','low','published'),(1,1,'Admin Q three','high','published');"

post_lesson(){ # $1 cookie  $2 prefix  $3 path-suffix ('' or '/ID')  rest: -F args
  local c=$1 p=$2 s=$3; shift 3; local t=$(csrf $c $p/lessons/create)
  curl -s -b $c -c $c -o /dev/null -w "%{http_code}" -F _csrf=$t "$@" $B/$p/lessons$s; }
BASE=(-F "level=beginner" -F "status=published")

echo "== create lesson with timeline"
code=$(post_lesson $A admin "" -F "title=Intro Lesson" -F "video_url=https://youtu.be/dQw4w9WgXcQ" -F "duration=10:00" "${BASE[@]}" \
  -F "timeline[0][question_id]=1" -F "timeline[0][timestamp]=0:45" -F "timeline[0][is_mandatory]=1" -F "timeline[0][allow_retry]=1" -F "timeline[0][max_attempts]=3" -F "timeline[0][is_active]=1" -F "timeline[0][pause_video]=1" \
  -F "timeline[1][question_id]=3" -F "timeline[1][timestamp]=2:30" -F "timeline[1][is_active]=1" -F "timeline[1][allow_retry]=0" -F "timeline[1][max_attempts]=5" -F "timeline[1][correct_feedback]=Great!")
ok "redirect after create" "$code" 302
ok "lesson stored (youtube/id/600s)" "$(cnt "select concat(video_provider,'/',video_external_id,'/',video_duration_seconds,'/',slug) from lessons where id=1")" "youtube/dQw4w9WgXcQ/600/intro-lesson"
ok "2 timeline rows" "$(cnt "select count(*) from lesson_questions where lesson_id=1")" 2
ok "timestamps in seconds" "$(cnt "select group_concat(timestamp_seconds order by timestamp_seconds) from lesson_questions where lesson_id=1")" "45,150"
ok "no-retry forces max_attempts=1" "$(cnt "select max_attempts from lesson_questions where lesson_id=1 and timestamp_seconds=150")" 1
ok "feedback saved" "$(cnt "select correct_feedback from lesson_questions where lesson_id=1 and timestamp_seconds=150")" "Great!"

echo "== validation"
bad(){ local n=$(cnt "select count(*) from lessons where deleted_at is null"); post_lesson "$@" >/dev/null; ok "$LBL" "$(cnt "select count(*) from lessons where deleted_at is null")" "$n"; }
LBL="bad url rejected";         bad $A admin "" -F "title=X1" -F "video_url=https://example.com/page" -F duration=5:00 "${BASE[@]}"
LBL="javascript: url rejected"; bad $A admin "" -F "title=X2" -F "video_url=javascript:alert(1)" -F duration=5:00 "${BASE[@]}"
LBL="missing duration rejected";bad $A admin "" -F "title=X3" -F "video_url=https://x.com/a.mp4" "${BASE[@]}"
LBL="timestamp >= duration rejected"; bad $A admin "" -F "title=X4" -F "video_url=https://x.com/a.mp4" -F duration=5:00 "${BASE[@]}" -F "timeline[0][question_id]=1" -F "timeline[0][timestamp]=5:00" -F "timeline[0][is_active]=1"
LBL="duplicate active timestamp rejected"; bad $A admin "" -F "title=X5" -F "video_url=https://x.com/a.mp4" -F duration=5:00 "${BASE[@]}" -F "timeline[0][question_id]=1" -F "timeline[0][timestamp]=1:00" -F "timeline[0][is_active]=1" -F "timeline[1][question_id]=5" -F "timeline[1][timestamp]=1:00" -F "timeline[1][is_active]=1"
LBL="draft question rejected";  bad $A admin "" -F "title=X6" -F "video_url=https://x.com/a.mp4" -F duration=5:00 "${BASE[@]}" -F "timeline[0][question_id]=2" -F "timeline[0][timestamp]=1:00" -F "timeline[0][is_active]=1"
LBL="bad timestamp text rejected"; bad $A admin "" -F "title=X7" -F "video_url=https://x.com/a.mp4" -F duration=5:00 "${BASE[@]}" -F "timeline[0][question_id]=1" -F "timeline[0][timestamp]=soon" -F "timeline[0][is_active]=1"
page=$(curl -s -b $A $B/admin/lessons/create); has "error shown to user" "$page" "before the video ends\|enter a timestamp\|Enter a timestamp"

echo "== instructor question scope on lessons"
LBL="i1 cannot attach i2's question"; bad $I1 instructor "" -F "title=I1 bad" -F "video_url=https://x.com/a.mp4" -F duration=5:00 "${BASE[@]}" -F "timeline[0][question_id]=4" -F "timeline[0][timestamp]=1:00" -F "timeline[0][is_active]=1"
code=$(post_lesson $I1 instructor "" -F "title=I1 ok" -F "video_url=https://vimeo.com/76979871" -F duration=5:00 "${BASE[@]}" -F "timeline[0][question_id]=3" -F "timeline[0][timestamp]=1:00" -F "timeline[0][is_active]=1" -F "timeline[1][question_id]=1" -F "timeline[1][timestamp]=2:00" -F "timeline[1][is_active]=1")
ok "i1 can attach own + admin questions" "$(cnt "select count(*) from lesson_questions lq join lessons l on l.id=lq.lesson_id where l.title='I1 ok'")" 2
ok "vimeo parsed" "$(cnt "select concat(video_provider,'/',video_external_id) from lessons where title='I1 ok'")" "vimeo/76979871"

echo "== question search API"
s=$(curl -s -b $A "$B/admin/api/questions/search?q=Q"); ok "admin search: published only" "$(echo "$s" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo count($j["results"]);')" 4
nohas "draft not offered" "$s" "Admin Q draft"
s=$(curl -s -b $I2 "$B/instructor/api/questions/search"); has "i2 sees own" "$s" "I2 Q published"; nohas "i2 doesn't see i1's" "$s" "I1 Q published"; has "i2 sees admin's" "$s" "Admin Q published"
ok "search needs login" "$(curl -s -o /dev/null -w '%{http_code}' $B/admin/api/questions/search)" 302
ok "instructor blocked from admin API" "$(curl -s -b $I1 -o /dev/null -w '%{http_code}' $B/admin/api/questions/search)" 403

echo "== edit: swap timestamps, shorten duration, remove rows"
R1=$(cnt "select id from lesson_questions where lesson_id=1 and timestamp_seconds=45"); R2=$(cnt "select id from lesson_questions where lesson_id=1 and timestamp_seconds=150")
post_lesson $A admin /1 -F "title=Intro Lesson" -F "video_url=https://youtu.be/dQw4w9WgXcQ" -F "duration=10:00" "${BASE[@]}" \
  -F "timeline[0][id]=$R1" -F "timeline[0][question_id]=1" -F "timeline[0][timestamp]=2:30" -F "timeline[0][is_active]=1" \
  -F "timeline[1][id]=$R2" -F "timeline[1][question_id]=3" -F "timeline[1][timestamp]=0:45" -F "timeline[1][is_active]=1" >/dev/null
ok "timestamps swapped without key clash" "$(cnt "select concat(question_id,':',timestamp_seconds) from lesson_questions where id=$R1")" "1:150"
ok "row ids preserved" "$(cnt "select count(*) from lesson_questions where lesson_id=1")" 2
LBL="shorter duration than a timestamp rejected"; n=$(cnt "select video_duration_seconds from lessons where id=1")
post_lesson $A admin /1 -F "title=Intro Lesson" -F "video_url=https://youtu.be/dQw4w9WgXcQ" -F "duration=1:00" "${BASE[@]}" -F "timeline[0][id]=$R1" -F "timeline[0][question_id]=1" -F "timeline[0][timestamp]=2:30" -F "timeline[0][is_active]=1" >/dev/null
ok "$LBL" "$(cnt "select video_duration_seconds from lessons where id=1")" "$n"
mysql -uroot video_lms -e "INSERT INTO student_question_attempts (student_id,lesson_question_id,attempt_no,is_correct) VALUES (1,$R2,1,0)"
post_lesson $A admin /1 -F "title=Intro Lesson" -F "video_url=https://youtu.be/dQw4w9WgXcQ" -F "duration=10:00" "${BASE[@]}" -F "timeline[0][id]=$R1" -F "timeline[0][question_id]=1" -F "timeline[0][timestamp]=2:30" -F "timeline[0][is_active]=1" >/dev/null
ok "removed row with attempts is kept inactive" "$(cnt "select is_active from lesson_questions where id=$R2")" 0
ok "history intact" "$(cnt "select count(*) from student_question_attempts where lesson_question_id=$R2")" 1
post_lesson $A admin /1 -F "title=Intro Lesson" -F "video_url=https://youtu.be/dQw4w9WgXcQ" -F "duration=10:00" "${BASE[@]}" >/dev/null
ok "removed row without attempts deleted" "$(cnt "select count(*) from lesson_questions where id=$R1")" 0

echo "== featured image upload"
post_lesson $A admin /1 -F "title=Intro Lesson" -F "video_url=https://youtu.be/dQw4w9WgXcQ" -F "duration=10:00" "${BASE[@]}" -F "featured_image=@/tmp/t.png;type=image/png" >/dev/null
IMG=$(cnt "select featured_image from lessons where id=1"); ok "image saved under lessons/" "$(echo $IMG | grep -cE '^lessons/[a-f0-9]{32}\.png$')" 1
ok "image served" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/media/$IMG)" 200

echo "== details page + listing"
d=$(curl -s -b $A $B/admin/lessons/1); has "details shows embed" "$d" "youtube-nocookie.com/embed/dQw4w9WgXcQ"
for n in $(seq 1 12); do post_lesson $A admin "" -F "title=Bulk Lesson $n" -F "video_url=https://cdn.x.com/v$n.mp4" -F duration=3:00 -F level=advanced -F status=draft >/dev/null; done
T=$(cnt "select count(*) from lessons where deleted_at is null")
ok "page 1 has 10 rows" "$(curl -s -b $A $B/admin/lessons | grep -c 'class="row-check"')" 10
ok "page 2 remainder" "$(curl -s -b $A "$B/admin/lessons?page=2" | grep -c 'class="row-check"')" $((T-10))
f=$(curl -s -b $A "$B/admin/lessons?provider=mp4&status=draft"); ok "provider+status filter" "$(echo "$f" | grep -c 'class="row-check"')" 10; nohas "filter excludes youtube" "$f" "Intro Lesson"
f=$(curl -s -b $A "$B/admin/lessons?q=Intro"); has "search" "$f" "Intro Lesson"; nohas "search excludes" "$f" "Bulk Lesson"
f=$(curl -s -b $A "$B/admin/lessons?from=2999-01-01"); has "date filter empty state" "$f" "No lessons found"
ok "sort injection inert" "$(curl -s -b $A -o /dev/null -w '%{http_code}' "$B/admin/lessons?sort=title;DROP+TABLE+lessons")" 200

echo "== instructor isolation + approval rule"
IL=$(cnt "select id from lessons where title='I1 ok'")
ok "i2 view i1 lesson -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' $B/instructor/lessons/$IL)" 404
ok "i2 edit i1 lesson -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' $B/instructor/lessons/$IL/edit)" 404
nohas "i2 list hides i1 lesson" "$(curl -s -b $I2 $B/instructor/lessons)" "I1 ok"
ok "i1 blocked from admin lessons" "$(curl -s -b $I1 -o /dev/null -w '%{http_code}' $B/admin/lessons)" 403
mysql -uroot video_lms -e "UPDATE admin_settings SET setting_value='1' WHERE setting_key='instructor_lessons_need_approval'"
post_lesson $I1 instructor "" -F "title=I1 needs approval" -F "video_url=https://x.com/a.mp4" -F duration=2:00 "${BASE[@]}" >/dev/null
ok "approval setting forces draft" "$(cnt "select status from lessons where title='I1 needs approval'")" draft

echo "== provider switch"
mysql -uroot video_lms -e "UPDATE admin_settings SET setting_value='youtube,mp4' WHERE setting_key='allowed_video_providers'"
n=$(cnt "select count(*) from lessons"); post_lesson $A admin "" -F "title=Vimeo off" -F "video_url=https://vimeo.com/76979871" -F duration=2:00 "${BASE[@]}" >/dev/null
ok "disabled provider rejected" "$(cnt "select count(*) from lessons")" "$n"

echo "== delete rules"
mysql -uroot video_lms -e "INSERT INTO courses (instructor_id,title,slug) VALUES (1,'C','c'); INSERT INTO course_lessons (course_id,lesson_id) VALUES (1,1);"
T=$(csrf $A admin/lessons); curl -s -b $A -c $A -o /dev/null -d _csrf=$T $B/admin/lessons/1/delete
ok "lesson in a course not deleted" "$(cnt "select deleted_at is null from lessons where id=1")" 1
B1=$(cnt "select id from lessons where title='Bulk Lesson 1'")
ok "GET delete has no route" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/admin/lessons/$B1/delete)" 404
ok "POST delete w/o CSRF -> 419" "$(curl -s -b $A -o /dev/null -w '%{http_code}' -X POST $B/admin/lessons/$B1/delete)" 419
T=$(csrf $A admin/lessons); curl -s -b $A -c $A -o /dev/null -d _csrf=$T $B/admin/lessons/$B1/delete
ok "unused lesson soft-deleted" "$(cnt "select deleted_at is not null from lessons where id=$B1")" 1
T=$(csrf $A admin/lessons); curl -s -b $A -c $A -o /dev/null -d "_csrf=$T&action=publish&ids[]=$(cnt "select id from lessons where title='Bulk Lesson 2'")&ids[]=$(cnt "select id from lessons where title='Bulk Lesson 3'")" $B/admin/lessons/bulk
ok "bulk publish" "$(cnt "select count(*) from lessons where title in ('Bulk Lesson 2','Bulk Lesson 3') and status='published'")" 2
mysql -uroot video_lms -e "DELETE FROM question_options" ; 
ok "question in a lesson can't be deleted" "$(T=$(csrf $A admin/questions); curl -s -b $A -c $A -o /dev/null -d _csrf=$T $B/admin/questions/1/delete; cnt 'select deleted_at is null from questions where id=1')" 1
finish
