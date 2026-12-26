<?php
declare(strict_types=1);
// Exercise the real login controller with minimal dependencies and no instance database.
$root=sys_get_temp_dir().'/power-logout-'.bin2hex(random_bytes(8));
mkdir($root.'/app/saml',0700,true);mkdir($root.'/public',0700,true);
copy(__DIR__.'/../public/login.php',$root.'/public/login.php');
copy(__DIR__.'/../app/saml/AuthUi.php',$root.'/app/saml/AuthUi.php');
file_put_contents($root.'/app/auth.php','<?php function current_user(){return null;}');
file_put_contents($root.'/app/helpers.php','<?php function e($s){return htmlspecialchars($s,ENT_QUOTES,"UTF-8");} function app_url($s){return "/".$s;}');
file_put_contents($root.'/app/portal-sso.php','<?php function portal_sso_config(){return ["enabled"=>true,"portal_url"=>"https://portal.example.org/index.php?tenant=example"];}');
foreach(['login-rate-limit.php','header.php','footer.php'] as $name)file_put_contents($root.'/app/'.$name,'<?php');
ob_start();
register_shutdown_function(static function()use($root):void{
    $html=(string)ob_get_clean();
    $ok=str_contains($html,'Erneut anmelden')&&str_contains($html,'Überall abmelden')&&str_contains($html,'tenant=example&amp;page=logout')&&!str_contains($html,'name="password"');
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $p)$p->isDir()?rmdir($p->getPathname()):unlink($p->getPathname());rmdir($root);
    if(!$ok){fwrite(STDERR,"Signed-out SSO login page did not preserve the two actions.\n");exit(1);}
    echo "PASS signed-out Stromplaner page, explicit login, central logout link and local login lock\n";
});
$_SERVER['REQUEST_METHOD']='GET';$_SESSION=['portal_signed_out'=>true];
require $root.'/public/login.php';
