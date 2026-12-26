<?php
declare(strict_types=1);
require __DIR__.'/../app/suite-updater.php';
$root=realpath(__DIR__.'/..');$_SERVER['DOCUMENT_ROOT']=$root.'/public';
$expected=$root.'/.portal-updater';
if(suite_update_directory()!==$expected||str_starts_with($expected,$root.'/public/'))throw new RuntimeException('Default update storage must remain inside the private project root and outside public/.');
echo "PASS default updater backup path in the private project directory\n";
