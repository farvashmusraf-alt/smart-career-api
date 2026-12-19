<?php
$c = new mysqli('127.0.0.1', 'root', '', 'smart_career_phase1_rehearsal');
if ($c->connect_error) die($c->connect_error . PHP_EOL);

$sql = "
SELECT
    aa.attempt_id,
    aa.student_id,
    aa.assessment_id,
    aa.status,
    aa.started_at,
    aa.submitted_at,
    a.duration_minutes,
    (SELECT COUNT(*) FROM student_answers sa
      WHERE sa.attempt_id = aa.attempt_id) AS saved_answers,
    (SELECT COUNT(*) FROM assessment_results r
      WHERE r.attempt_id = aa.attempt_id) AS result_rows,
    (SELECT COUNT(*) FROM attempt_questions aq
      WHERE aq.attempt_id = aa.attempt_id) AS assigned_questions
FROM assessment_attempts aa
LEFT JOIN assessments a ON a.assessment_id = aa.assessment_id
WHERE aa.attempt_id = 4
";

$r = $c->query($sql);
if (!$r) die($c->error . PHP_EOL);

print_r($r->fetch_assoc());
$c->close();
?>
