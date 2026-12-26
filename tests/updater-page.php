<?php
declare(strict_types=1);
// Exercise the real updater entry point with authentication/header test doubles and no database/network.
$fixture=sys_get_temp_dir().'/power-updater-'.bin2hex(random_bytes(6));
$private=$fixture.'/private';
mkdir($fixture.'/app/portal-updater',0700,true);mkdir($fixture.'/public',0700,true);
register_shutdown_function(static function()use($fixture,$private):void{
    foreach([$fixture,$private] as $dir)if(is_dir($dir)){
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file)$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($dir);
    }
});
foreach(['public/updater.php','app/updater.php','portal-version.json','app/helpers.php','app/suite-updater.php'] as $name)copy(__DIR__.'/../'.$name,$fixture.'/'.$name);
foreach(glob(__DIR__.'/../app/portal-updater/*') as $source)copy($source,$fixture.'/app/portal-updater/'.basename($source));
file_put_contents($fixture.'/app/auth.php',"<?php function require_login(): array {return ['role'=>'admin'];}");
file_put_contents($fixture.'/app/header.php',"<?php echo '<html><body>'; ");
file_put_contents($fixture.'/app/footer.php',"<?php echo '</body></html>'; ");
define('UPDATE_BACKUP_DIR',$private);
$_SERVER=['REQUEST_METHOD'=>'GET','SCRIPT_NAME'=>'/planner/updater.php','DOCUMENT_ROOT'=>$fixture.'/public'];
$_SESSION=['csrf_token'=>str_repeat('a',64)];
ob_start();require $fixture.'/public/updater.php';$html=ob_get_clean();
if(!str_contains($html,'data-suite-updater')||!str_contains($html,'Auf Updates prüfen')||!str_contains($html,'action="/planner/updater"'))throw new RuntimeException('Updater GET did not render with a valid form URL.');
if(app_url('projects')!=='/planner/projects'||app_base_path()!=='/planner')throw new RuntimeException('Subdirectory URL helpers failed before header loading.');
if(is_dir($private))throw new RuntimeException('Updater GET must not create backup storage.');
$_SERVER['SCRIPT_NAME']='/updater.php';
if(app_url('updater')!=='/updater')throw new RuntimeException('Root installation URL failed.');
$_SERVER['DOCUMENT_ROOT']='';
ob_start();require $fixture.'/public/updater.php';$error=ob_get_clean();
if(!str_contains($error,'data-suite-updater')||!str_contains($error,'Webroot konnte'))throw new RuntimeException('Unavailable backup directory must show an error instead of a blank page.');
echo "Updater entry point, early URL helpers and setup error checks passed.\n";
