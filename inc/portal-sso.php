<?php
declare(strict_types=1);

function portal_sso_request(array $config, string $action, array $data = []): array
{
    if (!portal_sso_supported()) {
        throw new DomainException('Für SSO werden PHP ab 8.2 und die Erweiterung cURL benötigt.');
    }
    $url = $config['portal_url'];
    $parts = parse_url($url);
    $host = $parts['host'] ?? '';
    if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
        || !preg_match('/\A[a-z0-9][a-z0-9.-]*\.[a-z][a-z0-9-]*\z/i', $host)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        || (($parts['port'] ?? 443) !== 443) || str_contains($url, '\\')) {
        throw new DomainException('Bitte die öffentliche HTTPS-Adresse des Produktionsportals ohne URL-Parameter eingeben.');
    }
    $addresses = dns_get_record($host, DNS_A | DNS_AAAA);
    $ips = array_values(array_filter(array_map(static fn(array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $addresses ?: [])));
    if (!$ips) throw new DomainException('Die Portal-Adresse konnte nicht aufgelöst werden.');
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
            || str_starts_with(strtolower($ip), '::ffff:')) {
            throw new DomainException('Die Portal-Adresse muss eine öffentliche IP-Adresse verwenden.');
        }
    }

    $body = '';
    $limit = match ($action) { 'avatar' => 7 * 1024 * 1024, 'accounts' => 1024 * 1024, default => 64 * 1024 };
    $resolve = array_map(static fn(string $ip): string => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $ips);
    $curl = curl_init($url . '?api=v1/' . $action);
    if ($curl === false || !curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['client_id' => $config['client_id']] + $data, '', '&', PHP_QUERY_RFC3986),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json', 'X-Portal-Key: ' . $config['key']],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROXY => '',
        CURLOPT_RESOLVE => [$host . ':443:' . implode(',', $resolve)],
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $limit): int {
            if (strlen($body) + strlen($chunk) > $limit) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ])) {
        throw new RuntimeException('Die sichere Portal-Verbindung konnte nicht initialisiert werden.');
    }
    $ok = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($ok && $action === 'exchange' && $status === 400) {
        throw new DomainException('Der Anmeldecode wurde abgelehnt. Bitte starte die Portalanmeldung erneut.');
    }
    if (!$ok || $status !== 200) {
        throw new DomainException('Das Produktionsportal hat die Anfrage nicht bestätigt. Bitte Portal-Adresse und Kopplungsschlüssel prüfen.');
    }
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) throw new RuntimeException('Ungültige Portal-Antwort.');
    return $decoded;
}

function portal_sso_supported(): bool
{
    return function_exists('curl_init') && defined('FILTER_FLAG_GLOBAL_RANGE');
}

function portal_sso_config(): ?array
{
    static $config = false;
    if ($config === false) {
        ensure_schema();
        $row = db()->query('SELECT config_json, branding_json, checked_at, confirmed_at FROM portal_connection WHERE id = 1')->fetch();
        $config = $row ? json_decode($row['config_json'], true) : null;
        if ($config !== null) {
            $config['stored_json'] = $row['config_json'];
            $config['branding'] = json_decode($row['branding_json'], true);
            $config['checked_at'] = (int)$row['checked_at'];
            $config['confirmed_at'] = (int)$row['confirmed_at'];
        }
    }
    return $config;
}

function portal_sso_enabled(?array $config): bool
{
    return !empty($config['enabled']) && request_uses_https() && portal_sso_supported();
}

function portal_sso_token(mixed $value): bool
{
    return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
}

function portal_sso_fingerprint(array $config): string
{
    return hash('sha256', $config['portal_url'] . "\0" . $config['client_id'] . "\0" . $config['key']);
}

function portal_sso_callback_url(): string
{
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base . '/portal-login';
}

function portal_sso_connection_branding(array $config, string $callback): array
{
    $reply = portal_sso_request($config, 'connection');
    if (($reply['version'] ?? null) !== 1 || ($reply['issuer'] ?? null) !== $config['portal_url']
        || ($reply['client_id'] ?? null) !== $config['client_id']) {
        throw new DomainException('Die Portal-URL oder Dienst-ID stimmt mit der Antwort des Portals nicht überein.');
    }
    if (($reply['redirect_uri'] ?? null) !== $callback) {
        throw new DomainException('Die Rücksprungadresse im Produktionsportal stimmt nicht mit der angezeigten Adresse überein.');
    }
    $brand = $reply['branding'] ?? [];
    $result = [];
    foreach (['primary_color', 'header_color'] as $key) {
        if (is_string($brand[$key] ?? null) && preg_match('/\A#[a-f0-9]{6}\z/i', $brand[$key])) {
            $result[$key] = strtolower($brand[$key]);
        }
    }
    if (is_string($brand['company_name'] ?? null) && preg_match('/\A[^\x00-\x1f\x7f]{0,120}\z/u', $brand['company_name'])) {
        $result['company_name'] = $brand['company_name'];
    }
    if (in_array($brand['theme'] ?? null, ['system', 'light', 'dark'], true)) $result['theme'] = $brand['theme'];

    $logo = $brand['logo_url'] ?? null;
    if (is_string($logo) && filter_var($logo, FILTER_VALIDATE_URL)) {
        $parts = parse_url($logo);
        $issuer = parse_url($config['portal_url']);
        if (($parts['scheme'] ?? null) === 'https' && strcasecmp($parts['host'] ?? '', $issuer['host']) === 0
            && ($parts['port'] ?? 443) === ($issuer['port'] ?? 443)
            && !isset($parts['user']) && !isset($parts['fragment']) && !str_contains($logo, '\\')) {
            $result['logo_url'] = $logo;
        }
    }
    return $result;
}

function portal_sso_confirm(array $config): array
{
    $brand = portal_sso_connection_branding($config, portal_sso_callback_url());
    $now = time();
    $save = db()->prepare('UPDATE portal_connection SET branding_json = ?, checked_at = ?, confirmed_at = ?
        WHERE id = 1 AND config_json = ? AND checked_at <= ?');
    $save->execute([json_encode($brand, JSON_THROW_ON_ERROR), $now, $now, $config['stored_json'], $now]);
    return $brand;
}

function portal_sso_uses_branding(?array $config): bool
{
    return portal_sso_enabled($config) && !empty($config['use_branding']);
}

function portal_sso_branding(?array $config): array
{
    if (!portal_sso_uses_branding($config)) return [];
    $brand = $config['branding'] ?? [];
    $now = time();
    if ($config['checked_at'] > $now - 300) return $brand;

    // Claim this refresh before contacting the portal, including when it is offline.
    $claim = db()->prepare('UPDATE portal_connection SET checked_at = ? WHERE id = 1 AND config_json = ? AND checked_at = ?');
    $claim->execute([$now, $config['stored_json'], $config['checked_at']]);
    if ($claim->rowCount() !== 1) return $brand;
    try {
        $brand = portal_sso_confirm($config);
    } catch (Throwable $exception) {
        error_log('Stromplaner: Portal-Design konnte nicht aktualisiert werden.');
    }
    return $brand;
}

function portal_sso_authenticated_session(?array $config): ?array
{
    $session = $_SESSION['portal_service_menu'] ?? null;
    return $session && portal_sso_enabled($config) && $session['expires'] > time()
        && $session['connection'] === portal_sso_fingerprint($config) ? $session : null;
}

function portal_sso_service_links(array $config): array
{
    $session = portal_sso_authenticated_session($config);
    if (!$session) return [];
    $now = time();
    if (($session['refresh_after'] ?? 0) > $now) return $session['links'];

    $links = [];
    try {
        $reply = portal_sso_request($config, 'services', ['sub' => $session['subject'], 'ticket' => $session['ticket']]);
        if (($reply['issuer'] ?? null) === $config['portal_url'] && ($reply['client_id'] ?? null) === $config['client_id']
            && is_array($reply['services'] ?? null)) {
            foreach ($reply['services'] as $service) {
                if (!is_string($service['name'] ?? null) || !is_string($service['url'] ?? null)) continue;
                $url = $service['url'];
                $parts = parse_url($url);
                if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https'
                    || isset($parts['user']) || str_contains($url, '\\')) continue;
                $links[] = ['name' => $service['name'], 'url' => $url, 'icon' => $service['icon'] ?? 'globe'];
            }
        }
    } catch (Throwable $exception) {
        // Keep the portal shortcut available without showing an unconfirmed service list.
    }
    $_SESSION['portal_service_menu']['links'] = $links;
    $_SESSION['portal_service_menu']['refresh_after'] = $now + 60;
    return $links;
}
