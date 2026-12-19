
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
    !isset($data["student_id"]) ||
    !isset($data["account_status"])
) {
    echo json_encode([
        "status" => false,
        "message" => "Student ID and account status are required"
    ]);
    exit;
}

$student_id = filter_var(
    $data["student_id"],
    FILTER_VALIDATE_INT
);

$account_status = trim($data["account_status"]);

if (!$student_id || $student_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid student ID"
    ]);
    exit;
}

if (!in_array($account_status, ["active", "inactive"], true)) {
    echo json_encode([
        "status" => false,
        "message" => "Status must be active or inactive"
    ]);
    exit;
}

// Check student exists
$check_sql = "SELECT student_id FROM students WHERE student_id = ?";
$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("i", $student_id);
$check_stmt->execute();

$result = $check_stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);
    $check_stmt->close();
    $conn->close();
    exit;
}

$check_stmt->close();

// Update account status
$update_sql = "
    UPDATE students
    SET account_status = ?
    WHERE student_id = ?
";

$stmt = $conn->prepare($update_sql);
$stmt->bind_param("si", $account_status, $student_id);

if ($stmt->execute()) {
    echo json_encode([
        "status" => true,
        "message" => "Student account status updated successfully",
        "student_id" => $student_id,
        "account_status" => $account_status
    ], JSON_PRETTY_PRINT);
} else {
    echo json_encode([
        "status" => false,
        "message" => "Failed to update student account status"
    ]);
}

$stmt->close();
$conn->close();
?>
