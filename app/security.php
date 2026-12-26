<?php
require_once __DIR__.'/portal-updater/maintenance.php';
if(is_file(dirname(__DIR__).'/config/config.php')) {
 require_once dirname(__DIR__).'/config/config.php'; require_once __DIR__.'/suite-updater.php';
 if(defined('UPDATE_BACKUP_DIR'))PortalSuiteUpdater\maintenance(UPDATE_BACKUP_DIR,in_array(basename($_SERVER['SCRIPT_NAME']??''),['updater.php','login.php','logout.php','portal-login.php'],true),'updater');
 try { $suiteState=suite_update_directory(); } catch(Throwable $ignored) { $suiteState=''; }
 if($suiteState!=='') PortalSuiteUpdater\maintenance($suiteState,in_array(basename($_SERVER['SCRIPT_NAME']??''),['updater.php','login.php','logout.php','portal-login.php'],true), 'updater');
if(PHP_SAPI!=='cli' && is_file(__DIR__.'/portal-updater'.'/cleanup.php') && is_file(__DIR__.'/portal-updater'.'/program-files.php'))try{
    require_once __DIR__.'/portal-updater'.'/cleanup.php';
    \PortalSuiteMaintenance\Cleanup::register(['root'=>dirname(__DIR__),'webroot'=>dirname(__DIR__).'/public','state'=>$suiteState,'protected_roots'=>[]]);
}catch(\Throwable $ignored){}

}

function request_uses_https(): bool {
    return !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
}

function start_app_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'use_trans_sid' => 0,
        'cookie_secure' => request_uses_https(),
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ])) {
        http_response_code(500);
        exit('Sitzung konnte nicht gestartet werden.');
    }
}

function csrf_token(): string {
    return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf_request(bool $json = false): void {
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) return;

    $expected = $_SESSION['csrf_token'] ?? null;
    $submitted = $json ? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) : ($_POST['csrf_token'] ?? null);
    if (is_string($expected) && is_string($submitted) && hash_equals($expected, $submitted)) return;

    http_response_code(403);
    $message = 'Sicherheitsprüfung fehlgeschlagen. Bitte die Seite neu laden und erneut versuchen.';
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $message]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}
