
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

// Retrieve result only for authenticated student
$sql = "SELECT
            r.result_id,
            r.attempt_id,
            s.student_name,
            cr.role_name,
            a.assessment_name,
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
        INNER JOIN students s
            ON aa.student_id = s.student_id
        INNER JOIN assessments a
            ON aa.assessment_id = a.assessment_id
        INNER JOIN career_roles cr
            ON a.role_id = cr.role_id
        WHERE r.attempt_id = ?
          AND aa.student_id = ?";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve assessment result"
    ]);
    $conn->close();
    exit;
}

$stmt->bind_param("ii", $attempt_id, $student_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve assessment result"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();

if ($result->num_rows == 0) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Assessment result not found"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$row = $result->fetch_assoc();

echo json_encode([
    "status" => true,
    "message" => "Assessment result retrieved successfully",
    "result" => $row
], JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();
?>
