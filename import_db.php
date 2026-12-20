<?php
header('Content-Type: text/plain; charset=utf-8');
set_time_limit(300);

$url = getenv('DATABASE_URL');
if (!$url) { die("ERROR: DATABASE_URL env var not found.\n"); }
$p = parse_url($url);

$conn = new mysqli($p['host'], $p['user'], $p['pass'], ltrim($p['path'], '/'), $p['port'] ?? 3306);
if ($conn->connect_error) { die("DB Connect Error: " . $conn->connect_error . "\n"); }
$conn->set_charset('utf8mb4');

$sqlFile = __DIR__ . '/migrations/003_rehearsal_nobom.sql';
if (!file_exists($sqlFile)) { die("ERROR: SQL file not found at $sqlFile\n"); }

$sql = file_get_contents($sqlFile);
echo "Connected! Running SQL file (" . strlen($sql) . " bytes)...\n";

if ($conn->multi_query($sql)) {
    $count = 0;
    do {
        $count++;
        if ($res = $conn->store_result()) { $res->free(); }
        if ($conn->errno) {
            echo "ERROR on statement #$count: [{$conn->errno}] {$conn->error}\n";
            break;
        }
    } while ($conn->more_results() && $conn->next_result());
    echo "Finished! Executed $count statements.\n";
} else {
    echo "INITIAL ERROR: [{$conn->errno}] {$conn->error}\n";
}

$r = $conn->query("SHOW TABLES");
echo "Tables now in DB: " . $r->num_rows . "\n";
$conn->close();