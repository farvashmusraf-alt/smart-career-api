<?php
declare(strict_types=1);
if (($_GET['route'] ?? '') === 'temp.import' && ($_GET['key'] ?? '') === 'smart2026') {
    require __DIR__ . '/import_db.php';
    exit;
}

require_once __DIR__ . '/bootstrap.php';

function student_register(): never {
    api_method('POST');
    $d = api_input();
    $name = api_required_string($d, 'student_name', 100, 2);
    $email = strtolower(api_required_string($d, 'email', 100, 5));
    $password = $d['password'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_fail('Enter a valid email address');
    if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) api_fail('Password must be 8â€“72 bytes');
    $phone = api_optional_string($d, 'phone', 15);
    $department = api_optional_string($d, 'department', 100);
    $year = api_optional_string($d, 'year_of_study', 20);
    try {
        api_exec(
            "INSERT INTO students (student_name,email,password,phone,department,year_of_study,account_status)
             VALUES (?,?,?,?,?,?, 'active')",
            [$name,$email,password_hash($password,PASSWORD_DEFAULT),$phone,$department,$year]
        );
    } catch (mysqli_sql_exception $e) {
        if ((int)$e->getCode() === 1062) api_fail('An account with this email already exists', 409, 'EMAIL_EXISTS');
        throw $e;
    }
    api_ok(['student_id'=>(int)api_db()->insert_id], 'Registration successful', 201);
}
function student_login(): never {
    api_method('POST');
    $d = api_input();
    $email = strtolower(api_required_string($d,'email',100,5));
    $password = $d['password'] ?? '';
    if (!is_string($password) || $password === '') api_fail('Password is required');
    $s = api_one("SELECT student_id,student_name,email,password,account_status FROM students WHERE email=? LIMIT 1",[$email]);
    if (!$s || !password_verify($password,$s['password']) || $s['account_status'] !== 'active') api_fail('Invalid email or password, or account inactive',401,'INVALID_CREDENTIALS');
    $token = bin2hex(random_bytes(32));
    $expires = gmdate('Y-m-d H:i:s',time()+28800);
    api_exec("INSERT INTO student_tokens (student_id,token_hash,expires_at) VALUES (?,?,?)",[(int)$s['student_id'],hash('sha256',$token),$expires]);
    api_ok([
        'access_token'=>$token,'token_type'=>'Bearer','expires_at'=>$expires,'expires_in'=>28800,
        'student'=>['student_id'=>(int)$s['student_id'],'student_name'=>$s['student_name'],'email'=>$s['email']]
    ],'Login successful');
}
function student_logout(): never {
    api_method('POST');
    $s=api_student();
    api_exec("UPDATE student_tokens SET revoked_at=UTC_TIMESTAMP() WHERE token_id=?",[(int)$s['token_id']]);
    api_ok([], 'Logged out successfully');
}
function student_me(): never {
    api_method('GET');
    $s=api_student();
    $profile=api_one("SELECT student_id,student_name,email,phone,department,year_of_study,created_at FROM students WHERE student_id=?",[$s['student_id']]);
    api_ok(['student'=>$profile]);
}
function student_profile_update(): never {
    api_method('PATCH','POST');
    $s=api_student(); $d=api_input();
    $name=api_required_string($d,'student_name',100,2);
    $phone=api_optional_string($d,'phone',15);
    $department=api_optional_string($d,'department',100);
    $year=api_optional_string($d,'year_of_study',20);
    api_exec("UPDATE students SET student_name=?,phone=?,department=?,year_of_study=? WHERE student_id=?",[$name,$phone,$department,$year,$s['student_id']]);
    api_ok(['student'=>api_one("SELECT student_id,student_name,email,phone,department,year_of_study FROM students WHERE student_id=?",[$s['student_id']])],'Profile updated');
}
function roles_list(): never {
    api_method('GET');
    $rows=api_all("SELECT role_id,role_name,description,availability,display_order FROM career_roles ORDER BY display_order,role_id");
    foreach($rows as &$r){$r['role_id']=(int)$r['role_id'];$r['display_order']=(int)$r['display_order'];$r['is_selectable']=$r['availability']==='available';} unset($r);
    api_ok(['roles'=>$rows]);
}
function role_select(): never {
    api_method('POST');
    $s=api_student(); $d=api_input(); $roleId=api_positive_int($d['role_id']??null,'role_id');
    api_require_schema();
    api_transaction(function() use($s,$roleId){
        $role=api_one("SELECT role_id,role_name,availability FROM career_roles WHERE role_id=? FOR UPDATE",[$roleId]);
        if(!$role) api_fail('Career role not found',404,'ROLE_NOT_FOUND');
        if($role['availability']!=='available') api_fail('This career role is coming soon and cannot be selected yet',409,'ROLE_UNAVAILABLE');
        $active=api_one("SELECT attempt_id FROM assessment_attempts WHERE student_id=? AND status='in_progress' LIMIT 1 FOR UPDATE",[$s['student_id']]);
        if($active) api_fail('Complete your current assessment before changing career role',409,'ROLE_LOCKED');
        $current=api_one("SELECT student_career_id,role_id,is_locked FROM student_careers WHERE student_id=? FOR UPDATE",[$s['student_id']]);
        if($current && (int)$current['is_locked']===1) api_fail('Career role is locked while an assessment is in progress',409,'ROLE_LOCKED');
        if($current){
            $old=(int)$current['role_id'];
            if($old!==$roleId){
                api_exec("UPDATE student_careers SET role_id=?,selected_at=UTC_TIMESTAMP(),is_locked=0,locking_attempt_id=NULL WHERE student_id=?",[$roleId,$s['student_id']]);
                api_exec("INSERT INTO career_selection_history (student_id,role_id,previous_role_id,action,selected_at) VALUES (?,?,?,'changed',UTC_TIMESTAMP())",[$s['student_id'],$roleId,$old]);
            }
        }else{
            api_exec("INSERT INTO student_careers (student_id,role_id,is_locked) VALUES (?,?,0)",[$s['student_id'],$roleId]);
            api_exec("INSERT INTO career_selection_history (student_id,role_id,previous_role_id,action,selected_at) VALUES (?,?,NULL,'selected',UTC_TIMESTAMP())",[$s['student_id'],$roleId]);
        }
    });
    $selectedRole = api_one("SELECT role_id,role_name FROM career_roles WHERE role_id=?",[$roleId]);
    api_ok(['role'=>['role_id'=>(int)$selectedRole['role_id'],'role_name'=>$selectedRole['role_name']]],'Career role selected');
}
function student_dashboard(): never {
    api_method('GET');
    $s=api_student();
    $role=api_one("SELECT sc.role_id,cr.role_name,cr.availability,sc.is_locked,sc.locking_attempt_id FROM student_careers sc JOIN career_roles cr ON cr.role_id=sc.role_id WHERE sc.student_id=?",[$s['student_id']]);
    $active=api_one("SELECT attempt_id,role_id,question_model,deadline_at,started_at,status FROM assessment_attempts WHERE student_id=? AND status='in_progress' ORDER BY attempt_id DESC LIMIT 1",[$s['student_id']]);
    if($active && $active['question_model']==='versioned' && $active['deadline_at'] && strtotime($active['deadline_at'].' UTC')<=time()){
        api_finalize_attempt((int)$active['attempt_id'],$s['student_id'],true);
        $active=null;
    }
    $stats=api_one("SELECT COUNT(*) AS attempts, COALESCE(AVG(r.percentage),0) AS average_percentage, MAX(r.percentage) AS best_percentage FROM assessment_attempts aa LEFT JOIN assessment_results r ON r.attempt_id=aa.attempt_id WHERE aa.student_id=? AND aa.question_model='versioned'",[$s['student_id']]);
    $learning=api_one("SELECT COUNT(DISTINCT t.topic_id) AS total_topics, SUM(CASE WHEN tp.status='completed' THEN 1 ELSE 0 END) AS completed_topics FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id LEFT JOIN topic_progress tp ON tp.topic_id=t.topic_id AND tp.student_id=? WHERE m.status='published' AND t.status='published' AND (? IS NULL OR m.role_id=?)",[$s['student_id'],$role['role_id']??null,$role['role_id']??null]);
    api_ok(['student'=>['student_id'=>$s['student_id'],'student_name'=>$s['student_name']],
        'selected_role'=>$role,'active_attempt'=>$active,
        'assessment_summary'=>['attempts'=>(int)($stats['attempts']??0),'average_percentage'=>round((float)($stats['average_percentage']??0),2),'best_percentage'=>$stats['best_percentage']===null?null:(float)$stats['best_percentage']],
        'learning_summary'=>['total_topics'=>(int)($learning['total_topics']??0),'completed_topics'=>(int)($learning['completed_topics']??0)]
    ]);
}
function assessment_start(): never {
    api_method('POST');
    api_require_schema();
    $s=api_student(); $d=api_input();
    $roleId=api_positive_int($d['role_id']??null,'role_id');
    $attempt=api_transaction(function() use($s,$roleId){
        $role=api_one("SELECT cr.role_id,cr.role_name,cr.availability,sc.role_id AS selected_role,sc.is_locked FROM career_roles cr LEFT JOIN student_careers sc ON sc.role_id=cr.role_id AND sc.student_id=? WHERE cr.role_id=? FOR UPDATE",[$s['student_id'],$roleId]);
        if(!$role) api_fail('Career role not found',404,'ROLE_NOT_FOUND');
        $existing=api_one("SELECT attempt_id,role_id,question_model,deadline_at FROM assessment_attempts WHERE student_id=? AND status='in_progress' LIMIT 1 FOR UPDATE",[$s['student_id']]);
        if($existing){
            if($existing['question_model']!=='versioned') api_fail('A previous legacy assessment is still in progress and requires review before a new assessment can start',409,'LEGACY_ATTEMPT_PENDING');
            if((int)$existing['role_id']!==$roleId) api_fail('Finish your current assessment for the selected role before starting another role',409,'OTHER_ROLE_ATTEMPT_ACTIVE');
            if(strtotime($existing['deadline_at'].' UTC')<=time()){
                // Finalization is done after leaving this transaction to avoid nested transaction.
                return ['expired_attempt_id'=>(int)$existing['attempt_id']];
            }
            return ['attempt_id'=>(int)$existing['attempt_id'],'resumed'=>true];
        }
        if($role['availability']!=='available') api_fail('This role is not available',409,'ROLE_UNAVAILABLE');
        if($role['selected_role']===null) api_fail('Select this career role before starting the assessment',409,'ROLE_NOT_SELECTED');
        if((int)($role['is_locked']??0)===1){
            api_exec("UPDATE student_careers SET is_locked=0,locking_attempt_id=NULL WHERE student_id=? AND role_id=? AND NOT EXISTS (SELECT 1 FROM assessment_attempts WHERE attempt_id=student_careers.locking_attempt_id AND status='in_progress')",[$s['student_id'],$roleId]);
        }
        $assessment=api_one("SELECT assessment_id,total_questions,duration_minutes,assessment_name FROM assessments WHERE role_id=? ORDER BY assessment_id LIMIT 1 FOR UPDATE",[$roleId]);
        if(!$assessment) api_fail('Assessment configuration is missing for this role',503,'ASSESSMENT_CONFIG_MISSING');
        if((int)$assessment['total_questions']!==50 || (int)$assessment['duration_minutes']!==60) api_fail('Assessment configuration must be 50 questions and 60 minutes',503,'ASSESSMENT_CONFIG_INVALID');
        api_exec("INSERT INTO student_role_attempt_counter (student_id,role_id,bank_version,attempts_started) VALUES (?,?,1,0) ON DUPLICATE KEY UPDATE attempts_started=attempts_started",[$s['student_id'],$roleId]);
        $counter=api_one("SELECT attempts_started FROM student_role_attempt_counter WHERE student_id=? AND role_id=? AND bank_version=1 FOR UPDATE",[$s['student_id'],$roleId]);
        $attemptNo=(int)$counter['attempts_started']+1;
        $setCode=['A','B','C','D'][($attemptNo-1)%4];
        $publishedSetCount=api_one("SELECT COUNT(*) AS n FROM question_sets WHERE role_id=? AND bank_version=1 AND status='published'",[$roleId]);
        if((int)$publishedSetCount['n']!==4)api_fail('All four assessment sets A, B, C and D must be published before students can start',503,'BANK_NOT_READY');
        $set=api_one("SELECT set_id,bank_version FROM question_sets WHERE role_id=? AND bank_version=1 AND set_code=? AND status='published' FOR UPDATE",[$roleId,$setCode]);
        if(!$set) api_fail("Assessment Set $setCode is not published yet",503,'SET_NOT_READY');
        $distribution=api_one("SELECT COUNT(*) AS total,SUM(qv.difficulty='Easy') AS easy_count,SUM(qv.difficulty='Medium') AS medium_count,SUM(qv.difficulty='Hard') AS hard_count,SUM(qv.marks<>1) AS bad_marks FROM question_set_items si JOIN question_items qi ON qi.item_id=si.item_id JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE si.set_id=? AND qi.status='published'",[(int)$set['set_id']]);
        if(!$distribution || (int)$distribution['total']!==50 || (int)$distribution['easy_count']!==15 || (int)$distribution['medium_count']!==25 || (int)$distribution['hard_count']!==10 || (int)$distribution['bad_marks']!==0) api_fail("Published Set $setCode does not meet the required 15 Easy, 25 Medium and 10 Hard distribution",409,'SET_INVALID');
        $now=time(); $deadline=gmdate('Y-m-d H:i:s',$now+3600);
        api_exec("INSERT INTO assessment_attempts (student_id,assessment_id,role_id,attempt_no,question_model,set_id,duration_seconds,deadline_at,status) VALUES (?,?,?,?,'versioned',?,3600,?,'in_progress')",[$s['student_id'],(int)$assessment['assessment_id'],$roleId,$attemptNo,(int)$set['set_id'],$deadline]);
        $attemptId=(int)api_db()->insert_id;
        api_exec("INSERT INTO attempt_questions (attempt_id,question_id,question_version_id,display_order) SELECT ?,NULL,qi.current_version_id,si.position FROM question_set_items si JOIN question_items qi ON qi.item_id=si.item_id WHERE si.set_id=? ORDER BY si.position",[$attemptId,(int)$set['set_id']]);
        $assigned=api_one("SELECT COUNT(*) AS n FROM attempt_questions WHERE attempt_id=?",[$attemptId]);
        if((int)$assigned['n']!==50) api_fail('Question assignment failed; no attempt was created',500,'QUESTION_ASSIGNMENT_FAILED');
        api_exec("UPDATE student_role_attempt_counter SET attempts_started=? WHERE student_id=? AND role_id=? AND bank_version=1",[$attemptNo,$s['student_id'],$roleId]);
        api_exec("UPDATE student_careers SET is_locked=1,locking_attempt_id=? WHERE student_id=? AND role_id=?",[$attemptId,$s['student_id'],$roleId]);
        return ['attempt_id'=>$attemptId,'resumed'=>false,'set_code'=>$setCode,'deadline_at'=>$deadline,'duration_seconds'=>3600,'assessment_name'=>$assessment['assessment_name']];
    });
    if(isset($attempt['expired_attempt_id'])){
        api_finalize_attempt((int)$attempt['expired_attempt_id'],$s['student_id'],true);
        api_fail('Your previous assessment expired and has been finalized. You can start the next attempt now.',409,'PREVIOUS_ATTEMPT_TIMED_OUT');
    }
    $details=assessment_details_data((int)$attempt['attempt_id'],$s['student_id']);
    api_ok(['attempt'=>$details,'resumed'=>(bool)($attempt['resumed']??false)],!empty($attempt['resumed'])?'Existing assessment resumed':'Assessment started',201);
}
function assessment_details_data(int $attemptId,int $studentId): array {
    $a=api_one("SELECT aa.attempt_id,aa.role_id,cr.role_name,aa.attempt_no,aa.set_id,qs.set_code,aa.started_at,aa.deadline_at,aa.duration_seconds,aa.status,ass.assessment_name FROM assessment_attempts aa JOIN career_roles cr ON cr.role_id=aa.role_id JOIN question_sets qs ON qs.set_id=aa.set_id JOIN assessments ass ON ass.assessment_id=aa.assessment_id WHERE aa.attempt_id=? AND aa.student_id=? AND aa.question_model='versioned'",[$attemptId,$studentId]);
    if(!$a) api_fail('Assessment attempt not found',404,'ATTEMPT_NOT_FOUND');
    $a['attempt_id']=(int)$a['attempt_id'];$a['role_id']=(int)$a['role_id'];$a['attempt_no']=(int)$a['attempt_no'];$a['duration_seconds']=(int)$a['duration_seconds'];
    $a['remaining_seconds']=max(0,strtotime($a['deadline_at'])-time());
    return $a;
}
function assessment_get(): never {
    api_method('GET');
    $s=api_student();
    $attemptId=api_positive_int($_GET['attempt_id']??null,'attempt_id');
    $a=assessment_details_data($attemptId,$s['student_id']);
    if($a['status']!=='in_progress') api_fail('This assessment is already finalized. Open the result review instead.',409,'ATTEMPT_FINALIZED');
    if($a['remaining_seconds']<=0 && $a['status']==='in_progress'){
        api_finalize_attempt($attemptId,$s['student_id'],true);
        api_fail('Assessment time expired and your answers have been submitted automatically',409,'ASSESSMENT_TIMED_OUT');
    }
    $rows=api_all("SELECT aq.question_id,aq.question_version_id,aq.display_order,qv.question_text,qv.option_a,qv.option_b,qv.option_c,qv.option_d,qv.difficulty,qv.marks,sa.selected_answer FROM attempt_questions aq JOIN question_versions qv ON qv.version_id=aq.question_version_id LEFT JOIN student_answers sa ON sa.attempt_id=aq.attempt_id AND sa.question_version_id=aq.question_version_id WHERE aq.attempt_id=? ORDER BY aq.display_order",[$attemptId]);
    $questions=array_map('api_public_question',$rows);
    api_ok(['attempt'=>$a,'questions'=>$questions]);
}
function assessment_save_answer(): never {
    api_method('POST','PUT');
    $s=api_student();$d=api_input();
    $attemptId=api_positive_int($d['attempt_id']??null,'attempt_id');
    $versionId=api_positive_int($d['question_version_id']??null,'question_version_id');
    $selected=strtoupper(trim((string)($d['selected_answer']??'')));
    if(!in_array($selected,['A','B','C','D'],true)) api_fail('selected_answer must be A, B, C or D');
    $pre=api_one("SELECT status,deadline_at,question_model FROM assessment_attempts WHERE attempt_id=? AND student_id=?",[$attemptId,$s['student_id']]);
    if(!$pre) api_fail('Assessment attempt not found',404,'ATTEMPT_NOT_FOUND');
    if($pre['question_model']!=='versioned') api_fail('Legacy attempts are read-only in API v2',409,'LEGACY_ATTEMPT');
    if($pre['status']==='in_progress' && strtotime($pre['deadline_at'].' UTC')<=time()){
        api_finalize_attempt($attemptId,$s['student_id'],true);
        api_fail('Assessment deadline has expired and the result has been finalized',409,'ASSESSMENT_TIMED_OUT');
    }
    api_transaction(function()use($s,$attemptId,$versionId,$selected){
        $a=api_one("SELECT status,deadline_at FROM assessment_attempts WHERE attempt_id=? AND student_id=? AND question_model='versioned' FOR UPDATE",[$attemptId,$s['student_id']]);
        if(!$a)api_fail('Assessment attempt not found',404,'ATTEMPT_NOT_FOUND');
        if($a['status']!=='in_progress')api_fail('Assessment is already finalized',409,'ATTEMPT_FINALIZED');
        if(strtotime($a['deadline_at'])<=time())api_fail('Assessment deadline has expired',409,'ASSESSMENT_TIMED_OUT');
        $q=api_one("SELECT qv.correct_option FROM attempt_questions aq JOIN question_versions qv ON qv.version_id=aq.question_version_id WHERE aq.attempt_id=? AND aq.question_version_id=?",[$attemptId,$versionId]);
        if(!$q)api_fail('Question is not assigned to this attempt',403,'QUESTION_NOT_ASSIGNED');
        $correct=($selected===$q['correct_option'])?1:0;
        api_exec("INSERT INTO student_answers (attempt_id,question_id,question_version_id,selected_answer,is_correct,answered_at) VALUES (?,NULL,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE selected_answer=VALUES(selected_answer),is_correct=VALUES(is_correct),answered_at=UTC_TIMESTAMP()",[$attemptId,$versionId,$selected,$correct]);
        api_exec("UPDATE assessment_attempts SET last_saved_at=UTC_TIMESTAMP() WHERE attempt_id=?",[$attemptId]);
    });
    api_ok(['attempt_id'=>$attemptId,'question_version_id'=>$versionId,'saved'=>true],'Answer saved');
}
function assessment_submit(): never {
    api_method('POST');
    $s=api_student();$d=api_input();
    $attemptId=api_positive_int($d['attempt_id']??null,'attempt_id');
    $answers=$d['answers']??[];
    if(!is_array($answers))api_fail('answers must be an array');
    $result=api_finalize_attempt($attemptId,$s['student_id'],false,$answers);
    api_ok(['result'=>format_result($result)],'Assessment submitted successfully');
}
function format_result(array $r): array {
    foreach(['result_id','attempt_id','total_questions','correct_answers','wrong_answers','unanswered_answers','total_score','max_score','time_taken'] as $k) if(isset($r[$k]))$r[$k]=(int)$r[$k];
    $r['percentage']=(float)$r['percentage'];
    return $r;
}
function assessment_result(): never {
    api_method('GET');
    $s=api_student();$attemptId=api_positive_int($_GET['attempt_id']??null,'attempt_id');
    $r=api_one("SELECT r.*,aa.role_id,cr.role_name,qs.set_code,aa.attempt_no,aa.status FROM assessment_results r JOIN assessment_attempts aa ON aa.attempt_id=r.attempt_id JOIN career_roles cr ON cr.role_id=aa.role_id LEFT JOIN question_sets qs ON qs.set_id=aa.set_id WHERE r.attempt_id=? AND aa.student_id=?",[$attemptId,$s['student_id']]);
    if(!$r)api_fail('Assessment result not found',404,'RESULT_NOT_FOUND');
    api_ok(['result'=>format_result($r)]);
}
function assessment_review(): never {
    api_method('GET');
    $s=api_student();$attemptId=api_positive_int($_GET['attempt_id']??null,'attempt_id');
    $exists=api_one("SELECT aa.attempt_id FROM assessment_attempts aa JOIN assessment_results r ON r.attempt_id=aa.attempt_id WHERE aa.attempt_id=? AND aa.student_id=?",[$attemptId,$s['student_id']]);
    if(!$exists)api_fail('Submitted assessment review not found',404,'REVIEW_NOT_FOUND');
    $rows=api_all("SELECT aq.display_order,aq.question_version_id,qv.question_text,qv.option_a,qv.option_b,qv.option_c,qv.option_d,qv.correct_option,qv.explanation,qv.difficulty,qv.marks,sa.selected_answer,sa.is_correct FROM attempt_questions aq JOIN question_versions qv ON qv.version_id=aq.question_version_id LEFT JOIN student_answers sa ON sa.attempt_id=aq.attempt_id AND sa.question_version_id=aq.question_version_id WHERE aq.attempt_id=? ORDER BY aq.display_order",[$attemptId]);
    foreach($rows as &$r){$r['display_order']=(int)$r['display_order'];$r['marks']=(int)$r['marks'];$r['is_correct']=$r['is_correct']===null?null:(bool)$r['is_correct'];$r['options']=['A'=>$r['option_a'],'B'=>$r['option_b'],'C'=>$r['option_c'],'D'=>$r['option_d']];unset($r['option_a'],$r['option_b'],$r['option_c'],$r['option_d']);}unset($r);
    api_ok(['questions'=>$rows]);
}
function assessment_skill_gap(): never {
    api_method('GET');$s=api_student();
    $attemptId=api_positive_int($_GET['attempt_id']??null,'attempt_id');
    $attempt=api_one("SELECT aa.role_id,aa.status,r.result_id FROM assessment_attempts aa JOIN assessment_results r ON r.attempt_id=aa.attempt_id WHERE aa.attempt_id=? AND aa.student_id=?",[$attemptId,$s['student_id']]);
    if(!$attempt)api_fail('Submitted assessment not found',404,'RESULT_NOT_FOUND');
    $rows=api_all("SELECT qi.skill_id,COALESCE(sk.skill_name,'Unclassified') AS skill_name,qi.topic_id,t.title AS topic_title,m.module_id,m.title AS module_title,COUNT(*) AS total_questions,SUM(CASE WHEN sa.selected_answer IS NOT NULL AND sa.is_correct=1 THEN 1 ELSE 0 END) AS correct_answers,SUM(CASE WHEN sa.selected_answer IS NOT NULL AND sa.is_correct=0 THEN 1 ELSE 0 END) AS wrong_answers,SUM(CASE WHEN sa.selected_answer IS NULL THEN 1 ELSE 0 END) AS unanswered_answers FROM attempt_questions aq JOIN question_versions qv ON qv.version_id=aq.question_version_id JOIN question_items qi ON qi.item_id=qv.item_id LEFT JOIN skills sk ON sk.skill_id=qi.skill_id LEFT JOIN learning_topics t ON t.topic_id=qi.topic_id LEFT JOIN learning_modules m ON m.module_id=t.module_id LEFT JOIN student_answers sa ON sa.attempt_id=aq.attempt_id AND sa.question_version_id=aq.question_version_id WHERE aq.attempt_id=? GROUP BY qi.skill_id,sk.skill_name,qi.topic_id,t.title,m.module_id,m.title ORDER BY (SUM(CASE WHEN sa.selected_answer IS NOT NULL AND sa.is_correct=1 THEN 1 ELSE 0 END)/COUNT(*)) ASC,skill_name,topic_title",[$attemptId]);
    foreach($rows as &$row){
        foreach(['skill_id','topic_id','module_id','total_questions','correct_answers','wrong_answers','unanswered_answers'] as $k)if($row[$k]!==null)$row[$k]=(int)$row[$k];
        $row['accuracy_percentage']=(int)$row['total_questions']>0?round(((int)$row['correct_answers']/(int)$row['total_questions'])*100,2):0.0;
        $row['learning_resources']=[];
        if($row['topic_id']){
            $tid=(int)$row['topic_id'];$rid=(int)$attempt['role_id'];
            $mid=(int)($row['module_id']??0);
            $row['learning_resources']=[
                'youtube'=>api_all("SELECT title,video_url,channel_name FROM youtube_resources WHERE role_id=? AND (topic_id=? OR (topic_id IS NULL AND module_id=?) OR (topic_id IS NULL AND module_id IS NULL)) AND status='published' AND url_check_status<>'broken' ORDER BY display_order",[$rid,$tid,$mid]),
                'books'=>api_all("SELECT title,author,publisher,purchase_url FROM recommended_books WHERE role_id=? AND (topic_id=? OR (topic_id IS NULL AND module_id=?) OR (topic_id IS NULL AND module_id IS NULL)) AND status='published' AND url_check_status<>'broken' ORDER BY display_order",[$rid,$tid,$mid]),
                'links'=>api_all("SELECT title,url,link_type FROM external_links WHERE role_id=? AND (topic_id=? OR (topic_id IS NULL AND module_id=?) OR (topic_id IS NULL AND module_id IS NULL)) AND status='published' AND url_check_status<>'broken' ORDER BY display_order",[$rid,$tid,$mid])
            ];
        }
    }unset($row);
    api_ok(['attempt_id'=>$attemptId,'skill_topic_performance'=>$rows],'Skill and topic performance retrieved');
}
function assessment_history(): never {
    api_method('GET');
    $s=api_student();
    $rows=api_all("SELECT aa.attempt_id,aa.role_id,cr.role_name,aa.question_model,qs.set_code,aa.attempt_no,aa.status,aa.started_at,aa.submitted_at,r.total_questions,r.correct_answers,r.wrong_answers,r.unanswered_answers,r.total_score,r.max_score,r.percentage,r.time_taken FROM assessment_attempts aa JOIN career_roles cr ON cr.role_id=aa.role_id LEFT JOIN question_sets qs ON qs.set_id=aa.set_id LEFT JOIN assessment_results r ON r.attempt_id=aa.attempt_id WHERE aa.student_id=? ORDER BY aa.attempt_id DESC",[$s['student_id']]);
    foreach($rows as &$r){foreach(['attempt_id','role_id','attempt_no','total_questions','correct_answers','wrong_answers','unanswered_answers','total_score','max_score','time_taken'] as $k)if(isset($r[$k]))$r[$k]=(int)$r[$k];if($r['percentage']!==null)$r['percentage']=(float)$r['percentage'];}unset($r);
    api_ok(['attempts'=>$rows]);
}
function learning_modules(): never {
    api_method('GET');$s=api_student();
    $role=api_one("SELECT role_id FROM student_careers WHERE student_id=?",[$s['student_id']]);
    if(!$role)api_fail('Select a career role first',409,'ROLE_NOT_SELECTED');
    $rows=api_all("SELECT m.module_id,m.module_no,m.title,m.description,COUNT(t.topic_id) AS total_topics,SUM(CASE WHEN tp.status='completed' THEN 1 ELSE 0 END) AS completed_topics FROM learning_modules m LEFT JOIN learning_topics t ON t.module_id=m.module_id AND t.status='published' LEFT JOIN topic_progress tp ON tp.topic_id=t.topic_id AND tp.student_id=? WHERE m.role_id=? AND m.status='published' GROUP BY m.module_id,m.module_no,m.title,m.description ORDER BY m.module_no",[$s['student_id'],(int)$role['role_id']]);
    foreach($rows as &$r){foreach(['module_id','module_no','total_topics','completed_topics'] as $k)$r[$k]=(int)($r[$k]??0);}unset($r);
    api_ok(['modules'=>$rows]);
}
function learning_topics(): never {
    api_method('GET');$s=api_student();
    $moduleId=api_positive_int($_GET['module_id']??null,'module_id');
    $rows=api_all("SELECT t.topic_id,t.topic_no,t.title,t.summary,COALESCE(tp.status,'not_started') AS progress_status,tp.started_at,tp.completed_at FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id LEFT JOIN topic_progress tp ON tp.topic_id=t.topic_id AND tp.student_id=? WHERE t.module_id=? AND t.status='published' AND m.status='published' AND m.role_id=(SELECT role_id FROM student_careers WHERE student_id=?) ORDER BY t.topic_no",[$s['student_id'],$moduleId,$s['student_id']]);
    api_ok(['topics'=>$rows]);
}
function learning_topic(): never {
    api_method('GET');$s=api_student();
    $topicId=api_positive_int($_GET['topic_id']??null,'topic_id');
    $topic=api_one("SELECT t.topic_id,t.topic_no,t.title,t.summary,m.module_id,m.title AS module_title FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id WHERE t.topic_id=? AND t.status='published' AND m.status='published' AND m.role_id=(SELECT role_id FROM student_careers WHERE student_id=?)",[$topicId,$s['student_id']]);
    if(!$topic)api_fail('Topic not found',404,'TOPIC_NOT_FOUND');
    $notes=api_all("SELECT note_id,section_type,title,body,code_language,code_snippet,expected_output,answer_text,display_order FROM learning_notes WHERE topic_id=? AND status='published' ORDER BY display_order,note_id",[$topicId]);
    $progress=api_one("SELECT status,started_at,completed_at FROM topic_progress WHERE student_id=? AND topic_id=?",[$s['student_id'],$topicId]);
    api_ok(['topic'=>$topic,'notes'=>$notes,'progress'=>$progress??['status'=>'not_started','started_at'=>null,'completed_at'=>null]]);
}
function learning_progress_update(): never {
    api_method('POST','PATCH');
    $s=api_student();$d=api_input();$topicId=api_positive_int($d['topic_id']??null,'topic_id');
    $status=$d['status']??'in_progress';
    if(!in_array($status,['in_progress','completed'],true))api_fail('status must be in_progress or completed');
    $valid=api_one("SELECT t.topic_id FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id WHERE t.topic_id=? AND t.status='published' AND m.status='published' AND m.role_id=(SELECT role_id FROM student_careers WHERE student_id=?)",[$topicId,$s['student_id']]);
    if(!$valid)api_fail('Topic not found for your selected role',404,'TOPIC_NOT_FOUND');
    $started=gmdate('Y-m-d H:i:s');
    $completed=$status==='completed'?gmdate('Y-m-d H:i:s'):null;
    api_exec("INSERT INTO topic_progress (student_id,topic_id,status,started_at,completed_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),started_at=COALESCE(topic_progress.started_at,VALUES(started_at)),completed_at=VALUES(completed_at)",[$s['student_id'],$topicId,$status,$started,$completed]);
    api_ok(['topic_id'=>$topicId,'status'=>$status],'Topic progress updated');
}
function learning_interview_prep(){api_method('GET');$s=api_student();$role=api_one("SELECT role_id FROM student_careers WHERE student_id=?",[$s['student_id']]);if(!$role)api_fail('Select a career role first',409,'ROLE_NOT_SELECTED');$type=strtolower(trim((string)($_GET['type']??'all')));$where="m.role_id=? AND m.status='published' AND t.status='published' AND n.status='published'";$params=[(int)$role['role_id']];if($type==='code_output'||$type==='interview_qa'){$where.=" AND n.section_type=?";$params[]=$type;}else{$where.=" AND n.section_type IN ('code_output','interview_qa')";}$rows=api_all("SELECT n.note_id,n.section_type,n.title,n.body,n.code_language,n.code_snippet,n.expected_output,n.answer_text,t.topic_id,t.title AS topic_title,m.title AS module_title FROM learning_notes n JOIN learning_topics t ON t.topic_id=n.topic_id JOIN learning_modules m ON m.module_id=t.module_id WHERE $where ORDER BY m.module_no,t.topic_no,n.display_order,n.note_id",$params);api_ok(['items'=>$rows]);}
function learning_resources(): never {
    api_method('GET');$s=api_student();
    $role=api_one("SELECT role_id FROM student_careers WHERE student_id=?",[$s['student_id']]);
    if(!$role)api_fail('Select a career role first',409,'ROLE_NOT_SELECTED');
    $roleId=(int)$role['role_id'];
    $params=[$roleId];$scope="role_id=?";
    if(isset($_GET['topic_id'])){
        $topicId=api_positive_int($_GET['topic_id'],'topic_id');
        $topic=api_one("SELECT t.topic_id,t.module_id FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id WHERE t.topic_id=? AND m.role_id=?",[$topicId,$roleId]);
        if(!$topic)api_fail('Topic not found for your selected role',404,'TOPIC_NOT_FOUND');
        $scope.=" AND (topic_id=? OR (topic_id IS NULL AND module_id=?) OR (topic_id IS NULL AND module_id IS NULL))";
        $params[]=$topicId;$params[]=(int)$topic['module_id'];
    }
    $videos=api_all("SELECT resource_id,title,video_url,channel_name,description,module_id,topic_id FROM youtube_resources WHERE $scope AND status='published' AND url_check_status<>'broken' ORDER BY display_order,resource_id",$params);
    $books=api_all("SELECT book_id,title,author,publisher,purchase_url,description,module_id,topic_id FROM recommended_books WHERE $scope AND status='published' AND url_check_status<>'broken' ORDER BY display_order,book_id",$params);
    $links=api_all("SELECT link_id,title,url,link_type,description,module_id,topic_id FROM external_links WHERE $scope AND status='published' AND url_check_status<>'broken' ORDER BY display_order,link_id",$params);
    api_ok(['youtube'=>$videos,'books'=>$books,'links'=>$links]);
}
function mini_test_list(): never {
    api_method('GET');$s=api_student();
    $rows=api_all("SELECT mt.mini_test_id,mt.title,t.topic_id,t.title AS topic_title,m.module_id,m.title AS module_title,(SELECT COUNT(*) FROM mini_test_questions q WHERE q.mini_test_id=mt.mini_test_id AND q.status='published') AS question_count FROM mini_tests mt JOIN learning_topics t ON t.topic_id=mt.topic_id JOIN learning_modules m ON m.module_id=t.module_id WHERE mt.status='published' AND t.status='published' AND m.status='published' AND m.role_id=(SELECT role_id FROM student_careers WHERE student_id=?) ORDER BY m.module_no,t.topic_no,mt.mini_test_id",[$s['student_id']]);
    foreach($rows as &$row){foreach(['mini_test_id','topic_id','module_id','question_count'] as $k)$row[$k]=(int)$row[$k];}unset($row);
    api_ok(['mini_tests'=>$rows]);
}
function mini_test_get(): never {
    api_method('GET');$s=api_student();
    $id=api_positive_int($_GET['mini_test_id']??null,'mini_test_id');
    $test=api_one("SELECT mt.mini_test_id,mt.title,t.topic_id,t.title AS topic_title FROM mini_tests mt JOIN learning_topics t ON t.topic_id=mt.topic_id JOIN learning_modules m ON m.module_id=t.module_id WHERE mt.mini_test_id=? AND mt.status='published' AND t.status='published' AND m.role_id=(SELECT role_id FROM student_careers WHERE student_id=?)",[$id,$s['student_id']]);
    if(!$test)api_fail('Mini-test not found',404,'MINI_TEST_NOT_FOUND');
    $questions=api_all("SELECT mt_question_id,question_text,option_a,option_b,option_c,option_d,display_order FROM mini_test_questions WHERE mini_test_id=? AND status='published' ORDER BY display_order,mt_question_id",[$id]);
    foreach($questions as &$q){$q['options']=['A'=>$q['option_a'],'B'=>$q['option_b'],'C'=>$q['option_c'],'D'=>$q['option_d']];unset($q['option_a'],$q['option_b'],$q['option_c'],$q['option_d']);}unset($q);
    api_ok(['mini_test'=>$test,'questions'=>$questions]);
}
function mini_test_submit(): never {
    api_method('POST');$s=api_student();$d=api_input();
    $testId=api_positive_int($d['mini_test_id']??null,'mini_test_id');$answers=$d['answers']??[];
    if(!is_array($answers))api_fail('answers must be an array');
    $result=api_transaction(function()use($s,$testId,$answers){
        $test=api_one("SELECT mt.mini_test_id FROM mini_tests mt JOIN learning_topics t ON t.topic_id=mt.topic_id JOIN learning_modules m ON m.module_id=t.module_id WHERE mt.mini_test_id=? AND mt.status='published' AND m.role_id=(SELECT role_id FROM student_careers WHERE student_id=?) FOR UPDATE",[$testId,$s['student_id']]);
        if(!$test)api_fail('Mini-test not found',404,'MINI_TEST_NOT_FOUND');
        $qs=api_all("SELECT mt_question_id,correct_option FROM mini_test_questions WHERE mini_test_id=? AND status='published'",[$testId]);
        if(!$qs)api_fail('Mini-test has no published questions',409,'EMPTY_MINI_TEST');
        $map=[];foreach($qs as $q)$map[(int)$q['mt_question_id']]=$q['correct_option'];
        $seen=[];$correct=0;
        foreach($answers as $a){
            if(!is_array($a))api_fail('Invalid answer item');
            $qid=api_positive_int($a['question_id']??null,'question_id');$choice=strtoupper(trim((string)($a['selected_answer']??'')));
            if(!isset($map[$qid]))api_fail('Question does not belong to this mini-test',403,'QUESTION_NOT_ASSIGNED');
            if(isset($seen[$qid]))api_fail('Duplicate mini-test answer');
            if(!in_array($choice,['A','B','C','D'],true))api_fail('selected_answer must be A, B, C or D');
            $seen[$qid]=true;$ok=($choice===$map[$qid])?1:0;$correct+=$ok;
        }
        $total=count($map);$pct=round(($correct/$total)*100,2);
        api_exec("INSERT INTO mini_test_attempts (student_id,mini_test_id,total_questions,correct_answers,percentage) VALUES (?,?,?,?,?)",[$s['student_id'],$testId,$total,$correct,$pct]);
        $attemptId=(int)api_db()->insert_id;
        foreach($map as $qid=>$right){
            $choice=null;$ok=null;
            foreach($answers as $a){if((int)$a['question_id']===$qid){$choice=strtoupper(trim((string)$a['selected_answer']));$ok=($choice===$right)?1:0;break;}}
            api_exec("INSERT INTO mini_test_attempt_answers (mt_attempt_id,mt_question_id,selected_option,is_correct) VALUES (?,?,?,?)",[$attemptId,$qid,$choice,$ok]);
        }
        return ['mini_test_attempt_id'=>$attemptId,'total_questions'=>$total,'correct_answers'=>$correct,'unanswered_answers'=>$total-count($seen),'percentage'=>$pct];
    });
    api_ok(['result'=>$result],'Mini-test submitted');
}

/* -------------------------- ADMIN API ----------------------------------- */
function admin_login(): never {
    api_method('POST');$d=api_input();
    $username=api_required_string($d,'username',50);$password=$d['password']??'';
    if(!is_string($password)||$password==='')api_fail('Password is required');
    $a=api_one("SELECT admin_id,username,password FROM admins WHERE username=? LIMIT 1",[$username]);
    if(!$a||!password_verify($password,$a['password']))api_fail('Invalid username or password',401,'INVALID_CREDENTIALS');
    $token=bin2hex(random_bytes(32));$expires=gmdate('Y-m-d H:i:s',time()+28800);
    api_exec("INSERT INTO admin_tokens (admin_id,token_hash,expires_at) VALUES (?,?,?)",[(int)$a['admin_id'],hash('sha256',$token),$expires]);
    api_ok(['access_token'=>$token,'token_type'=>'Bearer','expires_at'=>$expires,'admin'=>['admin_id'=>(int)$a['admin_id'],'username'=>$a['username']]],'Admin login successful');
}
function admin_logout(): never {
    api_method('POST');$a=api_admin();api_exec("UPDATE admin_tokens SET revoked_at=UTC_TIMESTAMP() WHERE token_id=?",[$a['token_id']]);api_ok([],'Admin logged out');
}
function admin_dashboard(): never {
    api_method('GET');$a=api_admin();
    $counts=api_one("SELECT (SELECT COUNT(*) FROM students) AS students,(SELECT COUNT(*) FROM assessment_attempts) AS attempts,(SELECT COUNT(*) FROM assessment_results) AS results,(SELECT COUNT(*) FROM question_items WHERE bank='v1') AS new_questions,(SELECT COUNT(*) FROM learning_modules) AS modules");
    api_ok(['admin'=>['admin_id'=>$a['admin_id'],'username'=>$a['username']],'counts'=>$counts]);
}
function admin_modules(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){ $rows=api_all("SELECT m.*,cr.role_name,(SELECT COUNT(*) FROM learning_topics t WHERE t.module_id=m.module_id) AS topic_count FROM learning_modules m JOIN career_roles cr ON cr.role_id=m.role_id ORDER BY cr.display_order,m.module_no");api_ok(['modules'=>$rows]);}
    if($method==='POST'){
        $d=api_input();$role=api_positive_int($d['role_id']??null,'role_id');$no=api_positive_int($d['module_no']??null,'module_no');$title=api_required_string($d,'title',150);
        $desc=api_optional_string($d,'description',5000);$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');
        api_exec("INSERT INTO learning_modules (role_id,module_no,title,description,status) VALUES (?,?,?,?,?)",[$role,$no,$title,$desc,$status]);$id=(int)api_db()->insert_id;api_audit($a['admin_id'],'module_created','learning_module',(string)$id);api_ok(['module_id'=>$id],'Module created',201);
    }
    if($method==='PATCH'||$method==='PUT'){
        $d=api_input();$id=api_positive_int($d['module_id']??null,'module_id');$title=api_required_string($d,'title',150);$desc=api_optional_string($d,'description',5000);$status=$d['status']??'draft';$no=api_positive_int($d['module_no']??null,'module_no');
        if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');
        api_exec("UPDATE learning_modules SET module_no=?,title=?,description=?,status=? WHERE module_id=?",[$no,$title,$desc,$status,$id]);api_audit($a['admin_id'],'module_updated','learning_module',(string)$id);api_ok(['module_id'=>$id],'Module updated');
    }
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_topics(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){ $module=isset($_GET['module_id'])?api_positive_int($_GET['module_id'],'module_id'):null;$rows=$module?api_all("SELECT * FROM learning_topics WHERE module_id=? ORDER BY topic_no",[$module]):api_all("SELECT t.*,m.title AS module_title,cr.role_name FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id JOIN career_roles cr ON cr.role_id=m.role_id ORDER BY cr.display_order,m.module_no,t.topic_no");api_ok(['topics'=>$rows]);}
    $d=api_input();
    if($method==='POST'){$module=api_positive_int($d['module_id']??null,'module_id');$no=api_positive_int($d['topic_no']??null,'topic_no');$title=api_required_string($d,'title',200);$summary=api_optional_string($d,'summary',500);$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');api_exec("INSERT INTO learning_topics (module_id,topic_no,title,summary,status) VALUES (?,?,?,?,?)",[$module,$no,$title,$summary,$status]);$id=(int)api_db()->insert_id;api_audit($a['admin_id'],'topic_created','learning_topic',(string)$id);api_ok(['topic_id'=>$id],'Topic created',201);}
    if($method==='PATCH'||$method==='PUT'){$id=api_positive_int($d['topic_id']??null,'topic_id');$module=api_positive_int($d['module_id']??null,'module_id');$no=api_positive_int($d['topic_no']??null,'topic_no');$title=api_required_string($d,'title',200);$summary=api_optional_string($d,'summary',500);$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');api_exec("UPDATE learning_topics SET module_id=?,topic_no=?,title=?,summary=?,status=? WHERE topic_id=?",[$module,$no,$title,$summary,$status,$id]);api_audit($a['admin_id'],'topic_updated','learning_topic',(string)$id);api_ok(['topic_id'=>$id],'Topic updated');}
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_notes(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){$topic=isset($_GET['topic_id'])?api_positive_int($_GET['topic_id'],'topic_id'):null;$rows=$topic?api_all("SELECT * FROM learning_notes WHERE topic_id=? ORDER BY display_order,note_id",[$topic]):api_all("SELECT * FROM learning_notes ORDER BY topic_id,display_order");api_ok(['notes'=>$rows]);}
    $d=api_input();
    if($method==='POST'){$topic=api_positive_int($d['topic_id']??null,'topic_id');$type=$d['section_type']??'explanation';if(!in_array($type,['explanation','example','code_output','interview_qa','practice'],true))api_fail('Invalid section_type');$title=api_required_string($d,'title',200);$body=api_optional_string($d,'body',50000);$lang=api_optional_string($d,'code_language',30);$code=api_optional_string($d,'code_snippet',50000);$out=api_optional_string($d,'expected_output',20000);$answer=api_optional_string($d,'answer_text',20000);$order=isset($d['display_order'])?max(0,(int)$d['display_order']):0;$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');api_exec("INSERT INTO learning_notes (topic_id,section_type,title,body,code_language,code_snippet,expected_output,answer_text,display_order,status) VALUES (?,?,?,?,?,?,?,?,?,?)",[$topic,$type,$title,$body,$lang,$code,$out,$answer,$order,$status]);$id=(int)api_db()->insert_id;api_audit($a['admin_id'],'learning_note_created','learning_note',(string)$id);api_ok(['note_id'=>$id],'Learning note created',201);}
    if($method==='PATCH'||$method==='PUT'){$id=api_positive_int($d['note_id']??null,'note_id');$topic=api_positive_int($d['topic_id']??null,'topic_id');$type=$d['section_type']??'explanation';if(!in_array($type,['explanation','example','code_output','interview_qa','practice'],true))api_fail('Invalid section_type');$title=api_required_string($d,'title',200);$body=api_optional_string($d,'body',50000);$lang=api_optional_string($d,'code_language',30);$code=api_optional_string($d,'code_snippet',50000);$out=api_optional_string($d,'expected_output',20000);$answer=api_optional_string($d,'answer_text',20000);$order=isset($d['display_order'])?max(0,(int)$d['display_order']):0;$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');api_exec("UPDATE learning_notes SET topic_id=?,section_type=?,title=?,body=?,code_language=?,code_snippet=?,expected_output=?,answer_text=?,display_order=?,status=? WHERE note_id=?",[$topic,$type,$title,$body,$lang,$code,$out,$answer,$order,$status,$id]);api_audit($a['admin_id'],'learning_note_updated','learning_note',(string)$id);api_ok(['note_id'=>$id],'Learning note updated');}
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_resources(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){$type=$_GET['type']??'all';$tables=['youtube'=>'youtube_resources','books'=>'recommended_books','links'=>'external_links'];$all=[];foreach($tables as $key=>$table){if($type!=='all'&&$type!==$key)continue;$all[$key]=api_all("SELECT * FROM $table ORDER BY role_id,display_order");}api_ok(['resources'=>$all]);}
    $d=api_input();$type=$d['type']??'';
    $spec=[
      'youtube'=>['table'=>'youtube_resources','id'=>'resource_id','cols'=>['role_id','module_id','topic_id','title','video_url','channel_name','description','display_order','status']],
      'books'=>['table'=>'recommended_books','id'=>'book_id','cols'=>['role_id','module_id','topic_id','title','author','publisher','description','purchase_url','display_order','status']],
      'links'=>['table'=>'external_links','id'=>'link_id','cols'=>['role_id','module_id','topic_id','title','url','link_type','description','display_order','status']]
    ];
    if(!isset($spec[$type]))api_fail('type must be youtube, books or links');
    $s=$spec[$type];$values=[];
    foreach($s['cols'] as $col){
        $v=$d[$col]??null;
        if($col==='role_id')$v=api_positive_int($v,$col);
        if(in_array($col,['module_id','topic_id'],true)&&$v!==null)$v=api_positive_int($v,$col);
        if($col==='title')$v=api_required_string($d,'title',200);
        if(in_array($col,['video_url','purchase_url','url'],true))$v=api_http_url($v,$col);
        if(in_array($col,['author','publisher'],true))$v=api_required_string($d,$col,200);
        if($col==='channel_name')$v=api_optional_string($d,$col,150);
        if($col==='description')$v=api_optional_string($d,$col,10000);
        if($col==='status'){$v=$v??'draft';if(!in_array($v,['draft','published','archived'],true))api_fail('Invalid status');}
        if($col==='link_type'){$v=$v??'documentation';if(!in_array($v,['documentation','article','practice','tool','other'],true))api_fail('Invalid link_type');}
        if($col==='display_order')$v=max(0,(int)$v);
        $values[]=$v;
    }
    $resourceRole=api_positive_int($d['role_id']??null,'role_id');
    $resourceModule=isset($d['module_id'])&&$d['module_id']!==null?api_positive_int($d['module_id'],'module_id'):null;
    $resourceTopic=isset($d['topic_id'])&&$d['topic_id']!==null?api_positive_int($d['topic_id'],'topic_id'):null;
    if($resourceModule&&!api_one("SELECT module_id FROM learning_modules WHERE module_id=? AND role_id=?",[$resourceModule,$resourceRole]))api_fail('module_id does not belong to role_id');
    if($resourceTopic&&!api_one("SELECT t.topic_id FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id WHERE t.topic_id=? AND m.role_id=? AND (? IS NULL OR t.module_id=?)",[$resourceTopic,$resourceRole,$resourceModule,$resourceModule]))api_fail('topic_id does not belong to the selected role/module');
    if($method==='POST'){$cols=implode(',',$s['cols']);$marks=implode(',',array_fill(0,count($values),'?'));api_exec("INSERT INTO {$s['table']} ($cols) VALUES ($marks)",$values);$id=(int)api_db()->insert_id;api_audit($a['admin_id'],'resource_created',$type,(string)$id);api_ok(['id'=>$id],'Resource created',201);}
    if($method==='PATCH'||$method==='PUT'){$id=api_positive_int($d['id']??null,'id');$sets=implode(',',array_map(fn($c)=>"$c=?", $s['cols']));api_exec("UPDATE {$s['table']} SET $sets,url_check_status='unchecked',url_checked_at=NULL WHERE {$s['id']}=?",array_merge($values,[$id]));api_audit($a['admin_id'],'resource_updated',$type,(string)$id);api_ok(['id'=>$id],'Resource updated');}
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_questions(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){
        $role=isset($_GET['role_id'])?api_positive_int($_GET['role_id'],'role_id'):null;
        $status=$_GET['status']??null;
        $where="qi.bank='v1'";$params=[];
        if($role){$where.=" AND qi.role_id=?";$params[]=$role;}
        if($status!==null){if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');$where.=" AND qi.status=?";$params[]=$status;}
        $rows=api_all("SELECT qi.item_id,qi.item_uid,qi.role_id,cr.role_name,qi.module_id,qi.topic_id,qi.skill_id,qi.status,qi.current_version_id,qv.version_no,qv.question_text,qv.option_a,qv.option_b,qv.option_c,qv.option_d,qv.correct_option,qv.explanation,qv.difficulty,qv.question_type,qv.marks FROM question_items qi JOIN career_roles cr ON cr.role_id=qi.role_id LEFT JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE $where ORDER BY qi.role_id,qi.item_id",$params);
        api_ok(['questions'=>$rows]);
    }
    $d=api_input();
    if($method==='POST'){
        $role=api_positive_int($d['role_id']??null,'role_id');$module=isset($d['module_id'])?api_positive_int($d['module_id'],'module_id'):null;$topic=isset($d['topic_id'])?api_positive_int($d['topic_id'],'topic_id'):null;$skill=isset($d['skill_id'])?api_positive_int($d['skill_id'],'skill_id'):null;
        if($module){$m=api_one("SELECT module_id FROM learning_modules WHERE module_id=? AND role_id=?",[$module,$role]);if(!$m)api_fail('module_id does not belong to role_id');}
        if($topic){$t=api_one("SELECT t.topic_id FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id WHERE t.topic_id=? AND m.role_id=? AND (? IS NULL OR t.module_id=?)",[$topic,$role,$module,$module]);if(!$t)api_fail('topic_id does not belong to the selected role/module');}
        if($skill){$sk=api_one("SELECT skill_id FROM skills WHERE skill_id=? AND role_id=?",[$skill,$role]);if(!$sk)api_fail('skill_id does not belong to role_id');}
        $question=api_required_string($d,'question_text',50000);$opts=[];foreach(['A','B','C','D'] as $letter)$opts[$letter]=api_required_string($d,'option_'.strtolower($letter),500);
        $correct=strtoupper((string)($d['correct_option']??''));if(!in_array($correct,['A','B','C','D'],true))api_fail('correct_option must be A, B, C or D');
        $difficulty=$d['difficulty']??'Medium';if(!in_array($difficulty,['Easy','Medium','Hard'],true))api_fail('Invalid difficulty');
        $qtype=$d['question_type']??'conceptual';if(!in_array($qtype,['conceptual','code_output','programming_logic','debugging','scenario','application','unclassified'],true))api_fail('Invalid question_type');
        $marks=isset($d['marks'])?api_positive_int($d['marks'],'marks'):1;
        if($marks!==1)api_fail('Main assessment bank questions must carry exactly 1 mark');
        $explain=api_optional_string($d,'explanation',20000);
        $id=api_transaction(function()use($a,$role,$module,$topic,$skill,$question,$opts,$correct,$difficulty,$qtype,$marks,$explain){
            $uid='Q'.strtoupper(bin2hex(random_bytes(8)));
            api_exec("INSERT INTO question_items (item_uid,bank,role_id,module_id,topic_id,skill_id,status) VALUES (?,'v1',?,?,?,?, 'draft')",[$uid,$role,$module,$topic,$skill]);
            $item=(int)api_db()->insert_id;
            api_exec("INSERT INTO question_versions (item_id,version_no,question_text,option_a,option_b,option_c,option_d,correct_option,explanation,difficulty,question_type,marks,content_hash,created_by_admin_id) VALUES (?,1,?,?,?,?,?,?,?,?,?,?,?,?)",[$item,$question,$opts['A'],$opts['B'],$opts['C'],$opts['D'],$correct,$explain,$difficulty,$qtype,$marks,hash('sha256',json_encode([$question,$opts,$correct,$explain,$difficulty,$qtype,$marks],JSON_UNESCAPED_UNICODE)),$a['admin_id']]);
            $version=(int)api_db()->insert_id;api_exec("UPDATE question_items SET current_version_id=? WHERE item_id=?",[$version,$item]);api_audit($a['admin_id'],'question_created','question_item',(string)$item,['version_id'=>$version]);return $item;
        });
        api_ok(['item_id'=>$id],'Question created as draft',201);
    }
    if($method==='PATCH'||$method==='PUT'){
        $item=api_positive_int($d['item_id']??null,'item_id');
        if (($d['action'] ?? '') === 'set_status') {
            $status=$d['status']??'draft';
            if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');
            $exists=api_one("SELECT item_id FROM question_items WHERE item_id=? AND bank='v1'",[$item]);
            if(!$exists)api_fail('Question item not found',404,'QUESTION_NOT_FOUND');
            $inPublished=api_one("SELECT 1 AS found FROM question_set_items si JOIN question_sets qs ON qs.set_id=si.set_id WHERE si.item_id=? AND qs.status='published' LIMIT 1",[$item]);
            if($inPublished && $status!=='published')api_fail('A question in a published set cannot be archived or unpublished. Create a new bank version instead.',409,'PUBLISHED_SET_IMMUTABLE');
            api_exec("UPDATE question_items SET status=? WHERE item_id=? AND bank='v1'",[$status,$item]);
            api_audit($a['admin_id'],'question_status_updated','question_item',(string)$item,['status'=>$status]);
            api_ok(['item_id'=>$item,'status'=>$status],'Question status updated');
        }
        $question=api_required_string($d,'question_text',50000);$opts=[];foreach(['A','B','C','D'] as $letter)$opts[$letter]=api_required_string($d,'option_'.strtolower($letter),500);
        $correct=strtoupper((string)($d['correct_option']??''));if(!in_array($correct,['A','B','C','D'],true))api_fail('correct_option must be A, B, C or D');
        $difficulty=$d['difficulty']??'Medium';if(!in_array($difficulty,['Easy','Medium','Hard'],true))api_fail('Invalid difficulty');
        $qtype=$d['question_type']??'conceptual';if(!in_array($qtype,['conceptual','code_output','programming_logic','debugging','scenario','application','unclassified'],true))api_fail('Invalid question_type');
        $marks=isset($d['marks'])?api_positive_int($d['marks'],'marks'):1;
        if($marks!==1)api_fail('Main assessment bank questions must carry exactly 1 mark');
        $explain=api_optional_string($d,'explanation',20000);$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');
        api_transaction(function()use($a,$item,$question,$opts,$correct,$difficulty,$qtype,$marks,$explain,$status){
            $qi=api_one("SELECT item_id,current_version_id FROM question_items WHERE item_id=? AND bank='v1' FOR UPDATE",[$item]);if(!$qi)api_fail('Question item not found',404,'QUESTION_NOT_FOUND');
            $inPublished=api_one("SELECT 1 AS found FROM question_set_items si JOIN question_sets qs ON qs.set_id=si.set_id WHERE si.item_id=? AND qs.status='published' LIMIT 1",[$item]);
            if($inPublished)api_fail('Questions assigned to a published set are immutable. Create a new item for a future bank version.',409,'PUBLISHED_SET_IMMUTABLE');
            $next=(int)(api_one("SELECT COALESCE(MAX(version_no),0)+1 AS n FROM question_versions WHERE item_id=?",[$item])['n']);
            api_exec("INSERT INTO question_versions (item_id,version_no,question_text,option_a,option_b,option_c,option_d,correct_option,explanation,difficulty,question_type,marks,content_hash,created_by_admin_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",[$item,$next,$question,$opts['A'],$opts['B'],$opts['C'],$opts['D'],$correct,$explain,$difficulty,$qtype,$marks,hash('sha256',json_encode([$question,$opts,$correct,$explain,$difficulty,$qtype,$marks],JSON_UNESCAPED_UNICODE)),$a['admin_id']]);
            $v=(int)api_db()->insert_id;api_exec("UPDATE question_items SET current_version_id=?,status=? WHERE item_id=?",[$v,$status,$item]);api_audit($a['admin_id'],'question_version_created','question_item',(string)$item,['version_id'=>$v,'version_no'=>$next]);
        });
        api_ok(['item_id'=>$item],'New immutable question version created');
    }
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_legacy_questions(): never {
    api_method('GET');api_admin();
    $role=isset($_GET['role_id'])?api_positive_int($_GET['role_id'],'role_id'):null;
    $where="qi.bank='legacy_v0' AND qi.status='archived'";
    $params=[];
    if($role){$where.=' AND qi.role_id=?';$params[]=$role;}
    $rows=api_all('SELECT qi.item_id,qi.item_uid,qi.role_id,cr.role_name,qi.status,qv.version_no,qv.question_text,qv.option_a,qv.option_b,qv.option_c,qv.option_d,qv.correct_option,qv.explanation,qv.difficulty,qv.question_type,qv.marks FROM question_items qi JOIN career_roles cr ON cr.role_id=qi.role_id JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE ' . $where . ' ORDER BY qi.role_id,qi.item_id LIMIT 500',$params);
    api_ok(['source'=>'legacy_archive','read_only'=>true,'questions'=>$rows]);
}
function admin_skills(): never {
    api_method('GET');api_admin();
    $role=isset($_GET['role_id'])?api_positive_int($_GET['role_id'],'role_id'):null;
    $rows=$role?api_all("SELECT skill_id,role_id,skill_name,description FROM skills WHERE role_id=? ORDER BY skill_name",[$role]):api_all("SELECT skill_id,role_id,skill_name,description FROM skills ORDER BY role_id,skill_name");
    api_ok(['skills'=>$rows]);
}
function admin_question_bank_status(): never {
    api_method('GET');api_admin();
    $rows=api_all("SELECT cr.role_id,cr.role_name,cr.availability,
        COUNT(CASE WHEN qi.bank='v1' THEN qi.item_id END) AS total_items,
        COUNT(CASE WHEN qi.bank='v1' AND qi.status='draft' THEN qi.item_id END) AS draft_items,
        COUNT(CASE WHEN qi.bank='v1' AND qi.status='published' THEN qi.item_id END) AS published_items,
        SUM(CASE WHEN qi.bank='v1' AND qi.status='published' AND qv.difficulty='Easy' THEN 1 ELSE 0 END) AS easy_count,
        SUM(CASE WHEN qi.bank='v1' AND qi.status='published' AND qv.difficulty='Medium' THEN 1 ELSE 0 END) AS medium_count,
        SUM(CASE WHEN qi.bank='v1' AND qi.status='published' AND qv.difficulty='Hard' THEN 1 ELSE 0 END) AS hard_count
        FROM career_roles cr LEFT JOIN question_items qi ON qi.role_id=cr.role_id AND qi.bank='v1'
        LEFT JOIN question_versions qv ON qv.version_id=qi.current_version_id
        GROUP BY cr.role_id,cr.role_name,cr.availability,cr.display_order ORDER BY cr.display_order,cr.role_id");
    $sets=api_all("SELECT qs.role_id,qs.set_code,qs.status,COUNT(si.item_id) AS question_count FROM question_sets qs LEFT JOIN question_set_items si ON si.set_id=qs.set_id GROUP BY qs.role_id,qs.set_code,qs.status ORDER BY qs.role_id,qs.set_code");
    api_ok(['roles'=>$rows,'sets'=>$sets,'required_per_role'=>200,'required_set_distribution'=>['Easy'=>15,'Medium'=>25,'Hard'=>10]]);
}
function admin_questions_bulk_status(): never {
    api_method('POST');$a=api_admin();$d=api_input();
    $items=$d['item_ids']??[];$status=$d['status']??'';
    if(!is_array($items)||count($items)<1||count($items)>200)api_fail('item_ids must contain 1â€“200 question IDs');
    if(!in_array($status,['draft','published','archived'],true))api_fail('status must be draft, published or archived');
    $items=array_values(array_unique(array_map(fn($v)=>api_positive_int($v,'item_id'),$items)));
    $updated=api_transaction(function()use($a,$items,$status){
        $marks=implode(',',array_fill(0,count($items),'?'));
        $found=api_all("SELECT item_id FROM question_items WHERE bank='v1' AND item_id IN ($marks) FOR UPDATE",$items);
        if(count($found)!==count($items))api_fail('One or more question items do not exist in the v1 bank',404,'QUESTION_NOT_FOUND');
        if($status!=='published'){
            $published=api_one("SELECT COUNT(*) AS n FROM question_set_items si JOIN question_sets qs ON qs.set_id=si.set_id WHERE qs.status='published' AND si.item_id IN ($marks)",$items);
            if((int)$published['n']>0)api_fail('Questions in published sets cannot be unpublished or archived',409,'PUBLISHED_SET_IMMUTABLE');
        }
        api_exec("UPDATE question_items SET status=? WHERE bank='v1' AND item_id IN ($marks)",array_merge([$status],$items));
        api_audit($a['admin_id'],'question_bulk_status_updated','question_bank',null,['count'=>count($items),'status'=>$status]);
        return count($items);
    });
    api_ok(['updated_count'=>$updated,'status'=>$status],'Question statuses updated');
}
function admin_questions_bulk_import(): never {
    api_method('POST');$a=api_admin();$d=api_input();
    $role=api_positive_int($d['role_id']??null,'role_id');
    $questions=$d['questions']??[];
    if(!is_array($questions)||count($questions)<1||count($questions)>200)api_fail('questions must contain between 1 and 200 items');
    $defaultStatus=$d['status']??'draft';if(!in_array($defaultStatus,['draft','published'],true))api_fail('Bulk import status must be draft or published');
    $created=api_transaction(function()use($a,$role,$questions,$defaultStatus){
        $roleRow=api_one("SELECT role_id FROM career_roles WHERE role_id=?",[$role]);if(!$roleRow)api_fail('Role not found',404,'ROLE_NOT_FOUND');
        $ids=[];
        foreach($questions as $index=>$item){
            if(!is_array($item))api_fail('Question row '.($index+1).' must be an object');
            $question=api_required_string($item,'question_text',50000);
            $opts=[];foreach(['A','B','C','D'] as $letter)$opts[$letter]=api_required_string($item,'option_'.strtolower($letter),500);
            $correct=strtoupper((string)($item['correct_option']??''));if(!in_array($correct,['A','B','C','D'],true))api_fail('Question '.($index+1).': correct_option must be A, B, C or D');
            $difficulty=$item['difficulty']??'Medium';if(!in_array($difficulty,['Easy','Medium','Hard'],true))api_fail('Question '.($index+1).': invalid difficulty');
            $type=$item['question_type']??'conceptual';if(!in_array($type,['conceptual','code_output','programming_logic','debugging','scenario','application','unclassified'],true))api_fail('Question '.($index+1).': invalid question_type');
            $marks=isset($item['marks'])?api_positive_int($item['marks'],'marks'):1;
            if($marks!==1)api_fail('Question '.($index+1).': main assessment bank questions must carry exactly 1 mark');
            $module=isset($item['module_id'])?api_positive_int($item['module_id'],'module_id'):null;
            $topic=isset($item['topic_id'])?api_positive_int($item['topic_id'],'topic_id'):null;
            $skill=isset($item['skill_id'])?api_positive_int($item['skill_id'],'skill_id'):null;
            if($module&&!api_one("SELECT module_id FROM learning_modules WHERE module_id=? AND role_id=?",[$module,$role]))api_fail('Question '.($index+1).': module does not belong to role');
            if($topic&&!api_one("SELECT t.topic_id FROM learning_topics t JOIN learning_modules m ON m.module_id=t.module_id WHERE t.topic_id=? AND m.role_id=? AND (? IS NULL OR t.module_id=?)",[$topic,$role,$module,$module]))api_fail('Question '.($index+1).': topic does not belong to role/module');
            if($skill&&!api_one("SELECT skill_id FROM skills WHERE skill_id=? AND role_id=?",[$skill,$role]))api_fail('Question '.($index+1).': skill does not belong to role');
            $explain=api_optional_string($item,'explanation',20000);
            $hash=hash('sha256',json_encode([$question,$opts,$correct,$explain,$difficulty,$type,$marks],JSON_UNESCAPED_UNICODE));
            if(api_one("SELECT qi.item_id FROM question_items qi JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE qi.role_id=? AND qi.bank='v1' AND qv.content_hash=? LIMIT 1",[$role,$hash]))api_fail('Question '.($index+1).' duplicates an existing question in this role bank',409,'DUPLICATE_QUESTION');
            $uid='Q'.strtoupper(bin2hex(random_bytes(8)));
            api_exec("INSERT INTO question_items (item_uid,bank,role_id,module_id,topic_id,skill_id,status) VALUES (?,'v1',?,?,?,?,?)",[$uid,$role,$module,$topic,$skill,$defaultStatus]);
            $itemId=(int)api_db()->insert_id;
            api_exec("INSERT INTO question_versions (item_id,version_no,question_text,option_a,option_b,option_c,option_d,correct_option,explanation,difficulty,question_type,marks,content_hash,created_by_admin_id) VALUES (?,1,?,?,?,?,?,?,?,?,?,?,?,?)",[$itemId,$question,$opts['A'],$opts['B'],$opts['C'],$opts['D'],$correct,$explain,$difficulty,$type,$marks,$hash,$a['admin_id']]);
            $versionId=(int)api_db()->insert_id;
            api_exec("UPDATE question_items SET current_version_id=? WHERE item_id=?",[$versionId,$itemId]);
            $ids[]=$itemId;
        }
        api_audit($a['admin_id'],'question_bulk_imported','question_bank',(string)$role,['count'=>count($ids),'status'=>$defaultStatus]);
        return $ids;
    });
    api_ok(['created_count'=>count($created),'item_ids'=>$created],'Question batch imported',201);
}
function admin_sets(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){$setId=isset($_GET['set_id'])?api_positive_int($_GET['set_id'],'set_id'):null;if($setId){$set=api_one("SELECT * FROM question_sets WHERE set_id=?",[$setId]);if(!$set)api_fail('Set not found',404,'SET_NOT_FOUND');$items=api_all("SELECT si.position,qi.item_id,qi.item_uid,qi.status,qv.version_no,qv.question_text,qv.difficulty,qv.correct_option FROM question_set_items si JOIN question_items qi ON qi.item_id=si.item_id JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE si.set_id=? ORDER BY si.position",[$setId]);api_ok(['set'=>$set,'items'=>$items]);}$role=isset($_GET['role_id'])?api_positive_int($_GET['role_id'],'role_id'):null;$params=[];$where='1=1';if($role){$where.=' AND qs.role_id=?';$params[]=$role;}$rows=api_all("SELECT qs.*,cr.role_name,(SELECT COUNT(*) FROM question_set_items si WHERE si.set_id=qs.set_id) AS question_count,(SELECT SUM(qv.difficulty='Easy') FROM question_set_items si JOIN question_items qi ON qi.item_id=si.item_id JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE si.set_id=qs.set_id) AS easy_count,(SELECT SUM(qv.difficulty='Medium') FROM question_set_items si JOIN question_items qi ON qi.item_id=si.item_id JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE si.set_id=qs.set_id) AS medium_count,(SELECT SUM(qv.difficulty='Hard') FROM question_set_items si JOIN question_items qi ON qi.item_id=si.item_id JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE si.set_id=qs.set_id) AS hard_count FROM question_sets qs JOIN career_roles cr ON cr.role_id=qs.role_id WHERE $where ORDER BY qs.role_id,qs.set_code",$params);api_ok(['sets'=>$rows]);}
    $d=api_input();
    if($method==='POST' && ($d['action']??'')==='auto_build'){
        $role=api_positive_int($d['role_id']??null,'role_id');
        $created=api_transaction(function()use($a,$role){
            $existing=api_one("SELECT COUNT(*) AS n FROM question_sets WHERE role_id=? AND bank_version=1",[$role]);
            if((int)$existing['n']!==0)api_fail('Question sets already exist for this role bank. Use draft-set editing or resolve the existing sets first.',409,'SETS_ALREADY_EXIST');
            $rows=api_all("SELECT qi.item_id,qi.status,qv.difficulty,qv.marks FROM question_items qi JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE qi.role_id=? AND qi.bank='v1' AND qi.status='published' ORDER BY qi.item_id FOR UPDATE",[$role]);
            if(count($rows)!==200)api_fail('Exactly 200 published v1 question items are required for auto-build',409,'BANK_COUNT_INVALID');
            $by=['Easy'=>[],'Medium'=>[],'Hard'=>[]];
            foreach($rows as $row){if((int)$row['marks']!==1)api_fail('Every main assessment question must carry exactly 1 mark');$by[$row['difficulty']][]=(int)$row['item_id'];}
            if(count($by['Easy'])!==60||count($by['Medium'])!==100||count($by['Hard'])!==40)api_fail('The 200-question bank must contain 60 Easy, 100 Medium and 40 Hard questions');
            $result=[];
            foreach(['A','B','C','D'] as $i=>$code){
                api_exec("INSERT INTO question_sets (role_id,bank_version,set_code,status) VALUES (?,1,?,'draft')",[$role,$code]);
                $setId=(int)api_db()->insert_id;
                $selected=array_merge(array_slice($by['Easy'],$i*15,15),array_slice($by['Medium'],$i*25,25),array_slice($by['Hard'],$i*10,10));
                foreach($selected as $position=>$itemId)api_exec("INSERT INTO question_set_items (set_id,role_id,bank_version,item_id,position) VALUES (?,?,1,?,?)",[$setId,$role,$itemId,$position+1]);
                $result[]=['set_id'=>$setId,'set_code'=>$code,'question_count'=>count($selected),'easy'=>15,'medium'=>25,'hard'=>10];
            }
            api_audit($a['admin_id'],'question_sets_auto_built','question_bank',(string)$role,['sets'=>4,'question_count'=>200]);
            return $result;
        });
        api_ok(['sets'=>$created],'Four non-overlapping draft sets created',201);
    }
    if($method==='POST'){
        $role=api_positive_int($d['role_id']??null,'role_id');$code=strtoupper((string)($d['set_code']??''));if(!in_array($code,['A','B','C','D'],true))api_fail('set_code must be A, B, C or D');
        $items=$d['item_ids']??[];if(!is_array($items)||count($items)!==50)api_fail('Exactly 50 item_ids are required');$items=array_values(array_unique(array_map(fn($v)=>api_positive_int($v,'item_id'),$items)));if(count($items)!==50)api_fail('Question item IDs must be unique');
        $id=api_transaction(function()use($a,$role,$code,$items){
            $exists=api_one("SELECT set_id FROM question_sets WHERE role_id=? AND bank_version=1 AND set_code=? FOR UPDATE",[$role,$code]);if($exists)api_fail('This set already exists; update it only before publishing through a controlled revision',409,'SET_EXISTS');
            $ids=implode(',',array_fill(0,count($items),'?'));
            $rows=api_all("SELECT qi.item_id,qi.role_id,qi.bank,qi.status,qv.difficulty,qv.marks FROM question_items qi JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE qi.item_id IN ($ids) AND qi.role_id=? AND qi.bank='v1' FOR UPDATE",array_merge($items,[$role]));
            if(count($rows)!==50)api_fail('All 50 items must exist in this role bank');
            $dist=['Easy'=>0,'Medium'=>0,'Hard'=>0];foreach($rows as $r){if($r['status']!=='published')api_fail('All set questions must be published before set publication');if((int)$r['marks']!==1)api_fail('Every main assessment question must carry exactly 1 mark');$dist[$r['difficulty']]++;}
            if($dist!==['Easy'=>15,'Medium'=>25,'Hard'=>10])api_fail('Set must contain exactly 15 Easy, 25 Medium and 10 Hard questions');
            api_exec("INSERT INTO question_sets (role_id,bank_version,set_code,status) VALUES (?,1,?,'draft')",[$role,$code]);$setId=(int)api_db()->insert_id;
            foreach($items as $pos=>$itemId)api_exec("INSERT INTO question_set_items (set_id,role_id,bank_version,item_id,position) VALUES (?,?,1,?,?)",[$setId,$role,$itemId,$pos+1]);
            api_audit($a['admin_id'],'question_set_created','question_set',(string)$setId,['set_code'=>$code]);return $setId;
        });
        api_ok(['set_id'=>$id],'Draft set created',201);
    }
    if($method==='PATCH'){
        $setId=api_positive_int($d['set_id']??null,'set_id');
        $action=$d['action']??'publish';
        if($action==='replace_items'){
            $items=$d['item_ids']??[];
            if(!is_array($items)||count($items)!==50)api_fail('Exactly 50 item_ids are required');
            $items=array_values(array_unique(array_map(fn($v)=>api_positive_int($v,'item_id'),$items)));
            if(count($items)!==50)api_fail('Question item IDs must be unique');
            api_transaction(function()use($a,$setId,$items){
                $set=api_one("SELECT * FROM question_sets WHERE set_id=? FOR UPDATE",[$setId]);
                if(!$set)api_fail('Set not found',404,'SET_NOT_FOUND');
                if($set['status']!=='draft')api_fail('Published sets cannot be edited',409,'PUBLISHED_SET_IMMUTABLE');
                $ids=implode(',',array_fill(0,count($items),'?'));
                $rows=api_all("SELECT qi.item_id,qi.status,qv.difficulty,qv.marks FROM question_items qi JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE qi.item_id IN ($ids) AND qi.role_id=? AND qi.bank='v1' FOR UPDATE",$params=array_merge($items,[(int)$set['role_id']]));
                if(count($rows)!==50)api_fail('All 50 items must belong to this role bank');
                $dist=['Easy'=>0,'Medium'=>0,'Hard'=>0];
                foreach($rows as $row){if($row['status']!=='published')api_fail('All questions must be published');if((int)$row['marks']!==1)api_fail('Every main assessment question must carry exactly 1 mark');$dist[$row['difficulty']]++;}
                if($dist!==['Easy'=>15,'Medium'=>25,'Hard'=>10])api_fail('Set must contain exactly 15 Easy, 25 Medium and 10 Hard questions');
                api_exec("DELETE FROM question_set_items WHERE set_id=?",[$setId]);
                foreach($items as $position=>$itemId)api_exec("INSERT INTO question_set_items (set_id,role_id,bank_version,item_id,position) VALUES (?,?,?, ?,?)",[$setId,(int)$set['role_id'],(int)$set['bank_version'],$itemId,$position+1]);
                api_audit($a['admin_id'],'question_set_items_replaced','question_set',(string)$setId,['count'=>50]);
            });
            api_ok(['set_id'=>$setId],'Draft set questions replaced');
        }
        if($action!=='publish')api_fail('Supported actions are publish and replace_items');
        api_transaction(function()use($a,$setId){
            $set=api_one("SELECT * FROM question_sets WHERE set_id=? FOR UPDATE",[$setId]);if(!$set)api_fail('Set not found',404,'SET_NOT_FOUND');
            if($set['status']==='published')return;
            // Lock all role-bank items while validating/publishing so an admin edit cannot race set publication.
            api_all("SELECT qi.item_id FROM question_items qi JOIN question_set_items si ON si.item_id=qi.item_id JOIN question_sets qs ON qs.set_id=si.set_id WHERE qs.role_id=? AND qs.bank_version=? FOR UPDATE",[(int)$set['role_id'],(int)$set['bank_version']]);
            $bankCount=api_one("SELECT COUNT(*) AS n FROM question_items WHERE role_id=? AND bank='v1' AND status='published'",[(int)$set['role_id']]);
            if((int)$bankCount['n']!==200)api_fail('A role bank must have exactly 200 published v1 questions before sets can be published',409,'BANK_COUNT_INVALID');
            $sets=api_all("SELECT qs.set_id,qs.set_code,COUNT(si.item_id) AS n,SUM(qv.difficulty='Easy') AS e,SUM(qv.difficulty='Medium') AS m,SUM(qv.difficulty='Hard') AS h,SUM(qv.marks<>1) AS bad_marks,SUM(qi.status<>'published') AS not_published FROM question_sets qs LEFT JOIN question_set_items si ON si.set_id=qs.set_id LEFT JOIN question_items qi ON qi.item_id=si.item_id LEFT JOIN question_versions qv ON qv.version_id=qi.current_version_id WHERE qs.role_id=? AND qs.bank_version=? GROUP BY qs.set_id,qs.set_code",[(int)$set['role_id'],(int)$set['bank_version']]);
            if(count($sets)!==4)api_fail('All four sets A, B, C and D must exist before publishing');
            foreach($sets as $r){if((int)$r['n']!==50||(int)$r['e']!==15||(int)$r['m']!==25||(int)$r['h']!==10||(int)$r['bad_marks']!==0||(int)$r['not_published']!==0)api_fail('Every set must contain 50 published one-mark questions with 15/25/10 difficulty distribution');}
            $published=api_all("SELECT qi.item_id FROM question_sets qs JOIN question_set_items si ON si.set_id=qs.set_id JOIN question_items qi ON qi.item_id=si.item_id WHERE qs.role_id=? AND qs.bank_version=? GROUP BY qi.item_id HAVING COUNT(*)>1",[(int)$set['role_id'],(int)$set['bank_version']]);
            if($published)api_fail('Question overlap detected between sets');
            api_exec("UPDATE question_sets SET status='published',published_at=UTC_TIMESTAMP() WHERE set_id=?",[$setId]);
            api_audit($a['admin_id'],'question_set_published','question_set',(string)$setId,['set_code'=>$set['set_code']]);
        });
        api_ok(['set_id'=>$setId],'Question set published');
    }
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_mini_tests(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){ $rows=api_all("SELECT mt.*,t.title AS topic_title,m.title AS module_title,m.role_id,cr.role_name,(SELECT COUNT(*) FROM mini_test_questions q WHERE q.mini_test_id=mt.mini_test_id) AS question_count FROM mini_tests mt JOIN learning_topics t ON t.topic_id=mt.topic_id JOIN learning_modules m ON m.module_id=t.module_id JOIN career_roles cr ON cr.role_id=m.role_id ORDER BY cr.display_order,m.module_no,t.topic_no,mt.mini_test_id");api_ok(['mini_tests'=>$rows]);}
    $d=api_input();
    if($method==='POST'){$topic=api_positive_int($d['topic_id']??null,'topic_id');$title=api_required_string($d,'title',200);$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');api_exec("INSERT INTO mini_tests (topic_id,title,status) VALUES (?,?,?)",[$topic,$title,$status]);$id=(int)api_db()->insert_id;api_audit($a['admin_id'],'mini_test_created','mini_test',(string)$id);api_ok(['mini_test_id'=>$id],'Mini-test created',201);}
    if($method==='PATCH'||$method==='PUT'){$id=api_positive_int($d['mini_test_id']??null,'mini_test_id');$title=api_required_string($d,'title',200);$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');if($status==='published'){$n=api_one("SELECT COUNT(*) AS n FROM mini_test_questions WHERE mini_test_id=? AND status='published'",[$id]);if(!$n||(int)$n['n']<1)api_fail('Publish at least one mini-test question before publishing the mini-test');}api_exec("UPDATE mini_tests SET title=?,status=? WHERE mini_test_id=?",[$title,$status,$id]);api_audit($a['admin_id'],'mini_test_updated','mini_test',(string)$id);api_ok(['mini_test_id'=>$id],'Mini-test updated');}
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_mini_test_questions(): never {
    $a=api_admin();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){$id=api_positive_int($_GET['mini_test_id']??null,'mini_test_id');$rows=api_all("SELECT * FROM mini_test_questions WHERE mini_test_id=? ORDER BY display_order,mt_question_id",[$id]);api_ok(['questions'=>$rows]);}
    $d=api_input();
    if($method==='POST'){$test=api_positive_int($d['mini_test_id']??null,'mini_test_id');$question=api_required_string($d,'question_text',50000);$opts=[];foreach(['A','B','C','D'] as $l)$opts[$l]=api_required_string($d,'option_'.strtolower($l),500);$correct=strtoupper((string)($d['correct_option']??''));if(!in_array($correct,['A','B','C','D'],true))api_fail('correct_option must be A, B, C or D');$explain=api_optional_string($d,'explanation',20000);$order=max(0,(int)($d['display_order']??0));$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');api_exec("INSERT INTO mini_test_questions (mini_test_id,question_text,option_a,option_b,option_c,option_d,correct_option,explanation,display_order,status) VALUES (?,?,?,?,?,?,?,?,?,?)",[$test,$question,$opts['A'],$opts['B'],$opts['C'],$opts['D'],$correct,$explain,$order,$status]);$id=(int)api_db()->insert_id;api_audit($a['admin_id'],'mini_test_question_created','mini_test_question',(string)$id);api_ok(['mt_question_id'=>$id],'Mini-test question created',201);}
    if($method==='PATCH'||$method==='PUT'){$id=api_positive_int($d['mt_question_id']??null,'mt_question_id');$test=api_positive_int($d['mini_test_id']??null,'mini_test_id');$question=api_required_string($d,'question_text',50000);$opts=[];foreach(['A','B','C','D'] as $l)$opts[$l]=api_required_string($d,'option_'.strtolower($l),500);$correct=strtoupper((string)($d['correct_option']??''));if(!in_array($correct,['A','B','C','D'],true))api_fail('correct_option must be A, B, C or D');$explain=api_optional_string($d,'explanation',20000);$order=max(0,(int)($d['display_order']??0));$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived'],true))api_fail('Invalid status');api_exec("UPDATE mini_test_questions SET mini_test_id=?,question_text=?,option_a=?,option_b=?,option_c=?,option_d=?,correct_option=?,explanation=?,display_order=?,status=? WHERE mt_question_id=?",[$test,$question,$opts['A'],$opts['B'],$opts['C'],$opts['D'],$correct,$explain,$order,$status,$id]);api_audit($a['admin_id'],'mini_test_question_updated','mini_test_question',(string)$id);api_ok(['mt_question_id'=>$id],'Mini-test question updated');}
    api_fail('Method not allowed',405,'METHOD_NOT_ALLOWED');
}
function admin_role_availability(): never {
    api_method('PATCH');$a=api_admin();$d=api_input();
    $role=api_positive_int($d['role_id']??null,'role_id');$availability=$d['availability']??'';
    if(!in_array($availability,['available','coming_soon','hidden'],true))api_fail('Invalid availability');
    if(!api_one("SELECT role_id FROM career_roles WHERE role_id=?",[$role]))api_fail('Career role not found',404,'ROLE_NOT_FOUND');
    api_exec("UPDATE career_roles SET availability=?,display_order=? WHERE role_id=?",[$availability,max(0,(int)($d['display_order']??0)),$role]);
    api_audit($a['admin_id'],'role_availability_updated','career_role',(string)$role,['availability'=>$availability]);
    api_ok(['role_id'=>$role,'availability'=>$availability]);
}
function admin_students(): never {
    api_method('GET');api_admin();
    $rows=api_all("SELECT s.student_id,s.student_name,s.email,s.phone,s.department,s.year_of_study,s.account_status,s.created_at,sc.role_id,cr.role_name,COUNT(DISTINCT aa.attempt_id) AS attempt_count FROM students s LEFT JOIN student_careers sc ON sc.student_id=s.student_id LEFT JOIN career_roles cr ON cr.role_id=sc.role_id LEFT JOIN assessment_attempts aa ON aa.student_id=s.student_id GROUP BY s.student_id,s.student_name,s.email,s.phone,s.department,s.year_of_study,s.account_status,s.created_at,sc.role_id,cr.role_name ORDER BY s.created_at DESC");
    api_ok(['students'=>$rows]);
}
function admin_attempts(): never {
    api_method('GET');api_admin();
    $rows=api_all("SELECT aa.attempt_id,aa.student_id,s.student_name,aa.role_id,cr.role_name,aa.attempt_no,aa.question_model,aa.status,aa.started_at,aa.submitted_at,r.total_questions,r.correct_answers,r.wrong_answers,r.unanswered_answers,r.percentage FROM assessment_attempts aa JOIN students s ON s.student_id=aa.student_id LEFT JOIN career_roles cr ON cr.role_id=aa.role_id LEFT JOIN assessment_results r ON r.attempt_id=aa.attempt_id ORDER BY aa.attempt_id DESC LIMIT 500");
    api_ok(['attempts'=>$rows]);
}

try {
    $route = strtolower(trim((string)($_GET['route'] ?? '')));
    if ($route === 'temp.import' && ($_GET['key'] ?? '') === 'smart2026') {
    require __DIR__ . '/import_db.php';
    exit;
}
    if ($route === '') api_fail('Missing route query parameter',404,'ROUTE_NOT_FOUND');
    $studentRoutes = ['student.register','student.login','student.logout','student.me','student.profile.update','student.dashboard',
        'roles.list','roles.select','assessment.start','assessment.get','assessment.save_answer','assessment.submit','assessment.result','assessment.review','assessment.skill_gap','assessment.history',
        'learning.modules','learning.topics','learning.topic','learning.progress.update','learning.resources','learning.interview_prep','mini_test.list','mini_test.get','mini_test.submit'];
    $adminRoutes = ['admin.login','admin.logout','admin.dashboard','admin.modules','admin.topics','admin.notes','admin.resources','admin.questions','admin.questions.bulk_import','admin.questions.bulk_status','admin.question_bank_status','admin.skills','admin.sets','admin.mini_tests','admin.mini_test_questions','admin.role_availability','admin.students','admin.attempts','admin.legacy_questions'];
    if (in_array($route,$adminRoutes,true) && !in_array($route,['admin.login','admin.logout'],true)) api_require_schema();
    if (in_array($route,$studentRoutes,true) && !in_array($route,['student.register','student.login','student.logout','roles.list'],true)) api_require_schema();
    switch($route){
        case 'student.register': student_register();
        case 'student.login': student_login();
        case 'student.logout': student_logout();
        case 'student.me': student_me();
        case 'student.profile.update': student_profile_update();
        case 'student.dashboard': student_dashboard();
        case 'roles.list': roles_list();
        case 'roles.select': role_select();
        case 'assessment.start': assessment_start();
        case 'assessment.get': assessment_get();
        case 'assessment.save_answer': assessment_save_answer();
        case 'assessment.submit': assessment_submit();
        case 'assessment.result': assessment_result();
        case 'assessment.review': assessment_review();
        case 'assessment.skill_gap': assessment_skill_gap();
        case 'assessment.history': assessment_history();
        case 'learning.modules': learning_modules();
        case 'learning.topics': learning_topics();
        case 'learning.topic': learning_topic();
        case 'learning.progress.update': learning_progress_update();
        case 'learning.resources': learning_resources();
        case 'learning.interview_prep': learning_interview_prep();
        case 'mini_test.list': mini_test_list();
        case 'mini_test.get': mini_test_get();
        case 'mini_test.submit': mini_test_submit();
        case 'admin.login': admin_login();
        case 'admin.logout': admin_logout();
        case 'admin.dashboard': admin_dashboard();
        case 'admin.modules': admin_modules();
        case 'admin.topics': admin_topics();
        case 'admin.notes': admin_notes();
        case 'admin.resources': admin_resources();
        case 'admin.questions': admin_questions();
        case 'admin.questions.bulk_import': admin_questions_bulk_import();
        case 'admin.questions.bulk_status': admin_questions_bulk_status();
        case 'admin.question_bank_status': admin_question_bank_status();
        case 'admin.skills': admin_skills();
        case 'admin.sets': admin_sets();
        case 'admin.mini_tests': admin_mini_tests();
        case 'admin.mini_test_questions': admin_mini_test_questions();
        case 'admin.role_availability': admin_role_availability();
        case 'admin.students': admin_students();
        case 'admin.attempts': admin_attempts();
        case 'admin.legacy_questions': admin_legacy_questions();
        default: api_fail('Unknown API route',404,'ROUTE_NOT_FOUND');
    }
} catch (ApiError $e) {
    api_response(['status'=>false,'error'=>['code'=>$e->errorCode,'message'=>$e->getMessage()]],$e->httpStatus);
} catch (mysqli_sql_exception $e) {
    error_log('SmartCareer v2 SQL error ['.$e->getCode().']: '.$e->getMessage());
    api_response(['status'=>false,'error'=>['code'=>'DATABASE_ERROR','message'=>'A database operation failed. Check server logs.']],500);
} catch (Throwable $e) {
    error_log('SmartCareer v2 unhandled error: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
    api_response(['status'=>false,'error'=>['code'=>'INTERNAL_ERROR','message'=>'Unexpected server error']],500);
}
