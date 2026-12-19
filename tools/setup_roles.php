<?php
$f='E:/xampp/htdocs/smart_career_system/tools/seed_helper.php';
$s=file_get_contents($f);
if(strpos($s,'seedNewQuestions')===false){
$s.='
function seedNewQuestions($p,$r,$qs){$ii=$p->prepare("INSERT INTO question_items(item_id,item_uid,bank,role_id,status)VALUES(?,?,\'v1\',?,\'published\')");$iv=$p->prepare("INSERT INTO question_versions(item_id,version_no,question_text,option_a,option_b,option_c,option_d,correct_option,explanation,difficulty,question_type,marks,content_hash)VALUES(?,1,?,?,?,?,?,?,?,?,?,1,?)");$uv=$p->prepare("UPDATE question_items SET current_version_id=? WHERE item_id=?");foreach($qs as $q){[$id,$qt,$a,$b,$c,$d,$ans,$exp,$dif,$typ]=$q;$uid=sprintf(\'R%d_Q%04d\',$r,$id);$h=hash(\'sha256\',$qt.\'|\'.$a.\'|\'.$b.\'|\'.$c.\'|\'.$d.\'|\'.$ans);$ii->execute([$id,$uid,$r]);$iv->execute([$id,$qt,$a,$b,$c,$d,$ans,$exp,$dif,$typ,$h]);$uv->execute([(int)$p->lastInsertId(),$id]);}}
';
file_put_contents($f,$s);
}
require $f;
$p=getPdo();
$p->exec("INSERT INTO career_roles(role_id,role_name,description,availability,display_order)VALUES(5,'AI & Generative AI Engineer','Builds LLM applications, RAG pipelines, AI agents, and ML workflows','available',5),(6,'Cybersecurity & SOC Analyst','Monitors threats, analyzes security incidents, and hardens networks & apps','available',6),(7,'Cloud & DevOps Engineer','Automates cloud infrastructure, CI/CD pipelines, containers, and Kubernetes','available',7) ON DUPLICATE KEY UPDATE role_name=VALUES(role_name),description=VALUES(description),availability='available'");
echo "Helper updated & Roles 5, 6, 7 created!\n";
