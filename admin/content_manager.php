<?php
require_once __DIR__ . "/includes/session.php";
if (empty($_SESSION["admin_token"])) {
    header("Location: login.php");
    exit;
}
$adminName = $_SESSION["admin_user"]["username"] ?? "Administrator";
$csrfToken = $_SESSION["csrf_token"] ?? "";
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Content Studio Â· Smart Career System</title>
<link rel="stylesheet" href="assets/css/admin.css?v=1">
<style>
.content-studio{max-width:1440px;margin:0 auto;padding:24px;color:#18233b}
.studio-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:22px}
.studio-head h1{font-size:26px;margin:0 0 6px}.studio-head p{margin:0;color:#66738b}
.studio-grid{display:grid;grid-template-columns:minmax(320px,430px) minmax(0,1fr);gap:18px}
.studio-card{background:#fff;border:1px solid #e5eaf2;border-radius:16px;padding:20px;box-shadow:0 8px 28px rgba(20,35,65,.04)}
.studio-card h2{font-size:17px;margin:0 0 6px}.studio-help{font-size:13px;color:#718098;line-height:1.5;margin:0 0 16px}
.studio-field{display:block;margin:12px 0 6px;font-size:13px;font-weight:700;color:#39465d}
.studio-select,.studio-input,.studio-textarea{width:100%;border:1px solid #dce3ed;border-radius:9px;padding:11px 12px;font:inherit;color:#1e293b;background:#fff}
.studio-textarea{min-height:240px;resize:vertical;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:12px;line-height:1.55}
.studio-row{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.studio-button{border:0;border-radius:9px;background:#1e3a65;color:#fff;padding:11px 16px;font-weight:700;cursor:pointer}
.studio-button.secondary{background:#edf2f8;color:#273a58}.studio-button:disabled{opacity:.5;cursor:wait}
.studio-actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:14px}
.studio-result{white-space:pre-wrap;overflow:auto;max-height:560px;background:#101a2d;color:#dbeafe;border-radius:12px;padding:16px;font:12px/1.55 ui-monospace,SFMono-Regular,Consolas,monospace}
.studio-status{font-size:13px;margin:12px 0;color:#64748b}.studio-status.error{color:#b42318}.studio-status.success{color:#067647}
.studio-shortcuts{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.studio-chip{border:1px solid #dce3ed;background:#f7f9fc;border-radius:999px;padding:7px 11px;font-size:12px;cursor:pointer;color:#33445f}
.studio-chip:hover{background:#eaf0f8}
@media(max-width:900px){.studio-grid{grid-template-columns:1fr}.studio-head{display:block}.studio-head .studio-button{margin-top:14px}}
</style>
</head>
<body class="admin-body">
<div class="content-studio">
  <div class="studio-head">
    <div><div class="eyebrow">SMART CAREER SYSTEM Â· ADMIN</div><h1>Learning & Question Studio</h1><p>Manage learning modules, topic notes, question bank versions, fixed sets, resources and mini-tests.</p></div>
    <a class="studio-button secondary" href="index.php" style="text-decoration:none;display:inline-block">â† Back to dashboard</a>
  </div>
  <div class="studio-shortcuts">
    <button class="studio-chip" data-template="admin.modules">Modules</button>
    <button class="studio-chip" data-template="admin.topics">Topics</button>
    <button class="studio-chip" data-template="admin.notes">Learning notes</button>
    <button class="studio-chip" data-template="admin.questions">Question bank</button>
    <button class="studio-chip" data-template="admin.questions.bulk_import">Bulk question import</button>
    <button class="studio-chip" data-template="admin.questions.bulk_status">Bulk publish questions</button>
    <button class="studio-chip" data-template="admin.sets">Sets A/B/C/D</button>
    <button class="studio-chip" data-template="admin.resources">Resources</button>
    <button class="studio-chip" data-template="admin.mini_tests">Mini-tests</button>
    <button class="studio-chip" data-template="admin.question_bank_status">Bank readiness</button>
    <button class="studio-chip" data-template="admin.legacy_questions">Legacy archive (read-only)</button>
  </div>
  <div class="studio-grid">
    <section class="studio-card">
      <h2>Content action</h2>
      <p class="studio-help">Choose an operation, edit the JSON body, and submit. The API validates role ownership, question versions, set distribution and overlap rules before saving.</p>
      <label class="studio-field" for="route">API operation</label>
      <select class="studio-select" id="route">
        <option value="admin.modules">Learning modules</option>
        <option value="admin.topics">Learning topics</option>
        <option value="admin.notes">Learning notes</option>
        <option value="admin.resources">Learning resources</option>
        <option value="admin.questions">Question bank</option>
        <option value="admin.questions.bulk_import">Bulk question import</option>
        <option value="admin.questions.bulk_status">Bulk publish question items</option>
        <option value="admin.sets">Assessment sets</option>
        <option value="admin.mini_tests">Mini-tests</option>
        <option value="admin.mini_test_questions">Mini-test questions</option>
        <option value="admin.role_availability">Role availability</option>
        <option value="admin.question_bank_status">Question bank readiness</option>
        <option value="admin.skills">Skills lookup</option>
        <option value="admin.students">Students</option>
        <option value="admin.attempts">Assessment attempts</option>
        <option value="admin.legacy_questions">Legacy question archive (read-only)</option>
      </select>
      <div class="studio-row">
        <div><label class="studio-field" for="method">Method</label><select class="studio-select" id="method"><option>GET</option><option>POST</option><option>PATCH</option></select></div>
        <div><label class="studio-field" for="query">GET query string</label><input class="studio-input" id="query" placeholder="role_id=2"></div>
      </div>
      <label class="studio-field" for="body">JSON body</label>
      <textarea class="studio-textarea" id="body" spellcheck="false"></textarea>
      <div class="studio-actions">
        <button class="studio-button" id="send">Run action</button>
        <button class="studio-button secondary" id="load">Load / refresh</button>
        <button class="studio-button secondary" id="sample">Load sample</button>
      </div>
      <div class="studio-status" id="status" aria-live="polite">Ready. Use GET to inspect existing records.</div>
    </section>
    <section class="studio-card">
      <h2>API response</h2>
      <p class="studio-help">The server response appears here. Errors are shown without exposing database credentials or internal SQL.</p>
      <pre class="studio-result" id="result">No request sent yet.</pre>
    </section>
  </div>
</div>
<script>
window.ADMIN_CSRF = <?php echo json_encode($csrfToken); ?>;
</script>
<script src="assets/js/content_manager.js?v=1"></script>
</body>
</html>
