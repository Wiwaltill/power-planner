<?php
declare(strict_types=1);

function portal_sso_verify_connection(string $url, string $key, string $callback): array
{
    if (!preg_match('/\A[0-9a-f]{64}\z/', $key)) {
        throw new DomainException('Bitte den Kopplungsschlüssel aus dem Produktionsportal eingeben.');
    }

    $config = ['portal_url' => $url, 'key' => $key, 'accounts' => []];
    if ((portal_sso_request($config, 'connection')['callback'] ?? null) !== $callback) {
        throw new DomainException('Die Rücksprungadresse im Produktionsportal stimmt nicht mit dem Stromplaner überein.');
    }
    return $config;
}

function portal_sso_people(array $config): array
{
    return portal_sso_request($config, 'accounts')['accounts'] ?? [];
}

function portal_sso_web_user(array $config): int
{
    $connection = hash('sha256', $config['portal_url'] . "\0" . $config['key']);
    if (!isset($_GET['code'], $_GET['state'])) {
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $_SESSION['portal_pending']['stromplaner'] = [$state, $verifier, time() + 600, $connection];
        $query = http_build_query(['app' => 'stromplaner', 'state' => $state, 'challenge' => hash('sha256', $verifier)]);
        header('Location: ' . $config['portal_url'] . '?' . $query, true, 303);
        exit;
    }

    $pending = $_SESSION['portal_pending']['stromplaner'] ?? null;
    unset($_SESSION['portal_pending']['stromplaner']);
    $state = $_GET['state'];
    $code = $_GET['code'];
    if (!$pending || ($pending[3] ?? null) !== $connection || $pending[2] <= time()
        || !is_string($state) || !hash_equals($pending[0], $state)
        || !is_string($code) || !preg_match('/\A[0-9a-f]{64}\z/', $code)) {
        throw new DomainException('Die Anmeldung ist abgelaufen. Bitte starte sie erneut.');
    }

    $grant = portal_sso_request($config, 'redeem', ['code' => $code, 'verifier' => $pending[1]]);
    $id = $grant['subject'] ?? null;
    $localId = $id ? ($config['accounts'][$id] ?? null) : null;
    if (!is_int($localId) || $localId < 1) {
        throw new DomainException('Für dieses Portal-Konto ist kein lokaler Stromplaner-Zugang freigegeben.');
    }
    return $localId;
}

function portal_sso_web_destination(): string
{
    $target = $_SESSION['portal_sso_return'] ?? null;
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/sso.php'), '/') . '/';
    if (!is_string($target) || !str_starts_with($target, $base) || str_starts_with($target, '//')
        || str_contains($target, '\\') || preg_match('/[\x00-\x20\x7f]/', $target)) {
        return 'projects';
    }
    return $target;
}
