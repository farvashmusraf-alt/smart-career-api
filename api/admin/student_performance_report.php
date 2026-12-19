<?php

header("Content-Type: application/json");

// Allow only GET method
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

header("Access-Control-Allow-Methods: GET");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Verify admin authentication
$admin = requireAdminAuth($conn);

// Get optional filters
$student_id = isset($_GET['student_id'])
    ? intval($_GET['student_id']) : 0;

$role_id = isset($_GET['role_id'])
    ? intval($_GET['role_id']) : 0;

$keyword = isset($_GET['keyword'])
    ? trim($_GET['keyword']) : "";

// Base query
$sql = "
    SELECT
        st.student_id,
        st.student_name,
        st.email,
        st.department,
        st.year_of_study,
        st.account_status,

        cr.role_id,
        cr.role_name,

        COUNT(DISTINCT aa.attempt_id) AS total_attempts,

        COUNT(DISTINCT CASE
            WHEN aa.status = 'completed'
            THEN aa.attempt_id
        END) AS completed_attempts,

        COUNT(DISTINCT CASE
            WHEN aa.status = 'in_progress'
            THEN aa.attempt_id
        END) AS in_progress_attempts,

        COUNT(DISTINCT CASE
            WHEN aa.status = 'timed_out'
            THEN aa.attempt_id
        END) AS timed_out_attempts,

        COUNT(DISTINCT ar.result_id) AS total_results,

        ROUND(AVG(ar.percentage), 2) AS average_percentage,

        MAX(ar.percentage) AS highest_percentage,

        COALESCE(SUM(ar.correct_answers), 0)
            AS total_correct_answers,

        COALESCE(SUM(ar.wrong_answers), 0)
            AS total_wrong_answers,

        MAX(ar.completed_at) AS latest_assessment_date

    FROM students st

    LEFT JOIN student_careers sc
        ON st.student_id = sc.student_id

    LEFT JOIN career_roles cr
        ON sc.role_id = cr.role_id

    LEFT JOIN assessment_attempts aa
        ON st.student_id = aa.student_id

    LEFT JOIN assessment_results ar
        ON aa.attempt_id = ar.attempt_id

    WHERE 1 = 1
";

$types = "";
$params = [];

// Student filter
if ($student_id > 0) {
    $sql .= " AND st.student_id = ?";
    $types .= "i";
    $params[] = $student_id;
}

// Career role filter
if ($role_id > 0) {
    $sql .= " AND cr.role_id = ?";
    $types .= "i";
    $params[] = $role_id;
}

// Keyword filter
if ($keyword !== "") {
    $sql .= " AND (
        st.student_name LIKE ?
        OR st.email LIKE ?
    )";

    $types .= "ss";

    $search = "%" . $keyword . "%";

    $params[] = $search;
    $params[] = $search;
}

// Grouping and ordering
$sql .= "
    GROUP BY
        st.student_id,
        st.student_name,
        st.email,
        st.department,
        st.year_of_study,
        st.account_status,
        cr.role_id,
        cr.role_name

    ORDER BY st.student_id DESC
";

// Prepare query
$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Query preparation failed"
    ]);

    $conn->close();
    exit;
}

// Bind parameters
if (!empty($params)) {
    if (!$stmt->bind_param($types, ...$params)) {
        http_response_code(500);

        echo json_encode([
            "status" => false,
            "message" => "Failed to bind query parameters"
        ]);

        $stmt->close();
        $conn->close();
        exit;
    }
}

// Execute query
if (!$stmt->execute()) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve student performance reports"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

// Retrieve results
$result = $stmt->get_result();

$students = [];

while ($row = $result->fetch_assoc()) {

    $students[] = [
        "student_id" => (int)$row['student_id'],
        "student_name" => $row['student_name'],
        "email" => $row['email'],
        "department" => $row['department'],
        "year_of_study" => $row['year_of_study'],
        "account_status" => $row['account_status'],

        "selected_career" => [
            "role_id" => $row['role_id'] !== null
                ? (int)$row['role_id'] : null,
            "role_name" => $row['role_name']
        ],

        "performance" => [
            "total_attempts" => (int)$row['total_attempts'],
            "completed_attempts" => (int)$row['completed_attempts'],
            "in_progress_attempts" => (int)$row['in_progress_attempts'],
            "timed_out_attempts" => (int)$row['timed_out_attempts'],
            "total_results" => (int)$row['total_results'],

            "average_percentage" =>
                $row['average_percentage'] !== null
                ? (float)$row['average_percentage'] : 0,

            "highest_percentage" =>
                $row['highest_percentage'] !== null
                ? (float)$row['highest_percentage'] : 0,

            "total_correct_answers" =>
                (int)$row['total_correct_answers'],

            "total_wrong_answers" =>
                (int)$row['total_wrong_answers'],

            "latest_assessment_date" =>
                $row['latest_assessment_date']
        ]
    ];
}

$stmt->close();

// Final response
echo json_encode([
    "status" => true,
    "message" => "Student performance reports retrieved successfully",
    "total_students" => count($students),
    "students" => $students
], JSON_PRETTY_PRINT);

$conn->close();

?>