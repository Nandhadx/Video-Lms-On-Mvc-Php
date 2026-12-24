#!/bin/bash
# Phase 3c: hotspot, puzzle, draw question handlers
source "$(dirname "$0")/_common.sh"

echo "== Phase 3c: advanced question types"

# Type ids from seed: 1 text, 2 image_text, 3 image_options, 4 text_image, 5 hotspot, 6 puzzle, 7 draw
ok "7 types registered in DB" "$(cnt "select count(*) from question_types")" 7

# --- Hotspot ---
echo "== hotspot create"
T=$(csrf $A admin/questions/create)
code=$(curl -s -b $A -c $A -o /dev/null -w "%{http_code}" \
  -F _csrf=$T -F "title=Click the nucleus" -F type_id=5 -F difficulty=medium -F status=published \
  -F "question_image=@/tmp/t.png;type=image/png" \
  -F "hotspots[0][shape]=rect" -F "hotspots[0][x]=10" -F "hotspots[0][y]=10" \
  -F "hotspots[0][width]=20" -F "hotspots[0][height]=15" -F "hotspots[0][correct]=1" \
  -F "hotspots[0][label]=Nucleus" \
  -F "hotspots[1][shape]=circle" -F "hotspots[1][x]=70" -F "hotspots[1][y]=60" \
  -F "hotspots[1][radius]=8" -F "hotspots[1][label]=Distractor" \
  $B/admin/questions)
ok "hotspot create redirects" $code 302
HQ=$(cnt "select id from questions where title='Click the nucleus'")
ok "hotspot question row" "$(cnt "select count(*) from questions where id=$HQ and type_id=5")" 1
ok "2 hotspots saved" "$(cnt "select count(*) from question_hotspots where question_id=$HQ")" 2
ok "1 correct hotspot" "$(cnt "select count(*) from question_hotspots where question_id=$HQ and is_correct=1")" 1
ok "question image stored" "$(cnt "select if(image is null or image='','no','yes') from questions where id=$HQ")" "yes"

echo "== hotspot validation"
n=$(cnt "select count(*) from questions")
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=Bad HS" -F type_id=5 -F difficulty=low -F status=draft \
  -F "question_image=@/tmp/t.png;type=image/png" \
  -F "hotspots[0][shape]=rect" -F "hotspots[0][x]=10" -F "hotspots[0][y]=10" \
  -F "hotspots[0][width]=20" -F "hotspots[0][height]=15" $B/admin/questions >/dev/null
ok "no-correct-hotspot rejected" "$(cnt "select count(*) from questions")" $n

T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=No image HS" -F type_id=5 -F difficulty=low -F status=draft \
  -F "hotspots[0][shape]=rect" -F "hotspots[0][x]=10" -F "hotspots[0][y]=10" \
  -F "hotspots[0][width]=20" -F "hotspots[0][height]=15" -F "hotspots[0][correct]=1" $B/admin/questions >/dev/null
ok "missing image rejected for hotspot" "$(cnt "select count(*) from questions")" $n

# --- Puzzle ---
echo "== puzzle create"
T=$(csrf $A admin/questions/create)
code=$(curl -s -b $A -c $A -o /dev/null -w "%{http_code}" \
  -F _csrf=$T -F "title=Order the steps" -F type_id=6 -F difficulty=high -F status=published \
  -F "pieces[0][text]=Step A" -F "pieces[1][text]=Step B" -F "pieces[2][text]=Step C" \
  $B/admin/questions)
ok "puzzle create redirects" $code 302
PQ=$(cnt "select id from questions where title='Order the steps'")
ok "puzzle question row" "$(cnt "select count(*) from questions where id=$PQ and type_id=6")" 1
ok "3 pieces saved" "$(cnt "select count(*) from question_puzzle_pieces where question_id=$PQ")" 3
ok "positions 1..3" "$(cnt "select group_concat(correct_position order by correct_position) from question_puzzle_pieces where question_id=$PQ")" "1,2,3"

echo "== puzzle validation"
n=$(cnt "select count(*) from questions")
T=$(csrf $A admin/questions/create)
curl -s -b $A -c $A -o /dev/null -F _csrf=$T -F "title=One piece" -F type_id=6 -F difficulty=low -F status=draft \
  -F "pieces[0][text]=Only" $B/admin/questions >/dev/null
ok "single piece rejected" "$(cnt "select count(*) from questions")" $n

# --- Draw ---
echo "== draw create"
T=$(csrf $A admin/questions/create)
code=$(curl -s -b $A -c $A -o /dev/null -w "%{http_code}" \
  -F _csrf=$T -F "title=Sketch the circuit" -F type_id=7 -F difficulty=critical -F status=published \
  -F canvas_width=640 -F canvas_height=480 -F "answer_text=Look for closed loop" \
  $B/admin/questions)
ok "draw create redirects" $code 302
DQ=$(cnt "select id from questions where title='Sketch the circuit'")
ok "draw question row" "$(cnt "select count(*) from questions where id=$DQ and type_id=7")" 1
ok "answer row with review flag" "$(cnt "select requires_manual_review from question_answers where question_id=$DQ")" 1
ok "canvas meta embedded" "$(cnt "select if(answer_text like '<!--canvas:640,480-->%','yes','no') from question_answers where question_id=$DQ")" "yes"

# --- grade unit checks via PHP ---
echo "== grade unit checks"
php -r '
require "core/bootstrap.php";
use App\Services\Questions\QuestionTypeRegistry;
$h = QuestionTypeRegistry::for("hotspot");
$hq = (int)Core\Database::fetchValue("select id from questions where title=\"Click the nucleus\"");
$r = $h->grade($hq, ["x"=>15,"y"=>12]); // inside correct rect
echo ($r["is_correct"] ? "hit" : "miss") . "\n";
$r = $h->grade($hq, ["x"=>90,"y"=>90]);
echo ($r["is_correct"] ? "hit" : "miss") . "\n";
$p = QuestionTypeRegistry::for("puzzle");
$pq = (int)Core\Database::fetchValue("select id from questions where title=\"Order the steps\"");
$ids = array_map("intval", array_column(Core\Database::fetchAll("select id from question_puzzle_pieces where question_id=? order by correct_position", [$pq]), "id"));
$r = $p->grade($pq, ["order"=>$ids]);
echo ($r["is_correct"] ? "ordered" : "wrong") . "\n";
$r = $p->grade($pq, ["order"=>array_reverse($ids)]);
echo ($r["is_correct"] ? "ordered" : "wrong") . "\n";
$d = QuestionTypeRegistry::for("draw");
$dq = (int)Core\Database::fetchValue("select id from questions where title=\"Sketch the circuit\"");
$r = $d->grade($dq, ["drawing_path"=>"questions/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png"]);
echo ($r["needs_review"] ? "review" : "auto") . "\n";
' > /tmp/grade.out
ok "hotspot hit inside rect" "$(sed -n '1p' /tmp/grade.out)" "hit"
ok "hotspot miss outside" "$(sed -n '2p' /tmp/grade.out)" "miss"
ok "puzzle correct order" "$(sed -n '3p' /tmp/grade.out)" "ordered"
ok "puzzle wrong order" "$(sed -n '4p' /tmp/grade.out)" "wrong"
ok "draw needs review" "$(sed -n '5p' /tmp/grade.out)" "review"

# --- form shows all 7 types ---
page=$(curl -s -b $A $B/admin/questions/create)
has "form lists Hotspot" "$page" "Hotspot"
has "form lists Puzzle" "$page" "Puzzle"
has "form lists Draw" "$page" "Draw"
has "hotspot panel markup" "$page" 'data-panel="hotspot"'
has "puzzle panel markup" "$page" 'data-panel="puzzle"'
has "draw panel markup" "$page" 'data-panel="draw"'

# --- instructor can create puzzle ---
T=$(csrf $I1 instructor/questions/create)
code=$(curl -s -b $I1 -c $I1 -o /dev/null -w "%{http_code}" \
  -F _csrf=$T -F "title=I1 Puzzle" -F type_id=6 -F difficulty=low -F status=published \
  -F "pieces[0][text]=First" -F "pieces[1][text]=Second" $B/instructor/questions)
ok "instructor puzzle create" $code 302
ok "instructor owns puzzle" "$(cnt "select created_by from questions where title='I1 Puzzle'")" 2

finish
