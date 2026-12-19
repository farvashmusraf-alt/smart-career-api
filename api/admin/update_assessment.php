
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

$assessment_id = isset($data["assessment_id"]) ? (int)$data["assessment_id"] : 0;
$role_id = isset($data["role_id"]) ? (int)$data["role_id"] : 0;
$assessment_name = isset($data["assessment_name"]) ? trim($data["assessment_name"]) : "";
$total_questions = isset($data["total_questions"]) ? (int)$data["total_questions"] : 0;
$duration_minutes = isset($data["duration_minutes"]) ? (int)$data["duration_minutes"] : 0;

// Validate input
if ($assessment_id <= 0 || $role_id <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Valid assessment ID and role ID are required"
    ]);
    exit;
}

if ($assessment_name === "" || strlen($assessment_name) > 100) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Assessment name is required and must not exceed 100 characters"
    ]);
    exit;
}

if ($total_questions <= 0 || $duration_minutes <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Total questions and duration must be greater than zero"
    ]);
    exit;
}

// Check whether assessment exists
$stmt = $conn->prepare(
    "SELECT assessment_id FROM assessments WHERE assessment_id = ?"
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

$stmt->close();

// Check whether career role exists
$stmt = $conn->prepare(
    "SELECT role_name FROM career_roles WHERE role_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $role_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$role_result = $stmt->get_result();

if ($role_result->num_rows === 0) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Career role not found"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$role = $role_result->fetch_assoc();
$stmt->close();

// Check duplicate assessment name
$stmt = $conn->prepare(
    "SELECT assessment_id
     FROM assessments
     WHERE role_id = ?
       AND assessment_name = ?
       AND assessment_id != ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("isi", $role_id, $assessment_name, $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$duplicate_result = $stmt->get_result();

if ($duplicate_result->num_rows > 0) {
    http_response_code(409);
    echo json_encode([
        "status" => false,
        "message" => "This assessment name already exists for the selected career role"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$stmt->close();

// Update assessment
$stmt = $conn->prepare(
    "UPDATE assessments
     SET role_id = ?,
         assessment_name = ?,
         total_questions = ?,
         duration_minutes = ?
     WHERE assessment_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Unable to update assessment"]);
    $conn->close();
    exit;
}

$stmt->bind_param(
    "isiii",
    $role_id,
    $assessment_name,
    $total_questions,
    $duration_minutes,
    $assessment_id
);

if ($stmt->execute()) {
    echo json_encode([
        "status" => true,
        "message" => "Assessment updated successfully",
        "assessment" => [
            "assessment_id" => $assessment_id,
            "role_id" => $role_id,
            "role_name" => $role["role_name"],
            "assessment_name" => $assessment_name,
            "total_questions" => $total_questions,
            "duration_minutes" => $duration_minutes
        ]
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Failed to update assessment"
    ]);
}

$stmt->close();
$conn->close();

?>
