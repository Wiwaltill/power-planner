<?php
declare(strict_types=1);

function portal_services_identity(array $config, array $identity): ?array
{
    $subject = $identity['sub'] ?? null;
    $ticket = $identity['services_ticket'] ?? null;
    if (($identity['iss'] ?? null) !== $config['portal_url']
        || !is_string($subject) || !preg_match('/\A[a-z0-9._:-]{1,128}\z/i', $subject)
        || !is_string($ticket) || !preg_match('/\A([0-9]{1,12})\.([a-f0-9]{64})\z/', $ticket, $parts)) return null;
    $expiry = $identity['services_expires'] ?? $parts[1];
    if (!is_int($expiry) && !(is_string($expiry) && ctype_digit($expiry))) return null;
    $expires = min((int)$expiry, (int)$parts[1], time() + 28800);
    if ($expires <= time()) return null;
    return ['connection' => portal_sso_fingerprint($config), 'subject' => $subject,
        'ticket' => $ticket, 'expires' => $expires];
}

function portal_sso_authenticated_session(?array $config): ?array
{
    $session = $_SESSION['portal_service_menu'] ?? null;
    return is_array($session) && portal_sso_enabled($config) && ($session['expires'] ?? 0) > time()
        && ($session['connection'] ?? '') === portal_sso_fingerprint($config)
        && is_string($session['subject'] ?? null) && is_string($session['ticket'] ?? null) ? $session : null;
}

function portal_services_reply(array $config, array $reply): array
{
    if (($reply['issuer'] ?? null) !== $config['portal_url']
        || ($reply['client_id'] ?? null) !== $config['client_id'] || !is_array($reply['services'] ?? null)) {
        throw new UnexpectedValueException('Das Portal hat die Diensteliste nicht für diese Kopplung bestätigt.');
    }
    $links = [];
    foreach ($reply['services'] as $service) {
        if (!is_array($service) || !is_string($service['name'] ?? null) || !is_string($service['url'] ?? null)) continue;
        if (array_key_exists('launch_url', $service)) {
            $prefix=$config['portal_url'].(str_contains($config['portal_url'],'?')?'&':'?').'launch=';
            if (!is_string($service['launch_url']) || !preg_match('/\A'.preg_quote($prefix,'/').'(?:client|link|sso)%3A[a-zA-Z0-9_-]{1,128}\z/',$service['launch_url'])) continue;
            $service['url']=$service['launch_url'];
        }
        $url = $service['url'];
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || str_contains($url, '\\')) continue;
        $links[] = ['name' => $service['name'], 'url' => $url,
            'icon' => is_string($service['icon'] ?? null) ? $service['icon'] : 'globe'];
    }
    return $links;
}

function portal_sso_service_links(array $config): array
{
    $session = portal_sso_authenticated_session($config);
    if (!$session) return [];
    if (($session['refresh_after'] ?? 0) > time() && isset($session['status'])) return $session['links'] ?? [];
    $links = [];
    $status = 'ok';
    try {
        $links = portal_services_reply($config, portal_sso_request($config, 'services',
            ['sub' => $session['subject'], 'ticket' => $session['ticket']]));
    } catch (Throwable $exception) {
        $status = $exception->getCode() === 403 ? 'login' : 'unavailable';
    }
    $_SESSION['portal_service_menu'] = array_replace($session,
        ['links' => $links, 'status' => $status, 'refresh_after' => time() + 60]);
    return $links;
}

function portal_services_status(array $config): array
{
    $session = portal_sso_authenticated_session($config);
    if (!$session || ($session['status'] ?? '') === 'login') {
        return ['state' => 'login', 'message' => 'Bitte den Dienste-Zugang über das Produktionsportal erneuern.'];
    }
    if (($session['status'] ?? '') === 'unavailable') {
        return ['state' => 'unavailable', 'message' => 'Die Dienste konnten gerade nicht geladen werden. Bitte später erneut versuchen.'];
    }
    return ['state' => 'ok', 'message' => empty($session['links']) ? 'Für dieses Konto sind keine weiteren Dienste freigeschaltet.' : ''];
}

// Renew through the existing SSO flow; never extend or reuse an expired ticket.
function portal_services_should_refresh(array $config, array $user, string $method): bool
{
    if ($method !== 'GET' || !portal_sso_enabled($config)
        || ($_SESSION['portal_services_auto_after'] ?? 0) > time()) return false;
    $session = $_SESSION['portal_service_menu'] ?? null;
    $mapped = false;
    foreach (($config['accounts'] ?? []) as $account) {
        if ((int)($account['id'] ?? 0) === (int)$user['id']) $mapped = true;
    }
    $linked = !empty($user['portal_identity']) || $mapped
        || (is_array($session) && ($session['connection'] ?? '') === portal_sso_fingerprint($config));
    if (!$linked) return false;
    $active = portal_sso_authenticated_session($config);
    return !$active || ($active['status'] ?? '') === 'login';
}

function portal_services_return_url(string $url): string
{
    if (!str_starts_with($url, '/') || str_starts_with($url, '//')
        || preg_match('/[\\\\\x00-\x20\x7f]/', $url) || str_contains(rawurldecode($url), '\\')
        || str_starts_with(rawurldecode($url), '//')) return 'projects';
    return $url;
}

function portal_service_icon(string $icon): string
{
    // Same Bootstrap symbols as the Production Portal's service picker.
    return match ($icon) {
        'globe', 'website' => 'globe',
        'bolt' => 'lightning-charge-fill',
        'cloud', 'production-cloud' => 'cloud-fill',
        'users' => 'people-fill',
        'calendar' => 'calendar3-fill',
        'folder' => 'folder-fill',
        'film' => 'film',
        'music' => 'music-note-beamed',
        'lightbulb' => 'lightbulb-fill',
        'microphone' => 'mic-fill',
        'plug' => 'plug-fill',
        'server' => 'server',
        'toolbox' => 'tools',
        'tv' => 'tv-fill',
        'school' => 'building-fill',
        'exclamation-triangle' => 'exclamation-triangle-fill',
        'box' => 'box-seam-fill',
        'link' => 'link-45deg',
        default => 'globe',
    };
}
