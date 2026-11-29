<?php
// In-app updater: checks GitHub for a newer version and installs it over the current files.
// config.php and the database in data/ are never touched. Every update makes a backup zip first.
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const UPDATE_MAX_BYTES = 20 * 1024 * 1024;   // refuse downloads bigger than this
const UPDATE_CHECK_TTL = 3600;               // cache the "latest version" answer for an hour

function app_root(): string
{
    return dirname(__DIR__);
}

/** "MichelleFindlay/tig-doorbell" from APP_REPO_URL. */
function update_repo(): string
{
    return trim((string) parse_url(APP_REPO_URL, PHP_URL_PATH), '/');
}

function update_branch(): string
{
    $branch = (string) (config('update_branch') ?: 'main');
    return preg_match('/^[A-Za-z0-9._\/-]{1,100}$/', $branch) ? $branch : 'main';
}

function update_dir(string $sub = ''): string
{
    $dir = app_root() . '/data' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }
    return $dir;
}

/** Problems that stop the updater working on this server ([] if none). */
function update_requirements(): array
{
    $problems = [];
    if (!class_exists('ZipArchive')) {
        $problems[] = "The PHP 'zip' extension is not enabled. Turn it on in your hosting control panel (PHP extensions).";
    }
    if (!is_writable(app_root())) {
        $problems[] = "PHP can't write to the app folder, so it can't replace files. Upload updates by FTP instead.";
    }
    if (!is_writable(update_dir())) {
        $problems[] = 'The data folder is not writable.';
    }
    return $problems;
}

/** GET a GitHub URL over HTTPS only. Returns the body, or throws. */
function update_http_get(string $url, ?string $saveTo = null): string
{
    $ch = curl_init($url);
    $fh = $saveTo ? fopen($saveTo, 'wb') : null;
    $size = 0;
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_USERAGENT      => 'tig-door-updater',
        CURLOPT_FAILONERROR    => true,
    ]);
    // Stream to disk and stop if the download grows past the limit.
    $buffer = '';
    curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, string $chunk) use ($fh, &$size, &$buffer): int {
        $size += strlen($chunk);
        if ($size > UPDATE_MAX_BYTES) {
            return 0; // aborts the transfer
        }
        if ($fh) {
            fwrite($fh, $chunk);
        } else {
            $buffer .= $chunk;
        }
        return strlen($chunk);
    });
    $ok = curl_exec($ch);
    $error = curl_error($ch);
    $host = (string) parse_url((string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST);
    curl_close($ch);
    if ($fh) {
        fclose($fh);
    }
    if ($ok === false) {
        throw new RuntimeException($size > UPDATE_MAX_BYTES ? 'The download was unexpectedly large, so it was stopped.' : "Couldn't reach GitHub: {$error}");
    }
    if (!in_array($host, ['github.com', 'codeload.github.com', 'raw.githubusercontent.com'], true)) {
        throw new RuntimeException("Unexpected download location ({$host}).");
    }
    return $buffer;
}

/** Reads APP_VERSION out of a copy of src/layout.php. */
function parse_app_version(string $layoutSource): ?string
{
    return preg_match("/const\s+APP_VERSION\s*=\s*'([0-9][0-9A-Za-z.\-]*)'/", $layoutSource, $m) ? $m[1] : null;
}

/**
 * Latest version on GitHub: ['version' => '1.6', 'checked_at' => time()].
 * Cached in settings for an hour unless $force.
 */
function update_latest(bool $force = false): array
{
    $cached = json_decode((string) setting('update_latest'), true);
    if (!$force && is_array($cached) && ($cached['branch'] ?? '') === update_branch()
        && time() - (int) ($cached['checked_at'] ?? 0) < UPDATE_CHECK_TTL) {
        return $cached;
    }
    $url = 'https://raw.githubusercontent.com/' . update_repo() . '/' . update_branch() . '/src/layout.php';
    $version = parse_app_version(update_http_get($url));
    if ($version === null) {
        throw new RuntimeException("Couldn't find a version number in the latest code on GitHub.");
    }
    $latest = ['version' => $version, 'branch' => update_branch(), 'checked_at' => time()];
    setting('update_latest', json_encode($latest));
    return $latest;
}

function update_available(string $latest): bool
{
    return version_compare($latest, APP_VERSION, '>');
}

/** Files that belong to this install and must survive updates (relative paths). */
function update_is_protected(string $rel): bool
{
    if ($rel === 'config.php' || str_starts_with($rel, '.git/') || $rel === '.git') {
        return true;
    }
    // Inside data/ only the folder's own protection files come from the repo.
    return str_starts_with($rel, 'data/') && !in_array($rel, ['data/.htaccess', 'data/index.html'], true);
}

/** Every app file under the root, relative paths, skipping protected ones. */
function update_list_files(string $root): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        if (!update_is_protected($rel)) {
            $files[] = $rel;
        }
    }
    sort($files);
    return $files;
}

/** Zips the current app files (not config.php or data/) into data/backups/. Returns the file name. */
function update_backup(): string
{
    $name = 'backup-' . APP_VERSION . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
    $path = update_dir('backups') . '/' . $name;
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException("Couldn't create the backup file.");
    }
    foreach (update_list_files(app_root()) as $rel) {
        $zip->addFile(app_root() . '/' . $rel, $rel);
    }
    if (!$zip->close()) {
        @unlink($path);
        throw new RuntimeException("Couldn't write the backup file.");
    }
    return $name;
}

/** @return array<int, array{name: string, version: string, time: int, size: int}> newest first */
function update_backups(): array
{
    $list = [];
    foreach (glob(update_dir('backups') . '/backup-*.zip') ?: [] as $path) {
        $name = basename($path);
        preg_match('/^backup-(.+?)-\d{8}-\d{6}-/', $name, $m);
        $list[] = ['name' => $name, 'version' => $m[1] ?? '?', 'time' => (int) filemtime($path), 'size' => (int) filesize($path)];
    }
    usort($list, fn ($a, $b) => $b['time'] <=> $a['time']);
    return $list;
}

/** Keep only the newest $keep backups. */
function update_prune_backups(int $keep = 5): void
{
    foreach (array_slice(update_backups(), $keep) as $b) {
        @unlink(update_dir('backups') . '/' . $b['name']);
    }
}

/**
 * Extracts a zip into a fresh temp folder and returns the folder holding the app
 * (GitHub zips wrap everything in one "repo-branch/" folder). Rejects unsafe paths.
 */
function update_extract(string $zipPath): array
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        throw new RuntimeException("The downloaded file isn't a valid zip.");
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = (string) $zip->getNameIndex($i);
        if ($entry === '' || $entry[0] === '/' || str_contains($entry, '\\') || preg_match('#(^|/)\.\.(/|$)#', $entry) || str_contains($entry, ':')) {
            $zip->close();
            throw new RuntimeException('The zip contains an unsafe file path, so it was not installed.');
        }
    }
    $tmp = update_dir('update-' . bin2hex(random_bytes(6)));
    if (!$zip->extractTo($tmp)) {
        $zip->close();
        update_rmdir($tmp);
        throw new RuntimeException("Couldn't unpack the update.");
    }
    $zip->close();

    $source = $tmp;
    $top = array_values(array_diff(scandir($tmp) ?: [], ['.', '..']));
    if (count($top) === 1 && is_dir($tmp . '/' . $top[0])) {
        $source = $tmp . '/' . $top[0];
    }
    return [$tmp, $source];
}

/** Checks an unpacked folder really is this app before anything is copied. Returns its version. */
function update_validate(string $source): string
{
    foreach (['index.php', 'src/bootstrap.php', 'src/layout.php', 'organiser/index.php'] as $required) {
        if (!is_file($source . '/' . $required)) {
            throw new RuntimeException("The update is missing {$required}, so it was not installed.");
        }
    }
    $version = parse_app_version((string) file_get_contents($source . '/src/layout.php'));
    if ($version === null) {
        throw new RuntimeException('The update has no version number, so it was not installed.');
    }
    return $version;
}

/** Copies every file from $source over the app, each written to a temp name then renamed into place. */
function update_copy_over(string $source): int
{
    $root = app_root();
    $count = 0;
    foreach (update_list_files($source) as $rel) {
        $dest = $root . '/' . $rel;
        if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) {
            throw new RuntimeException("Couldn't create the folder for {$rel}.");
        }
        $tmp = $dest . '.tig-update-tmp';
        if (!@copy($source . '/' . $rel, $tmp) || !@rename($tmp, $dest)) {
            @unlink($tmp);
            throw new RuntimeException("Couldn't write {$rel}. Some files may already be updated — restore the backup below.");
        }
        $count++;
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset(); // make PHP load the new code straight away
    }
    return $count;
}

function update_rmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** Runs $fn while holding an exclusive lock so two organisers can't update at once. */
function update_locked(callable $fn)
{
    $lock = fopen(update_dir() . '/update.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another update is already running. Try again in a minute.');
    }
    @set_time_limit(300);
    ignore_user_abort(true); // don't stop half-way if the browser disconnects
    try {
        return $fn();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Downloads the latest code and installs it. Returns ['from', 'to', 'files', 'backup']. */
function update_install(): array
{
    return update_locked(function (): array {
        $zipPath = update_dir() . '/update-download-' . bin2hex(random_bytes(6)) . '.zip';
        $tmp = null;
        try {
            update_http_get('https://codeload.github.com/' . update_repo() . '/zip/refs/heads/' . update_branch(), $zipPath);
            [$tmp, $source] = update_extract($zipPath);
            $version = update_validate($source);
            $backup = update_backup();
            $files = update_copy_over($source);
            update_prune_backups();
            setting('update_latest', ''); // force a fresh check next time
            return ['from' => APP_VERSION, 'to' => $version, 'files' => $files, 'backup' => $backup];
        } finally {
            @unlink($zipPath);
            if ($tmp) {
                update_rmdir($tmp);
            }
        }
    });
}

/** Puts the files from a backup zip back. Returns the restored version. */
function update_restore(string $name): string
{
    if (!preg_match('/^backup-[A-Za-z0-9.\-]+\.zip$/', $name) || !is_file(update_dir('backups') . '/' . $name)) {
        throw new RuntimeException('That backup no longer exists.');
    }
    return update_locked(function () use ($name): string {
        [$tmp, $source] = update_extract(update_dir('backups') . '/' . $name);
        try {
            $version = update_validate($source);
            update_copy_over($source);
            setting('update_latest', '');
            return $version;
        } finally {
            update_rmdir($tmp);
        }
    });
}
