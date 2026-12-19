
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

// Verify student authentication
$studentAuth = requireStudentAuth($conn);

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

// Get skill ID
$skill_id = filter_var(
    $data["skill_id"] ?? null,
    FILTER_VALIDATE_INT
);

// Validate skill ID
if (!$skill_id || $skill_id < 1) {

    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Valid skill ID is required"
    ]);

    exit;
}

// Verify skill exists
$check_sql = "SELECT skill_id
              FROM skills
              WHERE skill_id = ?
              LIMIT 1";

$check_stmt = $conn->prepare($check_sql);

if (!$check_stmt) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to verify skill"
    ]);

    $conn->close();
    exit;
}

$check_stmt->bind_param("i", $skill_id);
$check_stmt->execute();

$check_result = $check_stmt->get_result();

if ($check_result->num_rows === 0) {

    http_response_code(404);

    echo json_encode([
        "status" => false,
        "message" => "Skill not found"
    ]);

    $check_stmt->close();
    $conn->close();
    exit;
}

$check_stmt->close();

// Fetch learning resources
$sql = "SELECT
            resource_id,
            skill_id,
            resource_title,
            resource_type,
            description,
            resource_url
        FROM learning_resources
        WHERE skill_id = ?
        ORDER BY resource_id DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve learning resources"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param("i", $skill_id);

if (!$stmt->execute()) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve learning resources"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();

$resources = [];

while ($row = $result->fetch_assoc()) {

    $resources[] = $row;
}

// Send response
http_response_code(200);

echo json_encode([
    "status" => true,
    "message" => count($resources) > 0
        ? "Learning resources retrieved successfully"
        : "No learning resources available for this skill",
    "skill_id" => $skill_id,
    "total_resources" => count($resources),
    "resources" => $resources
], JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();

?>
