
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

// Authenticate student using access token
$studentAuth = requireStudentAuth($conn);
$student_id = intval($studentAuth["student_id"]);

// Retrieve assessment history
$sql = "SELECT
            r.result_id,
            aa.attempt_id,
            a.assessment_name,
            cr.role_name,
            r.total_questions,
            r.correct_answers,
            r.wrong_answers,
            r.total_score,
            r.percentage,
            r.time_taken,
            r.completed_at
        FROM assessment_results r
        INNER JOIN assessment_attempts aa
            ON r.attempt_id = aa.attempt_id
        INNER JOIN assessments a
            ON aa.assessment_id = a.assessment_id
        INNER JOIN career_roles cr
            ON a.role_id = cr.role_id
        WHERE aa.student_id = ?
        ORDER BY r.completed_at DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve assessment history"
    ]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $student_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve assessment history"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();

$history = [];

while ($row = $result->fetch_assoc()) {
    $history[] = $row;
}

echo json_encode([
    "status" => true,
    "message" => count($history) > 0
        ? "Assessment history retrieved successfully"
        : "No assessment history found",
    "student_id" => $student_id,
    "total_assessments" => count($history),
    "assessment_history" => $history
], JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();
?>
