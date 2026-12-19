
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);

    exit;
}

// Verify student token
$studentAuth = requireStudentAuth($conn);

// Get authenticated student ID
$student_id = intval($studentAuth["student_id"]);

// Get JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);

    exit;
}

// Get attempt ID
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

// Verify attempt ownership and retrieve assessment details
$sql = "SELECT
            aa.attempt_id,
            aa.status AS attempt_status,
            a.assessment_id,
            a.assessment_name,
            a.total_questions,
            a.duration_minutes,
            cr.role_id,
            cr.role_name
        FROM assessment_attempts aa
        INNER JOIN assessments a
            ON aa.assessment_id = a.assessment_id
        INNER JOIN career_roles cr
            ON a.role_id = cr.role_id
        WHERE aa.attempt_id = ?
        AND aa.student_id = ?";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Unable to verify assessment attempt"
    ]);
    exit;
}

$stmt->bind_param("ii", $attempt_id, $student_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);

    echo json_encode([
        "status" => false,
        "message" => "Assessment attempt not found for this student"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$assessment = $result->fetch_assoc();

if ($assessment["attempt_status"] !== "in_progress") {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "This assessment attempt is not in progress"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

// Fetch only questions assigned to this attempt
$question_sql = "SELECT
                    q.question_id,
                    q.question_text,
                    q.option_a,
                    q.option_b,
                    q.option_c,
                    q.option_d,
                    q.marks,
                    q.difficulty_level,
                    aq.display_order
                 FROM attempt_questions aq
                 INNER JOIN questions q
                    ON aq.question_id = q.question_id
                 WHERE aq.attempt_id = ?
                 ORDER BY aq.display_order ASC";

$qstmt = $conn->prepare($question_sql);

if (!$qstmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve assessment questions"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$qstmt->bind_param("i", $attempt_id);
$qstmt->execute();

$question_result = $qstmt->get_result();

$questions = [];

while ($row = $question_result->fetch_assoc()) {
    $questions[] = $row;
}

// Verify question count
if (count($questions) !== intval($assessment["total_questions"])) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Assigned questions are missing or incomplete. Please restart the assessment."
    ], JSON_PRETTY_PRINT);

    $stmt->close();
    $qstmt->close();
    $conn->close();
    exit;
}

// Send response
echo json_encode([
    "status" => true,
    "message" => "Assigned assessment questions retrieved successfully",
    "assessment" => [
        "attempt_id" => $assessment["attempt_id"],
        "assessment_id" => $assessment["assessment_id"],
        "role_id" => $assessment["role_id"],
        "role_name" => $assessment["role_name"],
        "assessment_name" => $assessment["assessment_name"],
        "total_questions" => $assessment["total_questions"],
        "duration_minutes" => $assessment["duration_minutes"],
        "attempt_status" => $assessment["attempt_status"]
    ],
    "actual_questions" => count($questions),
    "questions" => $questions
], JSON_PRETTY_PRINT);

$stmt->close();
$qstmt->close();
$conn->close();

?>
