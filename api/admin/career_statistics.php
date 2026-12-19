
<?php
header("Content-Type: application/json");
require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
function respond($status, $message, $data = null) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "career_statistics" => $data
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    respond(false, "GET method required");
}

try {

    $sql = "
        SELECT
            cr.role_id,
            cr.role_name,
            COUNT(DISTINCT sc.student_id) AS total_students

        FROM career_roles cr

        LEFT JOIN student_careers sc
            ON cr.role_id = sc.role_id

        GROUP BY cr.role_id, cr.role_name

        ORDER BY total_students DESC, cr.role_name ASC
    ";

    $result = $conn->query($sql);

    if (!$result) {
        throw new Exception("Unable to fetch career statistics");
    }

    $statistics = [];

    while ($row = $result->fetch_assoc()) {

        $count = (int)$row["total_students"];

        $statistics[] = [
            "role_id" => (int)$row["role_id"],
            "role_name" => $row["role_name"],
            "total_students" => $count
        ];

    }

    $total_result = $conn->query(
        "SELECT COUNT(DISTINCT student_id) AS total FROM student_careers"
    );
    if (!$total_result) {
        throw new Exception("Unable to calculate selected student count");
    }
    $total_row = $total_result->fetch_assoc();
    $total_selected_students = (int)$total_row["total"];

    respond(true, "Career statistics retrieved successfully", [
        "total_career_roles" => count($statistics),
        "total_selected_students" => $total_selected_students,
        "careers" => $statistics
    ]);

} catch (Exception $e) {

    respond(false, "Unable to retrieve career statistics");

}
?>
