<?php
function suite_update_directory(): string {
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $appRoot = realpath(dirname(__DIR__));
    if ($documentRoot === false || $appRoot === false || empty($_SERVER['DOCUMENT_ROOT'])) {
        throw new RuntimeException('Der Webroot konnte für das Update-Backup nicht bestimmt werden.');
    }

    $configured = defined('UPDATE_BACKUP_DIR') ? UPDATE_BACKUP_DIR : '';
    $directory = $configured ?: $appRoot . '/.portal-updater';
    $parent = realpath(dirname($directory));
    $target = $parent === false ? '' : rtrim($parent, '/') . '/' . basename($directory);
    $publicRoot = realpath($appRoot . '/public');
    if ($publicRoot === false) throw new RuntimeException('Der öffentliche Anwendungsordner fehlt.');
    $insideWebroot = static fn(string $path): bool =>
        $path === $documentRoot || str_starts_with($path, rtrim($documentRoot, '/') . '/')
        || $path === $publicRoot || str_starts_with($path, $publicRoot . '/');

    if (!str_starts_with($directory, '/') || $target === '' || !str_starts_with($target,$appRoot.'/') || $insideWebroot($target) || is_link($directory)
        || in_array(basename($directory), ['.', '..'], true)) {
        throw new RuntimeException('UPDATE_BACKUP_DIR muss im privaten Projektordner außerhalb von public/ liegen. Vorhandene externe Sicherungen zuerst übernehmen.');
    }
    if (!file_exists($directory)) {
        if (!is_writable($parent)) throw new RuntimeException('Der private Backup-Ordner kann hier nicht angelegt werden. Bitte UPDATE_BACKUP_DIR in config/config.php setzen.');
        return $target;
    }
    $resolved = realpath($directory);
    if ($resolved !== $target || !is_writable($resolved)) {
        throw new RuntimeException('Der private Backup-Ordner ist nicht beschreibbar oder liegt am falschen Ort.');
    }
    return $resolved;
}
