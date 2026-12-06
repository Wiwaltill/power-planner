<?php
function reserve_login_attempt(PDO $pdo, string $accountBucket): int {
    $now = time();
    $windowSeconds = 15 * 60;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $limits = [
        hash('sha256', 'ip:' . $ip) => 30,
        hash('sha256', 'account:' . $accountBucket) => 10,
    ];

    if (random_int(1, 100) === 1) {
        $cleanup = $pdo->prepare('DELETE FROM login_attempts WHERE expires_at <= ?');
        $cleanup->execute([$now]);
    }

    $insert = $pdo->prepare('INSERT IGNORE INTO login_attempts (bucket, attempts, expires_at) VALUES (?, 0, ?)');
    $read = $pdo->prepare('SELECT attempts, expires_at FROM login_attempts WHERE bucket = ? FOR UPDATE');
    $update = $pdo->prepare('UPDATE login_attempts SET attempts = ?, expires_at = ? WHERE bucket = ?');

    $pdo->beginTransaction();
    try {
        foreach ($limits as $bucket => $limit) {
            $insert->execute([$bucket, $now + $windowSeconds]);
            $read->execute([$bucket]);
            $row = $read->fetch();
            $expires = (int)$row['expires_at'];
            $attempts = (int)$row['attempts'];
            if ($expires <= $now) {
                $expires = $now + $windowSeconds;
                $attempts = 0;
            }
            if ($attempts >= $limit) {
                $pdo->rollBack();
                return $expires - $now;
            }
            $update->execute([$attempts + 1, $expires, $bucket]);
        }
        $pdo->commit();
        return 0;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
