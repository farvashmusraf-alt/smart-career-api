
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

$role_id = isset($data["role_id"])
    ? intval($data["role_id"]) : 0;

if ($role_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid role ID is required"
    ]);
    exit;
}

// Check whether the career role exists
$check = $conn->prepare(
    "SELECT role_id, role_name
     FROM career_roles
     WHERE role_id = ?"
);

$check->bind_param("i", $role_id);
$check->execute();

$result = $check->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Career role not found"
    ]);

    $check->close();
    $conn->close();
    exit;
}

$role = $result->fetch_assoc();
$check->close();

// Check related records
$related_tables = [
    "skills",
    "assessments",
    "student_careers"
];

$related_counts = [];

foreach ($related_tables as $table) {

    $sql = "SELECT COUNT(*) AS total
            FROM `$table`
            WHERE role_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $role_id);
    $stmt->execute();

    $count_result = $stmt->get_result();
    $count_data = $count_result->fetch_assoc();

    $related_counts[$table] = intval($count_data["total"]);

    $stmt->close();
}

// Prevent deletion if related records exist
$total_related = array_sum($related_counts);

if ($total_related > 0) {

    echo json_encode([
        "status" => false,
        "message" => "Cannot delete career role because related records exist",
        "related_records" => $related_counts
    ], JSON_PRETTY_PRINT);

    $conn->close();
    exit;
}

// Delete the role
$delete = $conn->prepare(
    "DELETE FROM career_roles WHERE role_id = ?"
);

$delete->bind_param("i", $role_id);

try {

    if ($delete->execute() && $delete->affected_rows > 0) {

        echo json_encode([
            "status" => true,
            "message" => "Career role deleted successfully",
            "deleted_role" => [
                "role_id" => $role_id,
                "role_name" => $role["role_name"]
            ]
        ], JSON_PRETTY_PRINT);

    } else {

        echo json_encode([
            "status" => false,
            "message" => "Unable to delete career role"
        ]);
    }

} catch (mysqli_sql_exception $e) {

    if ($e->getCode() == 1451) {
        echo json_encode([
            "status" => false,
            "message" => "Cannot delete career role because related records exist"
        ]);
    } else {
        echo json_encode([
            "status" => false,
            "message" => "Failed to delete career role"
        ]);
    }
}

$delete->close();
$conn->close();
?>
