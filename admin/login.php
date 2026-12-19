<?php
require_once __DIR__ . "/includes/session.php";
if (!empty($_SESSION["admin_token"])) {
    header("Location: index.php");
    exit;
}
$expired = isset($_GET["expired"]);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Sign In · Smart Career System</title>
    <link rel="stylesheet" href="assets/css/admin.css?v=1">
</head>
<body class="login-page">
    <main class="login-layout">
        <section class="login-showcase">
            <div class="showcase-brand">
                <div class="brand-mark">SC</div>
                <span>Smart Career <strong>System</strong></span>
            </div>
            <div class="showcase-copy">
                <span class="eyebrow light">ADMINISTRATION PORTAL</span>
                <h1>Shape better<br><em>career journeys.</em></h1>
                <p>Manage career paths, assessments, learning resources and student progress from one focused workspace.</p>
                <div class="showcase-points">
                    <div><span class="point-icon">✓</span><span>One place to manage the complete platform</span></div>
                    <div><span class="point-icon">✓</span><span>Live student and assessment insights</span></div>
                    <div><span class="point-icon">✓</span><span>Secure administrator access</span></div>
                </div>
            </div>
            <div class="showcase-footer">SMART CAREER SYSTEM <span>·</span> ADMIN CONSOLE</div>
            <div class="orb orb-one"></div><div class="orb orb-two"></div>
        </section>

        <section class="login-panel">
            <div class="login-panel-inner">
                <div class="mobile-brand">
                    <div class="brand-mark">SC</div>
                    <span>Smart Career <strong>System</strong></span>
                </div>
                <div class="login-heading">
                    <span class="eyebrow">WELCOME BACK</span>
                    <h2>Sign in to your<br>workspace</h2>
                    <p>Enter your administrator credentials to continue.</p>
                </div>
                <?php if ($expired): ?>
                    <div class="login-alert">Your admin session has expired. Please sign in again.</div>
                <?php endif; ?>
                <div id="loginError" class="login-alert hidden" role="alert"></div>
                <form id="loginForm" class="login-form" autocomplete="on">
                    <label for="username">Username</label>
                    <div class="input-wrap">
                        <span class="field-icon">♙</span>
                        <input id="username" name="username" type="text" placeholder="Enter your username" autocomplete="username" required>
                    </div>
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <span class="field-icon">⌑</span>
                        <input id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>
                        <button class="password-toggle" type="button" id="togglePassword" aria-label="Show password">Show</button>
                    </div>
                    <button class="btn btn-primary login-submit" id="loginButton" type="submit">
                        <span>Sign in</span><span class="button-arrow">→</span>
                    </button>
                </form>
                <div class="login-security"><span class="security-dot"></span> Protected administrator session</div>
                <div class="login-copyright">© <?php echo date("Y"); ?> Smart Career System. All rights reserved.</div>
            </div>
        </section>
    </main>
    <script>
    (function () {
        const form = document.getElementById("loginForm");
        const errorBox = document.getElementById("loginError");
        const button = document.getElementById("loginButton");
        const password = document.getElementById("password");

        document.getElementById("togglePassword").addEventListener("click", function () {
            const visible = password.type === "text";
            password.type = visible ? "password" : "text";
            this.textContent = visible ? "Show" : "Hide";
        });

        form.addEventListener("submit", async function (event) {
            event.preventDefault();
            errorBox.classList.add("hidden");
            button.disabled = true;
            button.innerHTML = '<span class="spinner"></span><span>Signing in…</span>';

            const payload = {
                username: document.getElementById("username").value.trim(),
                password: password.value
            };

            try {
                const response = await fetch("api_proxy.php?endpoint=login.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    credentials: "same-origin",
                    body: JSON.stringify(payload)
                });
                const data = await response.json();
                if (!response.ok || !data.status) {
                    throw new Error(data.message || "Unable to sign in. Check your credentials.");
                }
                window.location.href = "index.php";
            } catch (error) {
                errorBox.textContent = error.message || "Something went wrong. Please try again.";
                errorBox.classList.remove("hidden");
                button.disabled = false;
                button.innerHTML = '<span>Sign in</span><span class="button-arrow">→</span>';
            }
        });
    })();
    </script>
</body>
</html>
