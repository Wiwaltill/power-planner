<?php
declare(strict_types=1);

require_once __DIR__.'/../app/portal-updater/controller.php';
$fixture=sys_get_temp_dir().'/power-storage-'.bin2hex(random_bytes(6));
mkdir($fixture.'/public',0700,true);mkdir($fixture.'/app',0700,true);copy(__DIR__.'/../app/suite-updater.php',$fixture.'/app/suite-updater.php');require $fixture.'/app/suite-updater.php';copy(__DIR__.'/../portal-version.json',$fixture.'/portal-version.json');
$private=$fixture.'/private';
define('UPDATE_BACKUP_DIR',$private);
$_SERVER=['DOCUMENT_ROOT'=>$fixture.'/public','REQUEST_METHOD'=>'GET'];
$_SESSION=[];
if(suite_update_directory()!==$private||file_exists($private))throw new RuntimeException('Read-only lookup created storage.');
$config=['root'=>$fixture,'webroot'=>$fixture.'/public','state'=>$private,'repository'=>'Wiwaltill/power-planner','manifest'=>'portal-version.json','is_admin'=>true,'csrf_name'=>'csrf','csrf'=>'token'];
$state=PortalSuiteUpdater\run($config);
if(!$state['ready']||$state['error']!==''||file_exists($private))throw new RuntimeException('Updater GET created storage or failed.');
$release=PortalSuiteUpdater\update_release(static function(string $path):array {
    return $path==='releases/latest'?['tag_name'=>'v2.0.0','body'=>'Fixture']:['object'=>['type'=>'commit','sha'=>str_repeat('a',40)]];
});
if(file_exists($private)||($_SESSION['suite_update_release'][realpath($fixture)]['sha']??'')!==$release['sha'])throw new RuntimeException('Release check must use session storage.');
$state=PortalSuiteUpdater\run($config);
if(($state['release']['sha']??'')!==$release['sha']||file_exists($private))throw new RuntimeException('Release result must remain available without directory.');
$_SERVER['REQUEST_METHOD']='POST';$_POST=['csrf'=>'token','suite_action'=>'install','confirmed'=>'0'];
$state=PortalSuiteUpdater\run($config);
if($state['error']===''||file_exists($private))throw new RuntimeException('Unconfirmed install created storage.');
PortalSuiteUpdater\update_directory('update-work');
if(!is_dir($private.'/update-work'))throw new RuntimeException('Update work did not create storage.');
PortalSuiteUpdater\save_json('update-in-progress.json',['version'=>'fixture']);
if(!is_file($private.'/update-in-progress.json')||suite_update_directory()!==$private)throw new RuntimeException('Maintenance marker cannot be read.');
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());
rmdir($fixture);
echo "Updater lazy storage checks passed.\n";
