<?php
$c = new mysqli('127.0.0.1', 'root', '', 'smart_career_phase1_rehearsal');
if ($c->connect_error) die($c->connect_error . PHP_EOL);

$r = $c->query("SHOW CREATE VIEW v_migration_fingerprints");
if (!$r) die($c->error . PHP_EOL);

$row = $r->fetch_assoc();
echo $row['Create View'] . PHP_EOL;

$c->close();
?>
