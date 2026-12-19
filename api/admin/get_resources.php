
<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

// Optional skill ID filter
$skill_id = null;

if (isset($_GET["skill_id"])) {
    $skill_id = filter_var(
        $_GET["skill_id"],
        FILTER_VALIDATE_INT
    );

    if (!$skill_id || $skill_id <= 0) {
        echo json_encode([
            "status" => false,
            "message" => "Invalid skill ID"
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
}

$sql = "
    SELECT
        lr.resource_id,
        lr.skill_id,
        lr.resource_title,
        lr.resource_type,
        lr.description,
        lr.resource_url,
        lr.created_at,
        s.skill_name,
        cr.role_id,
        cr.role_name
    FROM learning_resources lr
    INNER JOIN skills s
        ON lr.skill_id = s.skill_id
    INNER JOIN career_roles cr
        ON s.role_id = cr.role_id
";

if ($skill_id !== null) {
    $sql .= " WHERE lr.skill_id = ?";
}

$sql .= " ORDER BY lr.created_at DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        "status" => false,
        "message" => "Resource query preparation failed"
    ]);
    $conn->close();
    exit;
}

if ($skill_id !== null) {
    $stmt->bind_param("i", $skill_id);
}

$stmt->execute();

$result = $stmt->get_result();

$resources = [];

while ($row = $result->fetch_assoc()) {
    $resources[] = $row;
}

$stmt->close();
$conn->close();

echo json_encode([
    "status" => true,
    "message" => "Learning resources retrieved successfully",
    "total_resources" => count($resources),
    "resources" => $resources
], JSON_PRETTY_PRINT);
?>
