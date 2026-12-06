<?php
declare(strict_types=1);

function portal_local_user(array $config, array $identity): int
{
    $subject = $identity['sub'] ?? null;
    if (($identity['iss'] ?? null) !== $config['portal_url'] || !is_string($subject)
        || !preg_match('/\A[a-z0-9._:-]{1,128}\z/i', $subject)) {
        throw new DomainException('Die Portalidentität konnte nicht bestätigt werden.');
    }

    $pdo = db();
    $mapped = $config['accounts'][$subject] ?? null;
    if ($mapped) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND email = ? AND active = 1 AND portal_identity IS NULL');
        $stmt->execute([$mapped['id'], $mapped['email']]);
        $id = $stmt->fetchColumn();
        if ($id === false) throw new DomainException('Das bisher zugeordnete Stromplaner-Konto ist nicht aktiv oder wurde geändert.');
        return (int)$id;
    }

    $identityKey = hash('sha256', $config['portal_url'] . "\0" . $subject);
    $name = $identity['name'] ?? '';
    if (!is_string($name) || !preg_match('/\A[^\x00-\x1f\x7f]+\z/u', $name)) $name = '';
    $name = trim($name);
    if ($name !== '') {
        preg_match('/\A.{1,120}/us', $name, $match);
        $name = $match[0];
    }

    // The unique identity keeps simultaneous imports and sign-ins on the same local account.
    $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, active, portal_identity)
        VALUES (?, ?, '!', 'user', 1, ?)
        ON DUPLICATE KEY UPDATE name = IF(portal_identity = VALUES(portal_identity) AND ? <> '', VALUES(name), name)");
    $stmt->execute([$name ?: 'Portal-Konto ' . $subject, bin2hex(random_bytes(16)) . '@sso.invalid', $identityKey, $name]);
    $stmt = $pdo->prepare('SELECT id FROM users WHERE portal_identity = ? AND active = 1');
    $stmt->execute([$identityKey]);
    $id = $stmt->fetchColumn();
    if ($id === false) throw new DomainException('Das Stromplaner-Konto konnte nicht aktiviert werden.');
    return (int)$id;
}

function sync_portal_users(array $config): void
{
    $reply = portal_sso_request($config, 'accounts');
    if (($reply['issuer'] ?? null) !== $config['portal_url'] || ($reply['client_id'] ?? null) !== $config['client_id']
        || !is_array($reply['accounts'] ?? null)) {
        throw new DomainException('Die Kontoliste des Produktionsportals konnte nicht bestätigt werden.');
    }
    foreach ($reply['accounts'] as $account) {
        if (!is_array($account)) continue;
        $subject = $account['sub'] ?? null;
        if (!is_string($subject) || isset($config['accounts'][$subject])) continue;
        portal_local_user($config, ['iss' => $reply['issuer']] + $account);
    }
}
