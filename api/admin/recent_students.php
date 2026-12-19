
<?php
header("Content-Type: application/json");
require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
function respond($status, $message, $data = null) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "recent_students" => $data
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    respond(false, "GET method required");
}

// Number of students to retrieve
$limit = isset($_GET["limit"])
    ? filter_var($_GET["limit"], FILTER_VALIDATE_INT)
    : 10;

if ($limit === false || $limit === null || $limit < 1 || $limit > 100) {
    respond(false, "Limit must be between 1 and 100");
}

try {

    $sql = "
        SELECT
            s.student_id,
            s.student_name,
            s.email,
            s.phone,
            s.department,
            s.year_of_study,
            s.created_at,
            cr.role_id,
            cr.role_name,
            sc.selected_at

        FROM students s

        LEFT JOIN (
            SELECT sc1.student_id, sc1.role_id, sc1.selected_at
            FROM student_careers sc1
            INNER JOIN (
                SELECT student_id, MAX(student_career_id) AS latest_career_id
                FROM student_careers
                GROUP BY student_id
            ) latest
                ON latest.latest_career_id = sc1.student_career_id
        ) sc
            ON s.student_id = sc.student_id
        LEFT JOIN career_roles cr
            ON sc.role_id = cr.role_id

        ORDER BY s.created_at DESC, s.student_id DESC

        LIMIT ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();

    $result = $stmt->get_result();

    $students = [];

    while ($row = $result->fetch_assoc()) {

        $students[] = [
            "student_id" => (int)$row["student_id"],
            "student_name" => $row["student_name"],
            "email" => $row["email"],
            "phone" => $row["phone"],
            "department" => $row["department"],
            "year_of_study" => $row["year_of_study"],
            "registered_at" => $row["created_at"],
            "selected_career" => $row["role_name"],
            "selected_at" => $row["selected_at"]
        ];
    }

    $stmt->close();

    respond(
        true,
        "Recent students retrieved successfully",
        $students
    );

} catch (Exception $e) {

    respond(false, "Unable to retrieve recent students");

}
?>
