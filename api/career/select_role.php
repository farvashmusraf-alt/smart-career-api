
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

// Get authenticated student ID from token
$student_id = intval($studentAuth["student_id"]);

// Get JSON input
$data = json_decode(file_get_contents("php://input"), true);

// Validate JSON
if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);

    exit;
}

// Get role ID
$role_id = filter_var(
    $data["role_id"] ?? null,
    FILTER_VALIDATE_INT
);

// Validate role ID
if (!$role_id || $role_id < 1) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Valid role ID is required"
    ]);

    exit;
}

// Check career role exists
$stmt = $conn->prepare(
    "SELECT role_id, role_name
     FROM career_roles
     WHERE role_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Unable to verify career role"
    ]);
    exit;
}

$stmt->bind_param("i", $role_id);
$stmt->execute();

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
$role_name = $role["role_name"];

$stmt->close();

// Check existing career selection
$stmt = $conn->prepare(
    "SELECT student_career_id
     FROM student_careers
     WHERE student_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Unable to check career selection"
    ]);
    exit;
}

$stmt->bind_param("i", $student_id);
$stmt->execute();

$existing = $stmt->get_result();

if ($existing->num_rows > 0) {

    // Update existing selection
    $stmt->close();

    $stmt = $conn->prepare(
        "UPDATE student_careers
         SET role_id = ?
         WHERE student_id = ?"
    );

    if ($stmt) {
        $stmt->bind_param("ii", $role_id, $student_id);
    }

} else {

    // Insert new selection
    $stmt->close();

    $stmt = $conn->prepare(
        "INSERT INTO student_careers (student_id, role_id)
         VALUES (?, ?)"
    );

    if ($stmt) {
        $stmt->bind_param("ii", $student_id, $role_id);
    }
}

// Check statement preparation
if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to save career selection"
    ]);

    $conn->close();
    exit;
}

// Execute query
if ($stmt->execute()) {

    http_response_code(200);

    echo json_encode([
        "status" => true,
        "message" => "Career role selected successfully",
        "student_id" => $student_id,
        "role_id" => $role_id,
        "role_name" => $role_name
    ]);

} else {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to save career selection"
    ]);
}

$stmt->close();
$conn->close();

?>
