<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function portal_sso_config(): ?array
{
    static $config = false;
    if ($config === false) {
        $saved = json_decode(setting_get('portal_sso_connection'), true);
        $config = is_array($saved) && isset($saved['portal_url'], $saved['key'], $saved['accounts'])
            ? $saved : null;
    }
    return $config;
}

function portal_sso_requested(): bool
{
    return setting_get('portal_sso_enabled') === '1';
}

function portal_sso_supported(): bool
{
    return function_exists('curl_init') && defined('FILTER_FLAG_GLOBAL_RANGE');
}

function portal_sso_available(): bool
{
    return request_uses_https() && portal_sso_supported() && portal_sso_config() !== null;
}

function portal_sso_enabled(): bool
{
    return portal_sso_requested() && portal_sso_available() && !empty(portal_sso_config()['accounts']);
}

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
    $limit = $action === 'logo' ? 7 * 1024 * 1024 : 512 * 1024;
    $resolve = array_map(static fn(string $ip): string => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $ips);
    $curl = curl_init($url . '?integration=' . rawurlencode($action));
    if ($curl === false || !curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode((object)$data, JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Portal-Key: ' . $config['key']],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROXY => '',
        CURLOPT_RESOLVE => [$host . ':443:' . implode(',', $resolve)],
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 6,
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
    if (!$ok || $status !== 200) {
        throw new DomainException('Das Produktionsportal hat die Anfrage nicht bestätigt. Bitte Portal-Adresse und Kopplungsschlüssel prüfen.');
    }
    $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) throw new RuntimeException('Ungültige Portal-Antwort.');
    return $decoded;
}

function portal_branding(): ?array
{
    if (!portal_sso_enabled()) return null;

    try {
        $config = portal_sso_config();
        $connection = hash('sha256', $config['portal_url'] . "\0" . $config['key']);
        $cached = $_SESSION['portal_branding'] ?? null;
        if (($cached['connection'] ?? null) === $connection && $cached['expires'] > time()) {
            return $cached['design'];
        }
        $design = portal_sso_request($config, 'design');
        foreach (['primary_color', 'header_color'] as $key) {
            if (!is_string($design[$key] ?? null) || !preg_match('/\A#[0-9a-f]{6}\z/i', $design[$key])) {
                return null;
            }
        }
        $result = [
            'primary_color' => $design['primary_color'],
            'header_color' => $design['header_color'],
            'has_logo' => ($design['has_logo'] ?? null) === true,
            'primary_ink' => portal_brand_ink($design['primary_color']),
            'header_ink' => portal_brand_ink($design['header_color']),
        ];
        $_SESSION['portal_branding'] = ['connection' => $connection, 'expires' => time() + 60, 'design' => $result];
        return $result;
    } catch (Throwable $exception) {
        error_log('Stromplaner Portal-Design: ' . get_class($exception));
        return null;
    }
}

function portal_brand_ink(string $color): string
{
    [$r, $g, $b] = array_map(static function (string $hex): float {
        $channel = hexdec($hex) / 255;
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }, str_split(substr($color, 1), 2));
    return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) >= 4.5 ? '#ffffff' : '#111111';
}
