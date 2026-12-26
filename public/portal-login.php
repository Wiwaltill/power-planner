<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__.'/../app/saml/SamlSp.php';
PortalSuiteSaml\SamlSp::bridge();
define('PORTAL_SAML_CALLBACK',true);
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/portal-sso.php';
require_once __DIR__ . '/../app/portal-users.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
if($_SERVER['REQUEST_METHOD']==='GET')unset($_SESSION['portal_signed_out']);
$existingUser = current_user();
$serviceRefresh = $existingUser && isset($_GET['refresh_services']);
if ($existingUser && !$serviceRefresh && $_SERVER['REQUEST_METHOD']==='GET') {
    header('Location: projects', true, 303);
    exit;
}
$config = portal_sso_config();
if (!portal_sso_enabled($config)) {
    if(!empty($config['enabled']))$_SESSION['portal_login_error']='Die Portalverbindung benötigt HTTPS und die erforderlichen PHP-Erweiterungen.';
    header('Location: login?local=1', true, 303);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        $reply=portal_sso_request($config,'connection');
        if(($reply['issuer']??null)!==$config['portal_url'] || ($reply['client_id']??null)!==$config['client_id'])throw new DomainException('Die Kopplung wurde nicht bestätigt.');
        $return=$serviceRefresh ? portal_services_return_url($_SESSION['portal_services_return_to']??'/projects') : ($_SESSION['portal_return_to']??'projects');
        unset($_SESSION['portal_services_return_to'],$_SESSION['portal_return_to']);
        header('Location: '.PortalSuiteSaml\SamlSp::begin($config['portal_url'],portal_sso_callback_url(),$reply['saml']??[],portal_sso_fingerprint($config),$return,['user_id'=>$serviceRefresh?(int)$existingUser['id']:null]),true,303); exit;
    }
    $claim=PortalSuiteSaml\SamlSp::consume(portal_sso_fingerprint($config));
    $pending=$claim['context']??[];$serviceRefresh=!empty($pending['user_id']);
    $pending['return_to']=PortalSuiteSaml\SamlSp::returnTarget($claim['return_to'],'projects');
    $identity=PortalSuiteSaml\SamlSp::identity($claim,portal_sso_request($config,'saml-session',['code'=>$claim['code'],'sub'=>$claim['sub']]),$config['portal_url']);
    $localId = portal_local_user($config, $identity);
    if (!empty($pending['user_id']) && (!$existingUser || (int)$existingUser['id'] !== (int)$pending['user_id'] || $localId !== (int)$pending['user_id'])) {
        throw new DomainException('Bitte den Dienste-Zugang mit demselben Portalkonto erneuern.');
    }
    login_user($localId);
    $_SESSION['portal_auth'] = ['connection'=>portal_sso_fingerprint($config), 'sub'=>$identity['sub'],'username'=>is_string($identity['username']??null)?mb_substr($identity['username'],0,128):'','email'=>is_string($identity['email']??null)?mb_substr($identity['email'],0,254):''];
    $_SESSION['portal_services_auto_after'] = time() + 600;
    $services = portal_services_identity($config, $identity);
    if ($services !== null) $_SESSION['portal_service_menu'] = $services;
    header('Location: ' . ($pending['return_to'] ?? 'projects'), true, 303);
    exit;
} catch (DomainException $exception) {
    $_SESSION['portal_login_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    error_log('Stromplaner: Portalanmeldung fehlgeschlagen.');
    $_SESSION['portal_login_error'] = 'Die Portalanmeldung ist derzeit nicht verfügbar.';
}
header('Location: ' . ($serviceRefresh ? ($pending['return_to'] ?? 'projects') : 'login?local=1'), true, 303);
