<?php
declare(strict_types=1);
require __DIR__.'/../app/suite-updater.php';
$root=realpath(__DIR__.'/..');$_SERVER['DOCUMENT_ROOT']=$root.'/public';
$expected=dirname($root).'/stromplaner-backups-'.substr(hash('sha256',$root),0,12);
if(suite_update_directory()!==$expected||str_starts_with($expected,$root.'/'))throw new RuntimeException('Default update storage must remain outside the project and public root.');
echo "PASS default updater backup path outside both roots\n";
