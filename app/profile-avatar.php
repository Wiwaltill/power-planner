<?php
declare(strict_types=1);

function profile_avatar_valid_image(string $bytes, string $mime, int $maxBytes): bool
{
    if ($bytes === '' || strlen($bytes) > $maxBytes
        || !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
        return false;
    }
    $image = @getimagesizefromstring($bytes);
    return $image && ($image['mime'] ?? null) === $mime
        && $image[0] > 0 && $image[1] > 0 && $image[0] * $image[1] <= 40000000;
}

function profile_avatar_save(int $userId, array $upload): void
{
    $file = $upload['tmp_name'] ?? '';
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file)
        || !is_uploaded_file($file) || ($upload['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('Bitte ein Profilbild mit maximal 2 MB auswählen.');
    }
    $bytes = file_get_contents($file, false, null, 0, 2 * 1024 * 1024 + 1);
    $image = $bytes === false ? false : @getimagesizefromstring($bytes);
    $mime = $image['mime'] ?? '';
    if ($bytes === false || !profile_avatar_valid_image($bytes, $mime, 2 * 1024 * 1024)) {
        throw new RuntimeException('Bitte ein gültiges PNG-, JPG- oder WebP-Bild verwenden.');
    }
    $stmt = db()->prepare('INSERT INTO user_avatars (user_id, mime, image_data) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE mime = VALUES(mime), image_data = VALUES(image_data)');
    $stmt->execute([$userId, $mime, base64_encode($bytes)]);
}

function profile_avatar_url(array $user, ?array $portal): string
{
    if (portal_sso_authenticated_session($portal)) return app_url('profile-avatar');
    if ($user['portal_identity'] !== null) return '';

    $stmt = db()->prepare('SELECT 1 FROM user_avatars WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    return $stmt->fetchColumn() ? app_url('profile-avatar') : '';
}

function render_profile_avatar(array $user, string $url, bool $large = false): void
{
    preg_match('/^\X/u', trim($user['name']), $initial);
    ?>
    <span class="nav-profile-initial<?= $large ? ' profile-avatar-large' : '' ?>" aria-hidden="true" style="--avatar-hue:<?= (((int)$user['id'] * 137) + 29) % 360 ?>">
      <?= e(strtoupper($initial[0] ?? '?')) ?>
      <?php if ($url): ?><img src="<?= e($url) ?>" alt="" onerror="this.remove()"><?php endif; ?>
    </span>
    <?php
}
