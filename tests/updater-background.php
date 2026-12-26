<?php
declare(strict_types=1);
$fixture=sys_get_temp_dir().'/power-background-'.bin2hex(random_bytes(8));
$project=$fixture.'/project';mkdir($project.'/app',0700,true);mkdir($project.'/public',0700,true);
copy(__DIR__.'/../app/suite-updater.php',$project.'/app/suite-updater.php');
register_shutdown_function(static function()use($fixture):void{
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());rmdir($fixture);
});
require $project.'/app/suite-updater.php';require __DIR__.'/../app/portal-updater/cleanup.php';
$_SERVER=['DOCUMENT_ROOT'=>$project.'/public','REQUEST_METHOD'=>'GET'];
$state=suite_update_directory();
if($state!==$project.'/.portal-updater'||file_exists($state))throw new RuntimeException('Lookup created storage or selected an external directory.');
// Exercise the background path, not just the updater controller. A missing upload inventory must not change its storage location.
PortalSuiteMaintenance\Cleanup::tick(['root'=>$project,'webroot'=>$project.'/public','state'=>$state]);
if(!is_dir($state.'/cleanup')||file_exists($fixture.'/stromplaner-backups-'.substr(hash('sha256',$project),0,12)))throw new RuntimeException('Background cleanup created the old external backup folder.');
$_SERVER['DOCUMENT_ROOT']=$project;
try{suite_update_directory();throw new LogicException('A public project root must not permit private updater storage.');}catch(RuntimeException){}
echo "PASS background cleanup uses private project storage and rejects exposed roots\n";
