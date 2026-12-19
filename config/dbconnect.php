<?php
/**
 * Shared database connection for legacy endpoints.
 * Configure with config/database.local.php (copy from the example) or SC_DB_* environment variables.
 * Local XAMPP defaults are retained for backward compatibility only.
 */
$configPath = __DIR__ . "/database.local.php";
$dbConfig = [];
if (is_file($configPath)) {
    $loadedConfig = require $configPath;
    if (is_array($loadedConfig)) $dbConfig = $loadedConfig;
}
$dbHost = $dbConfig["host"] ?? (getenv("SC_DB_HOST") ?: "localhost");
$dbUser = $dbConfig["username"] ?? (getenv("SC_DB_USER") ?: "root");
$dbPassword = $dbConfig["password"] ?? ((getenv("SC_DB_PASSWORD") !== false) ? getenv("SC_DB_PASSWORD") : "");
$dbName = $dbConfig["database"] ?? (getenv("SC_DB_NAME") ?: "smart_career_db_test");
$dbPort = (int)($dbConfig["port"] ?? (getenv("SC_DB_PORT") ?: 3306));
$dbSocket = $dbConfig["socket"] ?? (getenv("SC_DB_SOCKET") ?: null);

try {
    $conn = new mysqli($dbHost, $dbUser, $dbPassword, $dbName, $dbPort, $dbSocket ?: null);
    $conn->set_charset("utf8mb4");
} catch (Throwable $e) {
    error_log("Smart Career database connection failed: " . $e->getMessage());
    if (!headers_sent()) header("Content-Type: application/json; charset=utf-8");
    http_response_code(503);
    echo json_encode([
        "status" => false,
        "message" => "Database connection failed. Check config/database.local.php."
    ]);
    exit;
}
?>
