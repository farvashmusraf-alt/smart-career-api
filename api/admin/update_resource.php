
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

$required = [
    "resource_id",
    "skill_id",
    "resource_title",
    "resource_type",
    "resource_url"
];

foreach ($required as $field) {
    if (!isset($data[$field])) {
        echo json_encode([
            "status" => false,
            "message" => "$field is required"
        ]);
        exit;
    }
}

$resource_id = filter_var($data["resource_id"], FILTER_VALIDATE_INT);
$skill_id = filter_var($data["skill_id"], FILTER_VALIDATE_INT);

$resource_title = trim($data["resource_title"]);
$resource_type = trim($data["resource_type"]);
$description = isset($data["description"])
    ? trim($data["description"])
    : "";

$resource_url = trim($data["resource_url"]);

if (!$resource_id || $resource_id <= 0 ||
    !$skill_id || $skill_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid resource ID or skill ID"
    ]);
    exit;
}

if ($resource_title === "" || strlen($resource_title) > 150) {
    echo json_encode([
        "status" => false,
        "message" => "Resource title is required and must not exceed 150 characters"
    ]);
    exit;
}

$allowed_types = ["Video", "PDF", "Website", "Documentation", "Practice"];

if (!in_array($resource_type, $allowed_types, true)) {
    echo json_encode([
        "status" => false,
        "message" => "Resource type must be Video, PDF, Website, Documentation or Practice"
    ]);
    exit;
}

if (!filter_var($resource_url, FILTER_VALIDATE_URL)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid resource URL"
    ]);
    exit;
}

$url_scheme = strtolower(
    parse_url($resource_url, PHP_URL_SCHEME) ?? ""
);

if (!in_array($url_scheme, ["http", "https"], true)) {
    echo json_encode([
        "status" => false,
        "message" => "Only HTTP and HTTPS URLs are allowed"
    ]);
    exit;
}

// Check resource exists
$check_resource = $conn->prepare(
    "SELECT resource_id FROM learning_resources WHERE resource_id = ?"
);

$check_resource->bind_param("i", $resource_id);
$check_resource->execute();

$resource_result = $check_resource->get_result();

if ($resource_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Learning resource not found"
    ]);
    $check_resource->close();
    $conn->close();
    exit;
}

$check_resource->close();

// Check skill exists
$check_skill = $conn->prepare(
    "SELECT skill_id FROM skills WHERE skill_id = ?"
);

$check_skill->bind_param("i", $skill_id);
$check_skill->execute();

$skill_result = $check_skill->get_result();

if ($skill_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Skill not found"
    ]);
    $check_skill->close();
    $conn->close();
    exit;
}

$check_skill->close();

// Update resource
$sql = "
    UPDATE learning_resources
    SET
        skill_id = ?,
        resource_title = ?,
        resource_type = ?,
        description = ?,
        resource_url = ?
    WHERE resource_id = ?
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        "status" => false,
        "message" => "Update query preparation failed"
    ]);
    $conn->close();
    exit;
}

$stmt->bind_param(
    "issssi",
    $skill_id,
    $resource_title,
    $resource_type,
    $description,
    $resource_url,
    $resource_id
);

if ($stmt->execute()) {
    echo json_encode([
        "status" => true,
        "message" => "Learning resource updated successfully",
        "resource_id" => $resource_id
    ], JSON_PRETTY_PRINT);
} else {
    echo json_encode([
        "status" => false,
        "message" => "Failed to update learning resource"
    ]);
}

$stmt->close();
$conn->close();
?>
