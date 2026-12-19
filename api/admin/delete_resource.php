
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

if (!isset($data["resource_id"])) {
    echo json_encode([
        "status" => false,
        "message" => "Resource ID is required"
    ]);
    exit;
}

$resource_id = filter_var(
    $data["resource_id"],
    FILTER_VALIDATE_INT
);

if (!$resource_id || $resource_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid resource ID"
    ]);
    exit;
}

// Check whether resource exists
$check_sql = "
    SELECT resource_id, resource_title
    FROM learning_resources
    WHERE resource_id = ?
";

$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("i", $resource_id);
$check_stmt->execute();

$result = $check_stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Learning resource not found"
    ]);
    $check_stmt->close();
    $conn->close();
    exit;
}

$resource = $result->fetch_assoc();
$check_stmt->close();

// Delete resource
$delete_sql = "
    DELETE FROM learning_resources
    WHERE resource_id = ?
";

$stmt = $conn->prepare($delete_sql);
$stmt->bind_param("i", $resource_id);

if ($stmt->execute() && $stmt->affected_rows === 1) {

    echo json_encode([
        "status" => true,
        "message" => "Learning resource deleted successfully",
        "deleted_resource" => [
            "resource_id" => $resource_id,
            "resource_title" => $resource["resource_title"]
        ]
    ], JSON_PRETTY_PRINT);

} else {

    echo json_encode([
        "status" => false,
        "message" => "Failed to delete learning resource"
    ]);

}

$stmt->close();
$conn->close();
?>
