
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

// Allow POST only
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

// Read JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);

    $conn->close();
    exit;
}

// Get profile fields
$student_name = trim($data["student_name"] ?? "");
$phone = trim($data["phone"] ?? "");
$department = trim($data["department"] ?? "");
$year_of_study = intval($data["year_of_study"] ?? 0);

// Validate fields
if (
    $student_name === "" ||
    $phone === "" ||
    $department === "" ||
    $year_of_study <= 0
) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "All profile fields are required"
    ]);

    $conn->close();
    exit;
}

// Validate year
if ($year_of_study > 10) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid year of study"
    ]);

    $conn->close();
    exit;
}

// Update authenticated student's profile
$sql = "UPDATE students
        SET student_name = ?,
            phone = ?,
            department = ?,
            year_of_study = ?
        WHERE student_id = ?";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Profile update service error"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param(
    "sssii",
    $student_name,
    $phone,
    $department,
    $year_of_study,
    $student_id
);

if ($stmt->execute()) {

    echo json_encode([
        "status" => true,
        "message" => "Student profile updated successfully"
    ], JSON_PRETTY_PRINT);

} else {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Profile update failed"
    ]);
}

$stmt->close();
$conn->close();

?>
