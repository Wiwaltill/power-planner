<?php
/** Same-origin image source for PDF export; never accepts a caller-supplied URL. */
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/branding.php';
require_once __DIR__ . '/../app/portal-sso.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {http_response_code(405);exit;}
$token = (string)($_GET['token'] ?? '');
if ($token !== '') {
    $project = public_project_by_token($token);
    if (!$project || (public_project_requires_password($project)
        && ($_SESSION['public_project_ok_' . $token] ?? null) !== $project['public_share_password_hash'])) {http_response_code(404);exit;}
} else {
    $user = current_user();
    if (!$user || !user_project((int)($_GET['id'] ?? 0), (int)$user['id'])) {http_response_code(404);exit;}
}
session_write_close();
$config = portal_sso_config();
$overrides = portal_sso_uses_branding($config) ? portal_brand_overrides() : null;
if (!$overrides || $overrides['logo_source'] === 'stromplaner') {
    header('Content-Type: image/svg+xml');readfile(__DIR__ . '/assets/stromplaner.svg');exit;
}
try {
    $brand = portal_sso_branding($config);
    $url = $brand['logo_url'] ?? '';
    $parts = parse_url($url); $issuer = parse_url($config['portal_url']);
    $host = $parts['host'] ?? '';
    if (($parts['scheme'] ?? '') !== 'https' || strcasecmp($host, $issuer['host'] ?? '') !== 0
        || ($parts['port'] ?? 443) !== 443 || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
        || str_contains($url, '\\') || !portal_sso_supported()) throw new RuntimeException('Invalid logo source');
    $records = dns_get_record($host, DNS_A | DNS_AAAA);
    $ips = array_values(array_filter(array_map(fn($record) => $record['ip'] ?? $record['ipv6'] ?? null, $records ?: [])));
    if (!$ips) throw new RuntimeException('No public address');
    foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) || str_starts_with(strtolower($ip), '::ffff:')) throw new RuntimeException('Non-public address');
    $addresses = array_map(fn($ip) => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $ips);
    $bytes = ''; $curl = curl_init($url);
    if ($curl === false) throw new RuntimeException('Logo unavailable');
    try {
        curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,
            CURLOPT_RESOLVE=>[$host . ':443:' . implode(',', $addresses)],
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk) use (&$bytes): int {if(strlen($bytes)+strlen($chunk)>5*1024*1024)return 0;$bytes.=$chunk;return strlen($chunk);}]);
        $ok = curl_exec($curl); $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    } finally {curl_close($curl);}
    $image = @getimagesizefromstring($bytes);
    if ($ok === false || $code !== 200 || !$image || !in_array($image['mime'] ?? '', ['image/png','image/jpeg','image/webp'],true)
        || $image[0]*$image[1]>40000000) throw new RuntimeException('Invalid logo image');
    header('Content-Type: ' . $image['mime']);echo $bytes;
} catch (Throwable $exception) {http_response_code(404);}
