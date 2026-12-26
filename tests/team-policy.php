<?php
declare(strict_types=1);
require __DIR__.'/../app/portal-users.php';
$c=['accounts'=>['42'=>['id'=>7,'email'=>'mapped@example.org']]];
foreach([[['id'=>7,'email'=>'mapped@example.org','portal_identity'=>null],true],[['id'=>7,'email'=>'changed@example.org','portal_identity'=>null],false],[['id'=>8,'email'=>'local@example.org','portal_identity'=>null],false],[['id'=>9,'email'=>'portal@example.org','portal_identity'=>'identity'],true]] as [$account,$expected])if(portal_team_connected($c,$account)!==$expected)throw new RuntimeException('Incorrect portal account classification.');
// Standalone accounts are rendered by the separate local-account query.
$source=file_get_contents(__DIR__.'/../public/users.php');
if(!str_contains($source,"$"."users = $"."portalConfig === null")||!str_contains($source,'foreach($users as $account)'))throw new RuntimeException('Standalone local list must remain available.');
echo "PASS portal account classification and standalone local list\n";
