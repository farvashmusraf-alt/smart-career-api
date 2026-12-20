<?php
require __DIR__ . '/../../config/dbconnect.php';
header('Content-Type: text/plain');

if (!isset($_GET['key']) || $_GET['key'] !== 'smart2026') {
    http_response_code(403);
    die('Forbidden');
}

mysqli_report(MYSQLI_REPORT_OFF);

$sqlFile = __DIR__ . '/../../migrations/001_init.sql';
if (!file_exists($sqlFile)) die('SQL file not found');

$lines = file($sqlFile);
$query = '';
$inTrigger = false;
$count = 0;

$conn->query("SET FOREIGN_KEY_CHECKS=0");

foreach ($lines as $line) {
    $trim = trim($line);
    if (
        $trim === '' ||
        strpos($trim, '--') === 0 ||
        strpos($trim, '/*!') === 0 ||
        strpos($trim, 'LOCK TABLES') === 0 ||
        strpos($trim, 'UNLOCK TABLES') === 0 ||
        strpos($trim, 'DELIMITER') === 0
    ) {
        continue;
    }
    if (preg_match('/^(BEFORE|AFTER)\s+(INSERT|UPDATE|DELETE)/i', $trim) || stripos($trim, 'FOR EACH ROW') !== false) {
        $inTrigger = true;
        continue;
    }
    if ($inTrigger) {
        if (strpos($trim, 'END */') !== false) {
            $inTrigger = false;
        }
        continue;
    }

    $query .= $line;
    if (substr(rtrim($trim), -1) === ';') {
        if (!$conn->query($query)) {
            echo "ERR: " . $conn->error . "\n";
        } else {
            $count++;
        }
        $query = '';
    }
}

$conn->query("SET FOREIGN_KEY_CHECKS=1");
echo "DONE! Executed $count queries.\n";