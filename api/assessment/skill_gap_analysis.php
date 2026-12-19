
<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

// Allow only POST method
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// Authenticate student
$studentAuth = requireStudentAuth($conn);
$student_id = intval($studentAuth["student_id"]);

// Read JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);
    exit;
}

$attempt_id = filter_var(
    $data["attempt_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$attempt_id || $attempt_id <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Valid attempt ID is required"
    ]);
    exit;
}

// Verify attempt belongs to authenticated student
$verify_sql = "SELECT attempt_id, status
               FROM assessment_attempts
               WHERE attempt_id = ?
                 AND student_id = ?";

$verify_stmt = $conn->prepare($verify_sql);

if (!$verify_stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Unable to verify assessment attempt"
    ]);
    $conn->close();
    exit;
}

$verify_stmt->bind_param("ii", $attempt_id, $student_id);
$verify_stmt->execute();

$verify_result = $verify_stmt->get_result();

if ($verify_result->num_rows == 0) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Assessment attempt not found"
    ]);
    $verify_stmt->close();
    $conn->close();
    exit;
}

$attempt = $verify_result->fetch_assoc();
$verify_stmt->close();

if ($attempt["status"] !== "completed") {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Skill gap analysis is available only for completed assessments"
    ]);
    $conn->close();
    exit;
}

// Retrieve skill-wise performance using assigned questions only
$sql = "SELECT
            s.skill_id,
            s.skill_name,
            COUNT(aq.question_id) AS total_questions,
            COALESCE(SUM(
                CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END
            ), 0) AS correct_answers,
            COALESCE(SUM(
                CASE WHEN sa.is_correct = 0 THEN 1 ELSE 0 END
            ), 0) AS wrong_answers
        FROM assessment_attempts aa
        INNER JOIN assessments a
            ON aa.assessment_id = a.assessment_id
        INNER JOIN skills s
            ON s.role_id = a.role_id
        LEFT JOIN questions q
            ON q.skill_id = s.skill_id
            AND q.assessment_id = a.assessment_id
        LEFT JOIN attempt_questions aq
            ON aq.question_id = q.question_id
            AND aq.attempt_id = aa.attempt_id
        LEFT JOIN student_answers sa
            ON sa.question_id = aq.question_id
            AND sa.attempt_id = aa.attempt_id
        WHERE aa.attempt_id = ?
          AND aa.student_id = ?
        GROUP BY s.skill_id, s.skill_name
        ORDER BY s.skill_id";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve skill gap analysis"
    ]);
    $conn->close();
    exit;
}

$stmt->bind_param("ii", $attempt_id, $student_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve skill gap analysis"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();

$skills = [];

while ($row = $result->fetch_assoc()) {

    $total = intval($row["total_questions"]);
    $correct = intval($row["correct_answers"]);
    $wrong = intval($row["wrong_answers"]);

    if ($total == 0) {
        $percentage = 0;
        $level = "Not Assessed";
    } else {

        $percentage = round(($correct / $total) * 100, 2);

        if ($percentage >= 70) {
            $level = "Strong";
        } elseif ($percentage >= 40) {
            $level = "Moderate";
        } else {
            $level = "Needs Improvement";
        }
    }

    $skills[] = [
        "skill_id" => intval($row["skill_id"]),
        "skill_name" => $row["skill_name"],
        "total_questions" => $total,
        "correct_answers" => $correct,
        "wrong_answers" => $wrong,
        "percentage" => $percentage,
        "skill_level" => $level
    ];
}

echo json_encode([
    "status" => true,
    "message" => "Skill gap analysis completed successfully",
    "student_id" => $student_id,
    "attempt_id" => $attempt_id,
    "skills" => $skills
], JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();
?>
