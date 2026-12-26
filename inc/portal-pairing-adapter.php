<?php
declare(strict_types=1);
require_once __DIR__.'/portal-pairing/Wizard.php';

$pairBase=substr(portal_sso_callback_url(),0,-strlen('/portal-login'));
$pairOld=portal_sso_config();
PortalSuitePairing\Wizard::handle([
 'admin'=>($user['role']??'')==='admin','actor'=>(string)$user['id'], 'csrf'=>csrf_token(),'csrf_name'=>'csrf_token',
 'application'=>'power-planner','name'=>'Stromplaner','start'=>$pairBase.'/','callback'=>portal_sso_callback_url(),
 'return'=>'settings#sso','return_absolute'=>$pairBase.'/settings','team'=>'users','script'=>'assets/js/portal-pairing.js',
 'current'=>$pairOld?['issuer'=>$pairOld['portal_url'],'client_id'=>$pairOld['client_id'],'key'=>$pairOld['key']]:null,
 'save'=>static function(array $c):void{save_portal_sso_settings(null,['portal_url'=>$c['issuer'],'client_id'=>$c['client_id'],'portal_key'=>$c['key'],'portal_branding'=>'1']);}
]);
