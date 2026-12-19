
<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

if (!isset($_GET["student_id"]) || !is_numeric($_GET["student_id"])) {
    echo json_encode([
        "status" => false,
        "message" => "Valid student_id is required"
    ]);
    exit;
}

$student_id = (int) $_GET["student_id"];

if ($student_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid student ID"
    ]);
    exit;
}

// Get student profile and selected career
$profile_sql = "
    SELECT
        s.student_id,
        s.student_name,
        s.email,
        s.phone,
        s.department,
        s.year_of_study,
        s.created_at,
        cr.role_id,
        cr.role_name,
        sc.selected_at
    FROM students s
    LEFT JOIN (
            SELECT sc1.student_id, sc1.role_id, sc1.selected_at
            FROM student_careers sc1
            INNER JOIN (
                SELECT student_id, MAX(student_career_id) AS latest_career_id
                FROM student_careers
                GROUP BY student_id
            ) latest
                ON latest.latest_career_id = sc1.student_career_id
        ) sc
            ON s.student_id = sc.student_id
        LEFT JOIN career_roles cr
            ON sc.role_id = cr.role_id
    WHERE s.student_id = ?
";

$profile_stmt = $conn->prepare($profile_sql);

if (!$profile_stmt) {
    echo json_encode([
        "status" => false,
        "message" => "Profile query preparation failed"
    ]);
    exit;
}

$profile_stmt->bind_param("i", $student_id);
$profile_stmt->execute();

$profile_result = $profile_stmt->get_result();

if ($profile_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);
    exit;
}

$student = $profile_result->fetch_assoc();
$profile_stmt->close();

// Get assessment history
$history_sql = "
    SELECT
        aa.attempt_id,
        aa.assessment_id,
        a.assessment_name,
        cr.role_name,
        aa.status,
        aa.started_at,
        aa.submitted_at,
        ar.total_questions,
        ar.correct_answers,
        ar.wrong_answers,
        ar.total_score,
        ar.percentage,
        ar.time_taken,
        ar.completed_at
    FROM assessment_attempts aa
    INNER JOIN assessments a
        ON aa.assessment_id = a.assessment_id
    INNER JOIN career_roles cr
        ON a.role_id = cr.role_id
    LEFT JOIN assessment_results ar
        ON aa.attempt_id = ar.attempt_id
    WHERE aa.student_id = ?
    ORDER BY aa.started_at DESC
";

$history_stmt = $conn->prepare($history_sql);

if (!$history_stmt) {
    echo json_encode([
        "status" => false,
        "message" => "History query preparation failed"
    ]);
    exit;
}

$history_stmt->bind_param("i", $student_id);
$history_stmt->execute();

$history_result = $history_stmt->get_result();

$assessment_history = [];

while ($row = $history_result->fetch_assoc()) {
    $assessment_history[] = $row;
}

$history_stmt->close();

echo json_encode([
    "status" => true,
    "message" => "Student details retrieved successfully",
    "student" => $student,
    "assessment_history" => $assessment_history,
    "total_attempts" => count($assessment_history)
], JSON_PRETTY_PRINT);

$conn->close();
?>
