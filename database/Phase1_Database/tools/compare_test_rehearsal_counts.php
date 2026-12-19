<?php
mysqli_report(MYSQLI_REPORT_OFF);

function inspectDb($name) {
    $c = new mysqli('127.0.0.1', 'root', '', $name);
    if ($c->connect_error) die("$name CONNECTION FAILED: " . $c->connect_error . PHP_EOL);

    $out = [];
    foreach (['admins', 'admin_tokens'] as $table) {
        $r = $c->query("SELECT COUNT(*) AS n FROM `$table`");
        if (!$r) die($c->error . PHP_EOL);
        $out[$table] = (int)$r->fetch_assoc()['n'];
    }
    $c->close();
    return $out;
}

foreach (['smart_career_db_test', 'smart_career_phase1_rehearsal'] as $db) {
    $v = inspectDb($db);
    echo $db . PHP_EOL;
    foreach ($v as $table => $count) {
        echo "  $table = $count rows" . PHP_EOL;
    }
}
?>
