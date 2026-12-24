#!/usr/bin/env bash
source "$(dirname "$0")/_common.sh"
HASH=$(php -r 'echo password_hash("StuPass123", PASSWORD_DEFAULT);')
mysql -uroot video_lms <<SQL
INSERT INTO lessons (created_by,title,slug,video_url,video_provider,video_duration_seconds,status) VALUES
 (1,'Admin L1 pub','a1','https://x.com/1.mp4','mp4',600,'published'),
 (1,'Admin L2 draft','a2','https://x.com/2.mp4','mp4',300,'draft'),
 (2,'I1 own pub','i1a','https://x.com/3.mp4','mp4',120,'published'),
 (3,'I2 own pub','i2a','https://x.com/4.mp4','mp4',120,'published'),
 (2,'I1 own draft','i1b','https://x.com/5.mp4','mp4',60,'draft');
INSERT INTO users (role_id,email,password_hash,created_by) VALUES (3,'s1@example.com','$HASH',2),(3,'s2@example.com','$HASH',NULL),(3,'s3@example.com','$HASH',NULL);
INSERT INTO user_profiles (user_id,first_name,last_name) VALUES (4,'Sam','One'),(5,'Sue','Two'),(6,'Sid','Three');
INSERT INTO instructor_students (instructor_id,student_id) VALUES (2,4),(2,6);
SQL
cpost(){ local c=$1 p=$2 s=$3; shift 3; local t=$(csrf $c $p/courses/create); curl -s -b $c -c $c -o /dev/null -w "%{http_code}" -F _csrf=$t "$@" $B/$p/courses$s; }
hdr(){ csrf $1 $2; }
printf 'not an image' > /tmp/fake.png
mysql -uroot video_lms -e "DELETE FROM course_categories"   # start without seed categories
mysql -uroot video_lms -e "INSERT INTO users (role_id,email,password_hash) VALUES (3,'s4@example.com','x'); INSERT INTO user_profiles (user_id,first_name,last_name) VALUES (LAST_INSERT_ID(),'Sol','Four')"   # id 7: in nobody's scope

echo "== course categories"
cat_post(){ local t=$(csrf $A admin/course-categories); curl -s -b $A -c $A -o /dev/null -w "%{http_code}" -F _csrf=$t "$@" $B/admin/course-categories${SUF:-}; }
SUF= cat_post -F name=Technology -F "image=@/tmp/t.png;type=image/png" -F description="Tech courses" >/dev/null
SUF= cat_post -F name=Science >/dev/null
T1=$(cnt "select id from course_categories where name='Technology'"); SC=$(cnt "select id from course_categories where name='Science'")
ok "category + image saved" "$(cnt "select concat(slug,'/',(image like 'courses/%')) from course_categories where id=$T1")" "technology/1"
SUF= cat_post -F name=Web -F parent_id=$T1 >/dev/null; SUF= cat_post -F name=Python -F parent_id=$T1 >/dev/null
WEB=$(cnt "select id from course_categories where name='Web'")
ok "child category" "$(cnt "select parent_id from course_categories where id=$WEB")" $T1
n=$(cnt "select count(*) from course_categories")
SUF= cat_post -F name=web -F parent_id=$T1 >/dev/null; ok "duplicate at same level rejected" "$(cnt "select count(*) from course_categories")" $n
SUF= cat_post -F name=Web -F parent_id=$SC >/dev/null; ok "same name under another parent ok" "$(cnt "select count(*) from course_categories")" $((n+1))
SUF= cat_post -F name=Deep -F parent_id=$WEB >/dev/null; ok "3rd level rejected" "$(cnt "select count(*) from course_categories where name='Deep'")" 0
SUF="/$T1" cat_post -F name=Technology -F parent_id=$T1 >/dev/null; ok "self-parent rejected" "$(cnt "select coalesce(parent_id,0) from course_categories where id=$T1")" 0
SUF="/$T1" cat_post -F name=Technology -F parent_id=$SC >/dev/null; ok "parent with children can't become child" "$(cnt "select coalesce(parent_id,0) from course_categories where id=$T1")" 0
SUF= cat_post -F name=Fake -F "image=@/tmp/fake.png;type=image/png" >/dev/null; ok "fake image rejected" "$(cnt "select count(*) from course_categories where name='Fake'")" 0
SUF= cat_post -F name=Hidden -F status=inactive >/dev/null
t=$(csrf $A admin/course-categories); curl -s -b $A -c $A -o /dev/null -d _csrf=$t $B/admin/course-categories/$T1/delete; ok "can't delete category with sub-categories" "$(cnt "select count(*) from course_categories where id=$T1")" 1
ok "category list filter by parent" "$(curl -s -b $A "$B/admin/course-categories?parent=$T1" | grep -c 'js-delete')" 2

echo "== admin creates courses"
code=$(cpost $A admin "" -F title="Python Basics" -F instructor_id=2 -F category_id=$WEB -F level=beginner -F is_free=1 -F short_description="Start here" -F learning_outcomes=$'Loops\nFunctions' -F is_featured=1 -F "featured_image=@/tmp/t.png;type=image/png" \
  -F "curriculum[0][lesson_id]=3" -F "curriculum[0][section_title]=Getting started" -F "curriculum[0][is_free_preview]=1" -F "curriculum[0][is_required]=1" \
  -F "curriculum[1][lesson_id]=1" -F "curriculum[1][section_title]=Getting started" -F "curriculum[1][is_required]=1" \
  -F "curriculum[2][lesson_id]=2" -F "curriculum[2][section_title]=Advanced" -F "curriculum[2][is_required]=1")
ok "redirect" "$code" 302
ok "slug auto" "$(cnt "select slug from courses where id=1")" python-basics
ok "admin-created is approved, unpublished" "$(cnt "select concat(approval_status,'/',publish_status,'/',instructor_id,'/',is_free,'/',is_featured) from courses where id=1")" "approved/unpublished/2/1/1"
ok "curriculum order kept" "$(cnt "select group_concat(lesson_id order by sort_order) from course_lessons where course_id=1")" "3,1,2"
ok "free preview + section" "$(cnt "select concat(is_free_preview,'/',section_title) from course_lessons where course_id=1 and lesson_id=3")" "1/Getting started"
ok "duration computed (120+600+300=1020s=17min)" "$(cnt "select duration_minutes from courses where id=1")" 17

echo "== validation"
n=$(cnt "select count(*) from courses where deleted_at is null")
chk(){ cpost $A admin "" "$@" >/dev/null; ok "$LBL" "$(cnt "select count(*) from courses where deleted_at is null")" "$n"; }
BASE=(-F instructor_id=2 -F level=beginner)
LBL="paid without price";  chk -F title=V1 "${BASE[@]}"
LBL="discount >= price";   chk -F title=V2 "${BASE[@]}" -F price=100 -F discount_price=100
LBL="negative price";      chk -F title=V3 "${BASE[@]}" -F price=-5
LBL="bad slug";            chk -F title=V4 "${BASE[@]}" -F is_free=1 -F "slug=Bad Slug!"
LBL="duplicate slug";      chk -F title=V5 "${BASE[@]}" -F is_free=1 -F slug=python-basics
LBL="unknown instructor";  chk -F title=V6 -F instructor_id=999 -F level=beginner -F is_free=1
LBL="student as instructor"; chk -F title=V7 -F instructor_id=4 -F level=beginner -F is_free=1
LBL="inactive category";   chk -F title=V8 "${BASE[@]}" -F is_free=1 -F category_id=$(cnt "select id from course_categories where name='Hidden'")
LBL="duplicate lesson in curriculum"; chk -F title=V9 "${BASE[@]}" -F is_free=1 -F "curriculum[0][lesson_id]=1" -F "curriculum[1][lesson_id]=1"
LBL="missing lesson id"; chk -F title=V10 "${BASE[@]}" -F is_free=1 -F "curriculum[0][lesson_id]=9999"
LBL="fake featured image"; chk -F title=V11 "${BASE[@]}" -F is_free=1 -F "featured_image=@/tmp/fake.png;type=image/png"
LBL="bad level"; chk -F title=V12 -F instructor_id=2 -F level=godlike -F is_free=1
cpost $A admin "" -F title="Paid Course" "${BASE[@]}" -F price=499 -F discount_price=299 -F category_id=$T1 >/dev/null
ok "paid course w/ discount" "$(cnt "select concat(is_free,'/',price,'/',discount_price) from courses where title='Paid Course'")" "0/499.00/299.00"
cpost $A admin "" -F title="Switch to free" "${BASE[@]}" -F is_free=1 -F price=999 >/dev/null
ok "free course price forced to 0" "$(cnt "select price from courses where title='Switch to free'")" "0.00"

echo "== instructor: scope, draft, submit"
ok "instructor can add own + admin published lessons" "$(cpost $I1 instructor "" -F title="I1 Course" -F level=beginner -F is_free=1 -F "curriculum[0][lesson_id]=3" -F "curriculum[1][lesson_id]=1" -F "curriculum[2][lesson_id]=5")" 302
IC=$(cnt "select id from courses where title='I1 Course'")
ok "instructor course starts as draft, owned by instructor" "$(cnt "select concat(approval_status,'/',instructor_id) from courses where id=$IC")" "draft/2"
ok "3 lessons attached" "$(cnt "select count(*) from course_lessons where course_id=$IC")" 3
n=$(cnt "select count(*) from courses where deleted_at is null")
cpost $I1 instructor "" -F title=X1 -F level=beginner -F is_free=1 -F "curriculum[0][lesson_id]=4" >/dev/null; ok "other instructor's lesson rejected" "$(cnt "select count(*) from courses where deleted_at is null")" $n
cpost $I1 instructor "" -F title=X2 -F level=beginner -F is_free=1 -F "curriculum[0][lesson_id]=2" >/dev/null; ok "admin's draft lesson rejected" "$(cnt "select count(*) from courses where deleted_at is null")" $n
cpost $I1 instructor "" -F title=X3 -F level=beginner -F is_free=1 -F submit_for_approval=1 >/dev/null; ok "submit with empty curriculum rejected" "$(cnt "select count(*) from courses where deleted_at is null")" $n
cpost $I1 instructor "" -F title="Ownership hack" -F instructor_id=3 -F level=beginner -F is_free=1 -F is_featured=1 >/dev/null
ok "instructor can't pick owner or feature" "$(cnt "select concat(instructor_id,'/',is_featured) from courses where title='Ownership hack'")" "2/0"
mysql -uroot video_lms -e "UPDATE admin_settings SET setting_value='0' WHERE setting_key='allow_instructor_paid_courses'"
cpost $I1 instructor "" -F title="Paid by instr" -F level=beginner -F price=50 >/dev/null; ok "paid course blocked by setting" "$(cnt "select count(*) from courses where title='Paid by instr'")" 0
mysql -uroot video_lms -e "UPDATE admin_settings SET setting_value='1' WHERE setting_key='allow_instructor_paid_courses'"
cpost $I1 instructor "" -F title="Paid by instr" -F level=beginner -F price=50 >/dev/null; ok "paid course allowed when setting on" "$(cnt "select count(*) from courses where title='Paid by instr'")" 1

echo "== approval workflow"
wf(){ local c=$1 p=$2 id=$3; shift 3; local t=$(csrf $c $p/courses/$id); curl -s -b $c -c $c -o /dev/null -d "_csrf=$t" "$@" $B/$p/courses/$id/workflow; }
wf $I1 instructor $IC -d action=submit; ok "submit -> pending" "$(cnt "select approval_status from courses where id=$IC")" pending
ok "admins notified" "$(cnt "select count(*) from notifications where user_id=1 and type='course_pending'")" 1
wf $I1 instructor $IC -d action=approve; ok "instructor can't approve" "$(cnt "select approval_status from courses where id=$IC")" pending
wf $I1 instructor $IC -d action=publish; ok "instructor can't publish" "$(cnt "select publish_status from courses where id=$IC")" unpublished
wf $A admin $IC -d action=publish; ok "can't publish unapproved" "$(cnt "select publish_status from courses where id=$IC")" unpublished
wf $A admin $IC -d action=request_changes; ok "request changes needs a note" "$(cnt "select approval_status from courses where id=$IC")" pending
wf $A admin $IC -d action=request_changes -d "note=Add more lessons"; ok "changes requested" "$(cnt "select concat(approval_status,'/',approval_note) from courses where id=$IC")" "changes_requested/Add more lessons"
ok "instructor notified" "$(cnt "select count(*) from notifications where user_id=2 and type='course_changes'")" 1
has "instructor sees admin note on edit page" "$(curl -s -b $I1 $B/instructor/courses/$IC/edit)" "Add more lessons"
wf $I1 instructor $IC -d action=submit; ok "resubmit" "$(cnt "select approval_status from courses where id=$IC")" pending
wf $A admin $IC -d action=reject -d "note=Not ready"; ok "reject" "$(cnt "select approval_status from courses where id=$IC")" rejected
wf $I1 instructor $IC -d action=submit; wf $A admin $IC -d action=approve; ok "approve" "$(cnt "select approval_status from courses where id=$IC")" approved
wf $A admin $IC -d action=publish; ok "publish" "$(cnt "select concat(publish_status,'/',published_at is not null) from courses where id=$IC")" "published/1"
ok "bad action ignored" "$(wf $A admin $IC -d action=hack; cnt "select approval_status from courses where id=$IC")" approved
mysql -uroot video_lms -e "UPDATE lessons SET status='draft' WHERE id IN (1,3)"
wf $A admin 1 -d action=unpublish; wf $A admin 1 -d action=publish; ok "can't publish course with only draft lessons (1 is approved, lessons 3,1 draft, 2 draft)" "$(cnt "select publish_status from courses where id=1")" unpublished
mysql -uroot video_lms -e "UPDATE lessons SET status='published' WHERE id IN (1,3)"
wf $A admin 1 -d action=publish; ok "publish course 1 once lessons are published" "$(cnt "select publish_status from courses where id=1")" published
wf $A admin $IC -d action=request_changes -d "note=Fix typo"; ok "request changes unpublishes live course" "$(cnt "select publish_status from courses where id=$IC")" unpublished
wf $I1 instructor $IC -d action=submit; wf $A admin $IC -d action=approve; wf $A admin $IC -d action=publish
ok "no-CSRF workflow -> 419" "$(curl -s -b $A -o /dev/null -w '%{http_code}' -d action=unpublish $B/admin/courses/$IC/workflow)" 419

echo "== editing curriculum + duration"
t=$(csrf $A admin/courses/1/edit)
curl -s -b $A -c $A -o /dev/null -F _csrf=$t -F title="Python Basics" -F slug=python-basics -F instructor_id=2 -F level=beginner -F is_free=1 \
  -F "curriculum[0][lesson_id]=1" -F "curriculum[0][section_title]=Core" -F "curriculum[0][is_required]=1" -F "curriculum[1][lesson_id]=3" -F "curriculum[1][section_title]=Core" -F "curriculum[1][is_required]=1" $B/admin/courses/1
ok "reordered + lesson removed" "$(cnt "select group_concat(lesson_id order by sort_order) from course_lessons where course_id=1")" "1,3"
ok "duration recalculated (720s=12min)" "$(cnt "select duration_minutes from courses where id=1")" 12
ok "removing lesson doesn't delete the lesson" "$(cnt "select count(*) from lessons where id=2 and deleted_at is null")" 1
ok "lesson list shows course usage" "$(cnt "select count(*) from course_lessons where lesson_id=1")" 2
t=$(csrf $A admin/courses/1/edit); curl -s -b $A -c $A -o /dev/null -F _csrf=$t -F title="Python Basics" -F slug=paid-course -F instructor_id=2 -F level=beginner -F is_free=1 $B/admin/courses/1
ok "slug collision on edit rejected" "$(cnt "select slug from courses where id=1")" python-basics
ok "course page grouped by section" "$(curl -s -b $A $B/admin/courses/1 | grep -c 'Core')" 1

echo "== AJAX endpoints"
s=$(curl -s -b $I1 "$B/instructor/api/lessons/search"); has "instr search: own" "$s" "I1 own pub"; has "instr search: own draft" "$s" "I1 own draft"; has "instr search: admin published" "$s" "Admin L1 pub"; nohas "instr search: hides admin draft" "$s" "Admin L2 draft"; nohas "instr search: hides other's" "$s" "I2 own pub"
s=$(curl -s -b $A "$B/admin/api/lessons/search?q=draft"); has "admin search q" "$s" "Admin L2 draft"; nohas "q filters" "$s" "I2 own pub"
ok "lesson search needs role" "$(curl -s -b $I1 -o /dev/null -w '%{http_code}' $B/admin/api/lessons/search)" 403
q(){ local t=$(csrf $I1 instructor/courses/create); curl -s -b $I1 -H "X-CSRF-TOKEN: $t" -H "Accept: application/json" -w ' [%{http_code}]' -d "$1" $B/instructor/api/lessons/quick-create; }
r=$(q "title=Quick one&video_url=https://youtu.be/dQw4w9WgXcQ&duration=4:30"); has "quick-create ok" "$r" '"success":true'; has "quick-create 200" "$r" "[200]"
ok "quick lesson is draft, owned by instructor" "$(cnt "select concat(status,'/',created_by,'/',video_duration_seconds) from lessons where title='Quick one'")" "draft/2/270"
r=$(q "title=Bad&video_url=https://example.com/x&duration=4:30"); has "quick-create validation 422" "$r" "[422]"; has "returns error text" "$r" "Unsupported video URL"
ok "quick-create without CSRF -> 419" "$(curl -s -b $I1 -o /dev/null -w '%{http_code}' -d title=x $B/instructor/api/lessons/quick-create)" 419
s=$(curl -s -b $I1 "$B/instructor/api/students/search"); has "instr student search: own" "$s" "s1@example.com"; has "instr search: linked" "$s" "s3@example.com"; nohas "instr search: out of scope" "$s" "s2@example.com"
has "admin student search: all" "$(curl -s -b $A "$B/admin/api/students/search?q=Sue")" "s2@example.com"

echo "== enrollment"
en(){ local c=$1 p=$2 cid=$3 sid=$4; local t=$(csrf $c $p/courses); curl -s -b $c -c $c -o /dev/null -w "%{http_code}" -d "_csrf=$t&student_id=$sid" $B/$p/courses/$cid/enroll; }
en $A admin 1 5; ok "admin enrolls student" "$(cnt "select concat(source,'/',status,'/',assigned_by) from course_enrollments where student_id=5 and course_id=1")" "admin/active/1"
ok "progress row created w/ totals" "$(cnt "select total_lessons from student_course_progress where student_id=5 and course_id=1")" 2
ok "student notified + activity logged" "$(cnt "select (select count(*) from notifications where user_id=5 and type='enrolled')+(select count(*) from student_learning_activity where student_id=5 and activity='enrolled')")" 2
en $A admin 1 5; ok "duplicate enrollment rejected" "$(cnt "select count(*) from course_enrollments where student_id=5 and course_id=1")" 1
mysql -uroot video_lms -e "INSERT INTO courses (instructor_id,title,slug) VALUES (1,'Unpub','unpub')"; UP=$(cnt "select id from courses where slug='unpub'")
en $A admin $UP 5; ok "can't enroll in unpublished course" "$(cnt "select count(*) from course_enrollments where course_id=$UP")" 0
en $I1 instructor $IC 4; ok "instructor enrolls own student in own course" "$(cnt "select source from course_enrollments where student_id=4 and course_id=$IC")" instructor
en $I1 instructor $IC 7; ok "out-of-scope student rejected" "$(cnt "select count(*) from course_enrollments where student_id=7 and course_id=$IC")" 0
ok "instructor can't enroll into admin-owned course" "$(en $I1 instructor $UP 4)" 404
ok "other instructor can't enroll in my course" "$(en $I2 instructor $IC 6)" 404
ok "...and nothing was created" "$(cnt "select count(*) from course_enrollments where student_id=6")" 0
en $A admin 1 1; ok "non-student id rejected" "$(cnt "select count(*) from course_enrollments where student_id=1")" 0
mysql -uroot video_lms -e "UPDATE users SET status='inactive' WHERE id=6"; en $A admin 1 6; ok "inactive student rejected" "$(cnt "select count(*) from course_enrollments where student_id=6")" 0
EID=$(cnt "select id from course_enrollments where student_id=5 and course_id=1")
t=$(csrf $A admin/courses/1); curl -s -b $A -c $A -o /dev/null -d _csrf=$t $B/admin/courses/1/enrollments/$EID/cancel; ok "cancel enrollment" "$(cnt "select status from course_enrollments where id=$EID")" cancelled
en $A admin 1 5; ok "re-enroll reactivates same row" "$(cnt "select concat(count(*),'/',max(status)) from course_enrollments where student_id=5 and course_id=1")" "1/active"
ok "instructor sees enrolled student on student list (now in scope)" "$(curl -s -b $I1 $B/instructor/students | grep -c 's1@example.com')" 1
has "enrollment shown on course page" "$(curl -s -b $A $B/admin/courses/1)" "s2@example.com"
ok "wrong-course cancel id is a no-op" "$(t=$(csrf $A admin/courses/$IC); curl -s -b $A -c $A -o /dev/null -d _csrf=$t $B/admin/courses/$IC/enrollments/$EID/cancel; cnt "select status from course_enrollments where id=$EID")" active

echo "== listing, filters, isolation"
for n in $(seq 1 12); do cpost $A admin "" -F title="Bulk Course $n" -F instructor_id=3 -F level=advanced -F is_free=1 -F category_id=$SC >/dev/null; done
T=$(cnt "select count(*) from courses where deleted_at is null")
ok "page 1 = 10 rows" "$(curl -s -b $A $B/admin/courses | grep -c 'class="row-check"')" 10
ok "page 2 remainder" "$(curl -s -b $A "$B/admin/courses?page=2" | grep -c 'class="row-check"')" $((T-10))
ok "filter instructor=3 & level=advanced" "$(curl -s -b $A "$B/admin/courses?instructor=3&level=advanced" | grep -c 'class="row-check"')" 10
ok "filter by parent category includes children" "$(curl -s -b $A "$B/admin/courses?category=$T1" | grep -c 'class="row-check"')" "$(cnt "select count(*) from courses where deleted_at is null and (category_id=$T1 or category_id in (select id from course_categories where parent_id=$T1))")"
ok "filter paid" "$(curl -s -b $A "$B/admin/courses?price=paid" | grep -c 'class="row-check"')" "$(cnt "select count(*) from courses where is_free=0 and deleted_at is null")"
ok "filter approval=pending" "$(curl -s -b $A "$B/admin/courses?approval=pending" | grep -c 'class="row-check"')" "$(cnt "select count(*) from courses where approval_status='pending' and deleted_at is null")"
ok "filter live" "$(curl -s -b $A "$B/admin/courses?publish=published" | grep -c 'class="row-check"')" "$(cnt "select count(*) from courses where publish_status='published' and deleted_at is null")"
has "search" "$(curl -s -b $A "$B/admin/courses?q=Bulk+Course+7")" "Bulk Course 7"
has "date filter -> empty" "$(curl -s -b $A "$B/admin/courses?from=2999-01-01")" "No courses found"
ok "sort injection inert" "$(curl -s -b $A -o /dev/null -w '%{http_code}' "$B/admin/courses?sort=title;DROP+TABLE+courses")" 200
l=$(curl -s -b $I2 $B/instructor/courses); has "i2 sees only own (12 bulk)" "$(echo "$l" | grep -c 'class="row-check"')" 10
nohas "i2 doesn't see i1 course" "$l" "I1 Course"
ok "i2 view i1 course -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' $B/instructor/courses/$IC)" 404
ok "i2 edit i1 course -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' $B/instructor/courses/$IC/edit)" 404
t=$(csrf $I2 instructor/courses/create); ok "i2 update i1 course -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' -F _csrf=$t -F title=Hax $B/instructor/courses/$IC)" 404
ok "i2 delete i1 course -> 404" "$(curl -s -b $I2 -o /dev/null -w '%{http_code}' -d _csrf=$t $B/instructor/courses/$IC/delete)" 404
ok "instructor blocked from admin courses" "$(curl -s -b $I1 -o /dev/null -w '%{http_code}' $B/admin/courses)" 403

echo "== delete + bulk"
t=$(csrf $A admin/courses); curl -s -b $A -c $A -o /dev/null -d _csrf=$t $B/admin/courses/1/delete; ok "course with enrollments not deleted" "$(cnt "select deleted_at is null from courses where id=1")" 1
B1=$(cnt "select id from courses where title='Bulk Course 1'")
ok "GET delete has no route" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/admin/courses/$B1/delete)" 404
ok "POST delete w/o CSRF -> 419" "$(curl -s -b $A -o /dev/null -w '%{http_code}' -X POST $B/admin/courses/$B1/delete)" 419
curl -s -b $A -c $A -o /dev/null -d _csrf=$t $B/admin/courses/$B1/delete; ok "unenrolled course soft-deleted" "$(cnt "select deleted_at is not null from courses where id=$B1")" 1
B2=$(cnt "select id from courses where title='Bulk Course 2'"); B3=$(cnt "select id from courses where title='Bulk Course 3'")
mysql -uroot video_lms -e "INSERT INTO course_lessons (course_id,lesson_id) VALUES ($B2,1),($B3,1)"
curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&action=publish&ids[]=$B2&ids[]=$B3&ids[]=$IC" $B/admin/courses/bulk
ok "bulk publish (both approved admin-created w/ published lesson)" "$(cnt "select count(*) from courses where id in ($B2,$B3) and publish_status='published'")" 2
curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&action=unpublish&ids[]=$B2" $B/admin/courses/bulk; ok "bulk unpublish" "$(cnt "select publish_status from courses where id=$B2")" unpublished
t2=$(csrf $I2 instructor/courses); curl -s -b $I2 -c $I2 -o /dev/null -d "_csrf=$t2&action=publish&ids[]=$B3" $B/instructor/courses/bulk; ok "instructor bulk publish not allowed" "$(cnt "select publish_status from courses where id=$B3")" published
mysql -uroot video_lms -e "UPDATE courses SET publish_status='unpublished' WHERE id=$B3"
curl -s -b $I2 -c $I2 -o /dev/null -d "_csrf=$t2&action=publish&ids[]=$B3" $B/instructor/courses/bulk; ok "(still unpublished)" "$(cnt "select publish_status from courses where id=$B3")" unpublished
finish
