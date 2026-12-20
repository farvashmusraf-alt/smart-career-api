<?php
/**
 * Shared database connection for legacy endpoints.
 * Supports DATABASE_URL (EthioDeploy/cloud), config/database.local.php, or SC_DB_* env vars.
 * Local XAMPP defaults are retained for backward compatibility only.
 */
$configPath = __DIR__ . "/database.local.php";
$dbConfig = [];
if (is_file($configPath)) {
    $loadedConfig = require $configPath;
    if (is_array($loadedConfig)) $dbConfig = $loadedConfig;
}

$databaseUrl = getenv("DATABASE_URL") ?: ($_ENV["DATABASE_URL"] ?? ($_SERVER["DATABASE_URL"] ?? ""));
if ($databaseUrl !== "") {
    $parts = parse_url($databaseUrl);
    if (is_array($parts)) {
        $dbConfig = [
            "host" => $parts["host"] ?? "127.0.0.1",
            "username" => isset($parts["user"]) ? urldecode($parts["user"]) : "root",
            "password" => isset($parts["pass"]) ? urldecode($parts["pass"]) : "",
            "database" => isset($parts["path"]) ? ltrim($parts["path"], "/") : "",
            "port" => (int)($parts["port"] ?? 3306),
        ];
    }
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