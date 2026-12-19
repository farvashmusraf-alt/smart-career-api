<?php
// Shared secure session configuration for the Smart Career System admin panel.
if (session_status() !== PHP_SESSION_ACTIVE) {
    $scriptPath = $_SERVER["SCRIPT_NAME"] ?? "/admin/index.php";
    $basePath = dirname(dirname($scriptPath));
    $cookiePath = ($basePath === "/" || $basePath === "." || $basePath === "\\")
        ? "/"
        : rtrim(str_replace("\\", "/", $basePath), "/") . "/";

    $isSecure = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";

    session_name("smart_career_admin");
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => $cookiePath,
        "secure" => $isSecure,
        "httponly" => true,
        "samesite" => "Strict"
    ]);
    session_start();
}
?>
