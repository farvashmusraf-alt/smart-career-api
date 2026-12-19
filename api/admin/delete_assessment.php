
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Allow only POST method
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// Verify admin authentication
$admin = requireAdminAuth($conn);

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

// Validate assessment ID
if (
    !isset($data["assessment_id"]) ||
    !is_numeric($data["assessment_id"]) ||
    (int)$data["assessment_id"] <= 0
) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Valid assessment ID is required"
    ]);
    exit;
}

$assessment_id = (int)$data["assessment_id"];

// Check assessment existence
$stmt = $conn->prepare(
    "SELECT assessment_id, assessment_name
     FROM assessments
     WHERE assessment_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Assessment not found"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$assessment = $result->fetch_assoc();
$stmt->close();

// Check linked questions
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM questions
     WHERE assessment_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$question_result = $stmt->get_result()->fetch_assoc();
$question_count = (int)$question_result["total"];
$stmt->close();

// Check student attempts
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM assessment_attempts
     WHERE assessment_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$attempt_result = $stmt->get_result()->fetch_assoc();
$attempt_count = (int)$attempt_result["total"];
$stmt->close();

// Prevent deletion when dependencies exist
if ($question_count > 0 || $attempt_count > 0) {
    http_response_code(409);

    echo json_encode([
        "status" => false,
        "message" => "Cannot delete assessment because linked questions or student attempts exist",
        "dependencies" => [
            "question_count" => $question_count,
            "attempt_count" => $attempt_count
        ]
    ]);

    $conn->close();
    exit;
}

// Delete assessment
$stmt = $conn->prepare(
    "DELETE FROM assessments
     WHERE assessment_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Unable to prepare deletion"]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Failed to delete assessment"
    ]);
} elseif ($stmt->affected_rows === 1) {
    echo json_encode([
        "status" => true,
        "message" => "Assessment deleted successfully",
        "deleted_assessment" => [
            "assessment_id" => $assessment_id,
            "assessment_name" => $assessment["assessment_name"]
        ]
    ]);
} else {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Assessment not found"
    ]);
}

$stmt->close();
$conn->close();

?>
