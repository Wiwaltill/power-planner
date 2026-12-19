<?php
require_once __DIR__ . '/../inc/portal-services.php';
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function portal_sso_enabled(?array $config): bool { return !empty($config['enabled']); }
function portal_sso_fingerprint(array $config): string { return $config['client_id'] . $config['key']; }
function portal_sso_request(array $config, string $action, array $data = []): array {
    global $reply, $failure, $calls;
    $calls++;
    check($action === 'services' && $data['sub'] === '1', 'Fetch must use authenticated identity');
    if ($failure) throw new DomainException('Portal unavailable', $failure);
    return $reply;
}
$config = ['portal_url'=>'https://portal.example.org','client_id'=>'power','key'=>'connection','enabled'=>true];
$expires = time()+3600;
$identity = ['iss'=>$config['portal_url'],'sub'=>'1','services_ticket'=>$expires.'.'.str_repeat('a',64),'services_expires'=>(string)$expires];
$session = portal_services_identity($config,$identity);
check($session !== null && $session['expires'] === $expires,'Numeric string expiry is accepted');
$withoutExpiry = $identity;unset($withoutExpiry['services_expires']);
check(portal_services_identity($config,$withoutExpiry)['expires'] === $expires,'Ticket expiry fallback');
check(portal_services_identity($config,array_replace($identity,['services_expires'=>time()-1])) === null,'Expired ticket rejected');
check(portal_services_identity($config,array_replace($identity,['iss'=>'https://other.example.org'])) === null,'Wrong issuer rejected');
check(portal_services_identity($config,array_replace($identity,['services_ticket'=>'invalid'])) === null,'Malformed ticket rejected');
$_SESSION = ['portal_service_menu'=>$session];
$reply = ['issuer'=>$config['portal_url'],'client_id'=>'power','services'=>[
    ['name'=>'Cloud','url'=>'https://cloud.example.org','icon'=>'cloud'],
    ['name'=>'Timer','url'=>'https://timer.example.org','icon'=>'calendar'],
    ['name'=>'Invalid','url'=>'javascript:alert(1)'], null,
    ['name'=>'Invalid','url'=>'https://user:password@example.org'],
]];
$calls=0;$failure=0;
check(count(portal_sso_service_links($config))===2,'All granted valid services appear');
check(count(portal_sso_service_links($config))===2 && $calls===1,'Cache avoids duplicate requests');
check(portal_services_status($config)['state']==='ok','Successful fetch status');
$_SESSION['portal_service_menu']['refresh_after']=0;$reply['services']=[];
check(portal_sso_service_links($config)===[],'Revoked services disappear after refresh');
check(portal_services_status($config)['state']==='ok','Empty authorized list is not a failure');
$_SESSION['portal_service_menu']['refresh_after']=0;$failure=503;
check(portal_sso_service_links($config)===[] && portal_services_status($config)['state']==='unavailable','Outage is visible');
$_SESSION['portal_service_menu']['refresh_after']=0;$failure=403;
portal_sso_service_links($config);
check(portal_services_status($config)['state']==='login','Rejected access prompts renewal');
$_SESSION['portal_service_menu']['expires']=time()-1;
check(portal_sso_service_links($config)===[] && portal_services_status($config)['state']==='login','Expired session prompts renewal');
$_SESSION=['portal_service_menu'=>$session];
$config['key']='changed';
check(portal_sso_service_links($config)===[],'Changed connection invalidates old services');
$reply['issuer']='https://other.example.org';
try {portal_services_reply($config,$reply);throw new RuntimeException('Wrong issuer accepted');}
catch (UnexpectedValueException $expected) {}
echo "Portal services tests passed\n";
