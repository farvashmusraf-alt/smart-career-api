<?php
$f = __DIR__ . '/seed_helper.php';
$lines = file($f);
$out = [];
foreach ($lines as $line) {
  if (strpos($line, 'function publishSets') === 0) {
    $out[] = 'function publishSets($p,$r,$st,$en){$p->exec("DELETE FROM question_set_items WHERE role_id=$r");$p->exec("DELETE FROM question_sets WHERE role_id=$r");$is=$p->prepare("INSERT INTO question_sets(role_id,bank_version,set_code,status,published_at)VALUES(?,?,?,\'published\',NOW())");$ii=$p->prepare("INSERT INTO question_set_items(set_id,role_id,bank_version,item_id,position)VALUES(?,?,?,?,?)");$all=range($st,$en);foreach([1=>'A',2=>'B',3=>'C',4=>'D'] as $bv=>$code){$is->execute([$r,$bv,$code]);$sid=(int)$p->lastInsertId();foreach($all as $pos=>$id){$ii->execute([$sid,$r,$bv,$id,$pos+1]);}}}' . "\n";
  } else {
    $out[] = $line;
  }
}
file_put_contents($f, implode('', $out));
require $f;
$p = getPdo();
publishSets($p, 7, 851, 900);
$sql = "SELECT s.set_code,COUNT(i.item_id) cnt,MIN(i.item_id) min_id,MAX(i.item_id) max_id,GROUP_CONCAT(i.item_id ORDER BY i.position) seq FROM question_sets s JOIN question_set_items i ON i.set_id=s.set_id WHERE s.role_id=7 GROUP BY s.set_id,s.set_code";
foreach ($p->query($sql) as $r) {
  $parts = explode(',', $r['seq']);
  echo $r['set_code'] . ": count=" . $r['cnt'] . " | range=" . $r['min_id'] . "-" . $r['max_id'] . " | first5=" . implode(',', array_slice($parts, 0, 5)) . " | last5=" . implode(',', array_slice($parts, -5)) . "\n";
}
