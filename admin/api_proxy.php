<?php
require_once __DIR__ . "/includes/session.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

$routes = [
    "login.php" => ["POST"],
    "v2" => ["GET", "POST", "PATCH", "PUT"],
    "logout.php" => ["POST"],
    "verify_token.php" => ["GET"],
    "dashboard.php" => ["GET"],
    "get_roles.php" => ["GET"],
    "add_role.php" => ["POST"],
    "update_role.php" => ["POST"],
    "delete_role.php" => ["POST"],
    "get_skills.php" => ["GET"],
    "get_skills_by_role.php" => ["GET"],
    "add_skill.php" => ["POST"],
    "update_skill.php" => ["POST"],
    "delete_skill.php" => ["POST"],
    "get_assessments.php" => ["GET"],
    "add_assessment.php" => ["POST"],
    "update_assessment.php" => ["POST"],
    "delete_assessment.php" => ["POST"],
    "get_questions.php" => ["GET"],
    "get_questions_by_assessment.php" => ["GET"],
    "add_question.php" => ["POST"],
    "update_question.php" => ["POST"],
    "delete_question.php" => ["POST"],
    "get_resources.php" => ["GET"],
    "add_resource.php" => ["POST"],
    "update_resource.php" => ["POST"],
    "delete_resource.php" => ["POST"],
    "recent_students.php" => ["GET"],
    "recent_assessment_activity.php" => ["GET"],
    "career_statistics.php" => ["GET"],
    "assessment_performance.php" => ["GET"],
    "student_details.php" => ["GET"],
    "student_performance.php" => ["GET"],
    "search_students.php" => ["GET"],
    "update_student_status.php" => ["POST"],
    "get_students_by_status.php" => ["GET"],
    "assessment_result_report.php" => ["GET"],
    "skill_gap_report.php" => ["GET"],
    "student_performance_report.php" => ["GET"]
];

$endpoint = isset($_GET["endpoint"]) ? basename((string)$_GET["endpoint"]) : "";
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if ($endpoint === "v2") {
    $v2Allowed = [
        "admin.dashboard" => ["GET"], "admin.modules" => ["GET","POST","PATCH","PUT"],
        "admin.topics" => ["GET","POST","PATCH","PUT"], "admin.notes" => ["GET","POST","PATCH","PUT"],
        "admin.resources" => ["GET","POST","PATCH","PUT"], "admin.questions" => ["GET","POST","PATCH","PUT"],
        "admin.questions.bulk_import" => ["POST"], "admin.questions.bulk_status" => ["POST"], "admin.question_bank_status" => ["GET"], "admin.skills" => ["GET"],
        "admin.sets" => ["GET","POST","PATCH"], "admin.mini_tests" => ["GET","POST","PATCH","PUT"],
        "admin.mini_test_questions" => ["GET","POST","PATCH","PUT"],
        "admin.role_availability" => ["PATCH"], "admin.students" => ["GET"], "admin.attempts" => ["GET"], "admin.legacy_questions" => ["GET"]
    ];
    $v2Route = (string)($_GET["route"] ?? "");
    if (!isset($v2Allowed[$v2Route]) || !in_array($method, $v2Allowed[$v2Route], true)) {
        http_response_code(404);
        echo json_encode(["status"=>false,"message"=>"Requested v2 admin action is not available"]);
        exit;
    }
}

if (!isset($routes[$endpoint]) || !in_array($method, $routes[$endpoint], true)) {
    http_response_code(404);
    echo json_encode(["status" => false, "message" => "Requested admin action is not available"]);
    exit;
}

unset($_GET["endpoint"]);

$apiPath = __DIR__ . "/../api/admin/" . $endpoint;

if ($endpoint === "login.php") {
    // The existing API creates the token. Keep that token in the server-side session;
    // never send the raw bearer token to browser JavaScript.
    ob_start();
    $oldCwd = getcwd();
    chdir(dirname($apiPath));
    require $apiPath;
    if ($oldCwd !== false) {
        chdir($oldCwd);
    }
    $raw = ob_get_clean();
    $result = json_decode($raw, true);

    if (is_array($result) && !empty($result["status"]) &&
        !empty($result["authentication"]["token"])) {
        $_SESSION["admin_token"] = $result["authentication"]["token"];
        $_SESSION["admin_user"] = $result["admin"] ?? [];
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        session_regenerate_id(true);

        unset($result["authentication"]["token"]);
        $result["csrf_token"] = $_SESSION["csrf_token"];
        echo json_encode($result);
    } else {
        echo $raw;
    }
    exit;
}

if (empty($_SESSION["admin_token"])) {
    http_response_code(401);
    echo json_encode(["status" => false, "message" => "Admin session has expired. Please sign in again."]);
    exit;
}

if (in_array($method, ["POST", "PATCH", "PUT", "DELETE"], true)) {
    $headers = function_exists("getallheaders") ? getallheaders() : [];
    $csrf = $headers["X-CSRF-Token"] ?? $headers["x-csrf-token"] ??
        ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? "");

    if (empty($_SESSION["csrf_token"]) || !is_string($csrf) ||
        !hash_equals($_SESSION["csrf_token"], $csrf)) {
        http_response_code(403);
        echo json_encode(["status" => false, "message" => "Security check failed. Refresh the page and try again."]);
        exit;
    }
}

if ($endpoint === "v2") {
    $_SERVER["HTTP_AUTHORIZATION"] = "Bearer " . $_SESSION["admin_token"];
    require __DIR__ . "/../api/v2/index.php";
    exit;
}

$_SERVER["HTTP_AUTHORIZATION"] = "Bearer " . $_SESSION["admin_token"];

if ($endpoint === "logout.php") {
    ob_start();
    $oldCwd = getcwd();
    chdir(dirname($apiPath));
    require $apiPath;
    if ($oldCwd !== false) {
        chdir($oldCwd);
    }
    $raw = ob_get_clean();
    $result = json_decode($raw, true);

    if (is_array($result) && !empty($result["status"])) {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), "", time() - 42000, $params["path"], "", $params["secure"], $params["httponly"]);
        }
        session_destroy();
    }
    echo $raw;
    exit;
}

// Run the existing API in-process. The allowlist above prevents arbitrary file inclusion.
// Changing the working directory preserves the relative include paths used by the existing APIs.
$oldCwd = getcwd();
chdir(dirname($apiPath));
require $apiPath;
if ($oldCwd !== false) {
    chdir($oldCwd);
}
?>
