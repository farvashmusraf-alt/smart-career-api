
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

if (
    !isset($data["skill_id"]) ||
    !isset($data["resource_title"]) ||
    !isset($data["resource_type"]) ||
    !isset($data["resource_url"])
) {
    echo json_encode([
        "status" => false,
        "message" => "All required fields must be provided"
    ]);
    exit;
}

$skill_id = filter_var(
    $data["skill_id"],
    FILTER_VALIDATE_INT
);

$resource_title = trim($data["resource_title"]);
$resource_type = trim($data["resource_type"]);
$description = isset($data["description"])
    ? trim($data["description"])
    : "";

$resource_url = trim($data["resource_url"]);

// Validate skill ID
if (!$skill_id || $skill_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid skill ID"
    ]);
    exit;
}

// Validate title
if ($resource_title === "" || strlen($resource_title) > 150) {
    echo json_encode([
        "status" => false,
        "message" => "Resource title is required and must not exceed 150 characters"
    ]);
    exit;
}

// Validate resource type
$allowed_types = ["Video", "PDF", "Website", "Documentation", "Practice"];

if (!in_array($resource_type, $allowed_types, true)) {
    echo json_encode([
        "status" => false,
        "message" => "Resource type must be Video, PDF, Website, Documentation or Practice"
    ]);
    exit;
}

// Validate URL
if (!filter_var($resource_url, FILTER_VALIDATE_URL)) {
    echo json_encode([
        "status" => false,
        "message" => "Please provide a valid resource URL"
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

// Check whether skill exists
$check_sql = "SELECT skill_id FROM skills WHERE skill_id = ?";

$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("i", $skill_id);
$check_stmt->execute();

$check_result = $check_stmt->get_result();

if ($check_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Skill not found"
    ]);
    $check_stmt->close();
    $conn->close();
    exit;
}

$check_stmt->close();

// Insert resource
$insert_sql = "
    INSERT INTO learning_resources
    (
        skill_id,
        resource_title,
        resource_type,
        description,
        resource_url
    )
    VALUES (?, ?, ?, ?, ?)
";

$stmt = $conn->prepare($insert_sql);

if (!$stmt) {
    echo json_encode([
        "status" => false,
        "message" => "Resource query preparation failed"
    ]);
    $conn->close();
    exit;
}

$stmt->bind_param(
    "issss",
    $skill_id,
    $resource_title,
    $resource_type,
    $description,
    $resource_url
);

if ($stmt->execute()) {

    $resource_id = $stmt->insert_id;

    echo json_encode([
        "status" => true,
        "message" => "Learning resource added successfully",
        "resource" => [
            "resource_id" => $resource_id,
            "skill_id" => $skill_id,
            "resource_title" => $resource_title,
            "resource_type" => $resource_type,
            "description" => $description,
            "resource_url" => $resource_url
        ]
    ], JSON_PRETTY_PRINT);

} else {

    echo json_encode([
        "status" => false,
        "message" => "Failed to add learning resource"
    ]);
}

$stmt->close();
$conn->close();
?>
