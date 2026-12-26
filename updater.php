<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/inc/auth.php';
require_once __DIR__.'/inc/helpers.php';
$user=require_login();
if(($user['role']??'')!=='admin'){http_response_code(403);exit('Zugriff verweigert');}
require_once __DIR__.'/inc/suite-updater.php';
require_once __DIR__.'/inc/portal-updater/controller.php';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$setupError='';try{$statePath=suite_update_directory();}catch(Throwable $failure){$setupError=$failure->getMessage();$statePath='';}
$updateState=PortalSuiteUpdater\run([
 'root'=>__DIR__,'webroot'=>__DIR__,'state'=>$statePath,
 'name'=>'Stromplaner','repository'=>'Wiwaltill/power-planner','manifest'=>'portal-version.json',
 'allowed'=>['portal-setup.php','inc/', 'assets/', 'api/', 'lib/', '.htaccess', 'portal-version.json', 'LICENSE', 'README.md', 'public-project.php', 'project-import.php', 'login.php', 'project-duplicate.php', 'install.php', 'settings.php', 'projects.php', 'index.php', 'archive.php', 'portal-login.php', 'devices.php', 'profile-avatar.php', 'register.php', 'logout.php', 'project-export.php', 'plan-history.php', 'backup.php', 'device-trash.php', 'project.php', 'users.php', 'pdf-logo.php', 'profile.php', 'system-check.php', 'setup.php', 'updater.php', 'trash.php', 'export-excel.php', 'project-archive.php'],
 'protected'=>['config/','uploads/','backups/'],
 'required'=>['assets/js/session-watch.js','inc/AccountUi.php','inc/portal-updater/brand.php','inc/portal-pairing/Http.php','inc/portal-pairing/Wizard.php','inc/portal-pairing-adapter.php','assets/js/portal-pairing.js','portal-setup.php','inc/portal-updater/cleanup.php','inc/portal-updater/program-files.php','inc/saml/AuthUi.php','inc/saml/SamlSp.php','inc/saml/vendor/autoload.php','inc/saml/vendor/onelogin/php-saml/src/Saml2/Response.php','assets/js/suite-ui.js','assets/css/suite-ui.css','inc/portal-session-access.php','inc/portal-updater/footer.php','assets/js/updater-ui.js','index.php','inc/auth.php','updater.php','inc/portal-updater/maintenance.php','inc/portal-updater/engine.php','inc/portal-updater/controller.php','inc/portal-updater/view.php','inc/portal-updater/ui.js','portal-version.json'],
 'url'=>app_url('updater'),'is_admin'=>true,'csrf_name'=>'csrf_token','csrf'=>$_SESSION['csrf_token']
]);
if($setupError)$updateState['error']=$setupError;
$pageTitle='Updates';$activePage='settings';require __DIR__.'/inc/header.php';
?>
<main class="container py-4 flex-grow-1"><?php PortalSuiteUpdater\render($updateState); ?></main>
<script src="<?= e(app_asset_url('assets/js/updater-ui.js')) ?>" defer></script>
<?php require __DIR__.'/inc/footer.php'; ?>
