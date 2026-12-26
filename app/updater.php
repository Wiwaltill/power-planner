<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/auth.php';
require_once __DIR__.'/helpers.php';
$user=require_login();
if(($user['role']??'')!=='admin'){http_response_code(403);exit('Zugriff verweigert');}
require_once __DIR__.'/suite-updater.php';
require_once __DIR__.'/portal-updater/controller.php';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$setupError='';try{$statePath=suite_update_directory();}catch(Throwable $failure){$setupError=$failure->getMessage();$statePath='';}
$updateState=PortalSuiteUpdater\run([
 'root'=>dirname(__DIR__),'webroot'=>dirname(__DIR__).'/public','state'=>$statePath,
 'name'=>'Stromplaner','repository'=>'Wiwaltill/power-planner','manifest'=>'portal-version.json',
 'allowed'=>['app/','public/','database/install.sql','.htaccess','portal-version.json','LICENSE','README.md'],
 'protected'=>['config/','uploads/','backups/','.portal-updater/'],
 'required'=>['public/assets/js/session-watch.js','app/AccountUi.php','app/portal-updater/brand.php','app/portal-pairing/Http.php','app/portal-pairing/Wizard.php','app/portal-pairing-adapter.php','public/assets/js/portal-pairing.js','public/portal-setup.php','app/portal-updater/cleanup.php','app/portal-updater/program-files.php','app/saml/AuthUi.php','app/saml/SamlSp.php','app/saml/vendor/autoload.php','app/saml/vendor/onelogin/php-saml/src/Saml2/Response.php','public/assets/js/suite-ui.js','public/assets/css/suite-ui.css','app/portal-session-access.php','app/portal-updater/footer.php','public/assets/js/updater-ui.js','public/index.php','app/auth.php','app/updater.php','public/updater.php','public/.htaccess','app/portal-updater/maintenance.php','app/portal-updater/engine.php','app/portal-updater/controller.php','app/portal-updater/view.php','app/portal-updater/ui.js','portal-version.json'],
 'url'=>app_url('updater'),'is_admin'=>true,'csrf_name'=>'csrf_token','csrf'=>$_SESSION['csrf_token']
]);
if($setupError)$updateState['error']=$setupError;
$pageTitle='Updates';$activePage='settings';require __DIR__.'/header.php';
?>
<main class="container py-4 flex-grow-1"><?php PortalSuiteUpdater\render($updateState); ?></main>
<script src="<?= e(app_asset_url('assets/js/updater-ui.js')) ?>" defer></script>
<?php require __DIR__.'/footer.php'; ?>
