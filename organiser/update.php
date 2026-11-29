<?php
// Check for and install app updates from GitHub. Needs the admin access word.
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';
require __DIR__ . '/../src/updater.php';

$me = current_organiser();
if (!$me) {
    redirect('login.php');
}

$errors = [];
$notice = '';
$problems = update_requirements();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_check()) {
        $errors[] = 'Your session expired — please try again.';
    } elseif ($action === 'unlock') {
        if (admin_word_matches((string) ($_POST['admin_word'] ?? ''))) {
            admin_unlock();
        } else {
            $errors[] = admin_word_configured()
                ? 'Wrong admin access word.'
                : "No admin access word is set. Set 'admin_access_word' in config.php first.";
        }
    } elseif (!admin_unlocked()) {
        $errors[] = 'Enter the admin access word to manage updates.';
    } elseif ($problems && in_array($action, ['install', 'restore'], true)) {
        $errors[] = "Updates can't be installed on this server — see the notes below.";
    } else {
        try {
            if ($action === 'check') {
                update_latest(true);
            } elseif ($action === 'install') {
                $r = update_install();
                $notice = "Updated from version {$r['from']} to {$r['to']} ({$r['files']} files). "
                    . 'If anything looks wrong, restore the backup below. Reload open organiser pages to get the new version.';
            } elseif ($action === 'restore') {
                $v = update_restore((string) ($_POST['backup'] ?? ''));
                $notice = "Restored version {$v}. Reload open organiser pages to use it.";
            }
        } catch (Throwable $e) {
            error_log('[tig-door] update: ' . $e->getMessage());
            $errors[] = $e->getMessage();
        }
    }
}

$admin = admin_unlocked();
$latest = null;
if ($admin && !$problems && !$notice) {
    try {
        $latest = update_latest();
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}
// After installing or restoring, the running request still has the old APP_VERSION; read the files instead.
$installed = parse_app_version((string) @file_get_contents(app_root() . '/src/layout.php')) ?? APP_VERSION;

$csrf = csrf_token();
page_start('Updates — ' . app_name(), '../');
?>
<?php organiser_nav($me, 'team'); ?>

<?php if ($errors): ?>
    <div class="alert" role="alert"><?php foreach ($errors as $e): ?><p><?= h($e) ?></p><?php endforeach; ?></div>
<?php endif; ?>
<?php if ($notice): ?>
    <div class="notice" role="status"><p><?= h($notice) ?></p></div>
<?php endif; ?>

<?php if (!$admin): ?>
<section class="card">
    <h2>🔒 App updates <?= help_tip('Installing updates needs the admin access word set in config.php on the server.', 'updates') ?></h2>
    <p class="muted">Enter the admin access word to check for and install updates.</p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="unlock">
        <label for="admin_word">Admin access word</label>
        <input id="admin_word" name="admin_word" type="password" required autocomplete="off">
        <button class="btn big" type="submit">Unlock</button>
    </form>
</section>
<?php else: ?>
<section class="card">
    <h2>App updates <?= help_tip('Compares this install with the latest version on GitHub. Updating replaces the app’s files but keeps config.php, organisers, events and alert settings.', 'updates') ?></h2>
    <p>Installed version: <strong><?= h($installed) ?></strong></p>

    <?php if ($problems): ?>
        <div class="alert"><?php foreach ($problems as $p): ?><p><?= h($p) ?></p><?php endforeach; ?></div>
    <?php elseif ($latest): ?>
        <p>Latest version on GitHub (<?= h($latest['branch']) ?>): <strong><?= h($latest['version']) ?></strong>
           <span class="muted">· checked <?= h(date('j M, H:i', (int) $latest['checked_at'])) ?></span></p>

        <?php if (update_available($latest['version'])): ?>
            <p>A new version is available. Updating replaces the app's files with the latest ones from
               <a href="<?= h(APP_REPO_URL) ?>" target="_blank" rel="noopener"><?= h(update_repo()) ?></a>.
               Your <code>config.php</code>, organisers, events and alert settings are kept, and a backup of the
               current files is made first.</p>
            <form method="post" id="installForm">
                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="install">
                <button class="btn big" type="submit">Update to <?= h($latest['version']) ?></button>
            </form>
        <?php else: ?>
            <p class="badge">✓ You're up to date.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!$problems): ?>
    <form method="post" class="small">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="check">
        <p><button class="link" type="submit">Check again now</button></p>
    </form>
    <?php endif; ?>
</section>

<?php $backups = update_backups(); if ($backups): ?>
<section class="card">
    <h2>Backups <?= help_tip('A copy of the app’s files from before each update. If an update causes problems, Restore puts the older version back.', 'updates') ?></h2>
    <p class="muted">A copy of the app's files is saved before each update (the newest 5 are kept).
       Restoring puts those files back; your settings and data aren't affected.</p>
    <ul class="knocks">
        <?php foreach ($backups as $b): ?>
            <li class="knock">
                <div>
                    <strong>Version <?= h($b['version']) ?></strong>
                    <p><?= h(date('j M Y, H:i', $b['time'])) ?> · <?= h(number_format($b['size'] / 1024)) ?> KB</p>
                </div>
                <?php if (!$problems): ?>
                <form method="post" class="confirm-restore" data-version="<?= h($b['version']) ?>">
                    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="restore">
                    <input type="hidden" name="backup" value="<?= h($b['name']) ?>">
                    <button class="btn secondary" type="submit">Restore</button>
                </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?php endif; ?>

<p class="small"><a class="link" href="team.php">← Back to Team</a></p>

<script>
const installForm = document.getElementById('installForm');
if (installForm) installForm.addEventListener('submit', (e) => {
    if (!confirm('Install the update now? It takes a few seconds — please keep this page open.')) { e.preventDefault(); return; }
    const btn = installForm.querySelector('button');
    btn.disabled = true;
    btn.textContent = 'Updating…';
});
document.querySelectorAll('.confirm-restore').forEach((f) => f.addEventListener('submit', (e) => {
    if (!confirm('Restore version ' + f.dataset.version + '? The current files will be replaced.')) e.preventDefault();
}));
</script>
<?php page_end();
