<?php
declare(strict_types=1);

function portal_sso_verify_connection(string $url, string $path): array
{
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
        || isset($parts['user']) || isset($parts['fragment']) || isset($parts['query'])
        || str_contains($url, '\\')) {
        throw new DomainException('Bitte die HTTPS-Adresse des Produktionsportals ohne Parameter eingeben.');
    }

    $root = str_starts_with($path, '/') ? realpath($path) : false;
    $webroot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    if (!$root || empty($_SERVER['DOCUMENT_ROOT']) || !$webroot || $root === $webroot
        || str_starts_with($root, rtrim($webroot, '/') . '/')) {
        throw new DomainException('Bitte den absoluten, privaten Portalordner außerhalb des Webroots angeben.');
    }

    $config = ['portal_url' => $url, 'portal_path' => $root, 'accounts' => []];
    $pdo = portal_sso_database($config);
    // Check access to both tables and the write permission needed to redeem a grant.
    if (version_compare((string)$pdo->query('SELECT sqlite_version()')->fetchColumn(), '3.35', '<')) {
        throw new DomainException('Für SSO wird SQLite ab Version 3.35 benötigt.');
    }
    $pdo->query('SELECT id, username, active, stromplaner FROM users LIMIT 1');
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM grants WHERE 0');
    } finally {
        $pdo->rollBack();
    }
    return $config;
}

function portal_sso_people(array $config): array
{
    return portal_sso_database($config)->query(
        'SELECT id, username FROM users WHERE active = 1 AND stromplaner = 1 ORDER BY username'
    )->fetchAll(PDO::FETCH_ASSOC);
}

function portal_sso_web_user(array $config): int
{
    $connection = hash('sha256', $config['portal_url'] . "\0" . $config['portal_path']);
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

    $pdo = portal_sso_database($config);
    $stmt = $pdo->prepare("DELETE FROM grants WHERE code = ? AND app = 'stromplaner' AND challenge = ? AND expires > ? RETURNING user_id");
    $stmt->execute([hash('sha256', $code), hash('sha256', $pending[1]), time()]);
    $subject = $stmt->fetchColumn();
    $stmt->closeCursor();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND active = 1 AND stromplaner = 1');
    $stmt->execute([$subject]);
    $id = $stmt->fetchColumn();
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
