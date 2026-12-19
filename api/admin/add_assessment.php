<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);
    exit;
}

$role_id = isset($data["role_id"])
    ? intval($data["role_id"]) : 0;

$assessment_name = isset($data["assessment_name"])
    ? trim($data["assessment_name"]) : "";

$total_questions = isset($data["total_questions"])
    ? intval($data["total_questions"]) : 20;

$duration_minutes = isset($data["duration_minutes"])
    ? intval($data["duration_minutes"]) : 30;

// Validate role ID
if ($role_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid career role ID is required"
    ]);
    exit;
}

// Validate assessment name
if ($assessment_name === "" || strlen($assessment_name) > 100) {
    echo json_encode([
        "status" => false,
        "message" => "Assessment name is required and must not exceed 100 characters"
    ]);
    exit;
}

// Validate question count and duration
if ($total_questions <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Total questions must be greater than zero"
    ]);
    exit;
}

if ($duration_minutes <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Duration must be greater than zero"
    ]);
    exit;
}

// Check whether role exists
$check_role = $conn->prepare(
    "SELECT role_id, role_name
     FROM career_roles
     WHERE role_id = ?"
);

$check_role->bind_param("i", $role_id);
$check_role->execute();

$role_result = $check_role->get_result();

if ($role_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Career role not found"
    ]);

    $check_role->close();
    $conn->close();
    exit;
}

$role = $role_result->fetch_assoc();
$check_role->close();

// Check duplicate assessment name for the same role
$check = $conn->prepare(
    "SELECT assessment_id
     FROM assessments
     WHERE role_id = ? AND assessment_name = ?"
);

$check->bind_param("is", $role_id, $assessment_name);
$check->execute();

$duplicate = $check->get_result();

if ($duplicate->num_rows > 0) {
    echo json_encode([
        "status" => false,
        "message" => "This assessment already exists for the selected career role"
    ]);

    $check->close();
    $conn->close();
    exit;
}

$check->close();

// Insert assessment
$stmt = $conn->prepare(
    "INSERT INTO assessments
     (role_id, assessment_name, total_questions, duration_minutes)
     VALUES (?, ?, ?, ?)"
);

$stmt->bind_param(
    "isii",
    $role_id,
    $assessment_name,
    $total_questions,
    $duration_minutes
);

try {

    if ($stmt->execute()) {

        $assessment_id = $conn->insert_id;

        echo json_encode([
            "status" => true,
            "message" => "Assessment added successfully",
            "assessment" => [
                "assessment_id" => $assessment_id,
                "role_id" => $role_id,
                "role_name" => $role["role_name"],
                "assessment_name" => $assessment_name,
                "total_questions" => $total_questions,
                "duration_minutes" => $duration_minutes
            ]
        ], JSON_PRETTY_PRINT);

    } else {

        echo json_encode([
            "status" => false,
            "message" => "Unable to add assessment"
        ]);
    }

} catch (mysqli_sql_exception $e) {

    echo json_encode([
        "status" => false,
        "message" => "Failed to add assessment"
    ]);
}

$stmt->close();
$conn->close();
?>
