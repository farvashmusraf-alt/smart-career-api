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
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#111b35">
    <title>Admin Dashboard · Smart Career System</title>
    <link rel="stylesheet" href="assets/css/admin.css?v=1">
</head>
<body class="admin-body">
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-mark">SC</div>
            <div class="brand-copy"><strong>Smart Career</strong><span>ADMIN CONSOLE</span></div>
            <button class="sidebar-close" id="sidebarClose" aria-label="Close menu">×</button>
        </div>
        <div class="sidebar-label">WORKSPACE</div>
        <nav class="side-nav" aria-label="Main navigation">
            <button class="nav-item active" data-view="dashboard"><span class="nav-icon">▦</span><span>Overview</span></button>
            <button class="nav-item" data-view="careers"><span class="nav-icon">◇</span><span>Career roles</span></button>
            <button class="nav-item" data-view="skills"><span class="nav-icon">✳</span><span>Skills</span></button>
            <button class="nav-item" data-view="assessments"><span class="nav-icon">▤</span><span>Assessments</span></button>
            <button class="nav-item" data-view="questions"><span class="nav-icon">☷</span><span>Question bank</span></button>
            <button class="nav-item" data-view="students"><span class="nav-icon">♙</span><span>Students</span></button>
            <button class="nav-item" data-view="resources"><span class="nav-icon">▧</span><span>Learning resources</span></button>
            <a class="nav-item" href="content_manager.php" style="text-decoration:none"><span class="nav-icon">✎</span><span>Learning & Question Studio</span></a>
            <button class="nav-item" data-view="reports"><span class="nav-icon">▥</span><span>Reports & analytics</span></button>
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-help">
                <div class="help-symbol">?</div>
                <div><strong>Need a quick tip?</strong><span>Manage your workspace with care.</span></div>
            </div>
            <div class="sidebar-user">
                <div class="avatar"><?php echo htmlspecialchars(strtoupper(substr($adminName, 0, 1)), ENT_QUOTES, "UTF-8"); ?></div>
                <div class="user-meta"><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><span>Administrator</span></div>
                <button class="logout-icon" id="logoutButton" title="Sign out" aria-label="Sign out">↗</button>
            </div>
        </div>
    </aside>
    <div class="sidebar-scrim" id="sidebarScrim"></div>

    <main class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button class="mobile-menu" id="mobileMenu" aria-label="Open menu">☰</button>
                <div class="breadcrumb"><span>Workspace</span><b>/</b><strong id="breadcrumbTitle">Overview</strong></div>
            </div>
            <div class="topbar-right">
                <div class="system-status"><span></span> System workspace</div>
                <div class="topbar-divider"></div>
                <div class="topbar-profile">
                    <div class="avatar small"><?php echo htmlspecialchars(strtoupper(substr($adminName, 0, 1)), ENT_QUOTES, "UTF-8"); ?></div>
                    <div><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><span>Admin</span></div>
                </div>
            </div>
        </header>
        <section class="page-wrap">
            <div id="pageContent" aria-live="polite">
                <div class="page-loading"><span class="spinner dark"></span> Preparing your workspace…</div>
            </div>
        </section>
        <footer class="main-footer"><span>Smart Career System</span><span>Admin workspace <b>·</b> Built for better career outcomes</span></footer>
    </main>
</div>
<div id="modalRoot"></div>
<div id="toastRoot" class="toast-root" aria-live="polite"></div>
<script>
window.ADMIN_CSRF = <?php echo json_encode($csrfToken); ?>;
window.ADMIN_USERNAME = <?php echo json_encode($adminName); ?>;
</script>
<script src="assets/js/admin.js?v=1"></script>
</body>
</html>
