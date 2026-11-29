<?php
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }


/** @param string $root relative path from the current page to the public root, e.g. '' or '../' */
function page_start(string $title, string $root = '', string $extraHead = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');

    $GLOBALS['TIG_PAGE_ROOT'] = $root; // used by page_end()
    $favicon = asset_url((string) branding('favicon', ''), $root) ?? $root . 'assets/icon.svg';
    $mode = theme_mode();
    $bodyClass = branding('show_icons', true) ? '' : 'no-icons';
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php if ($mode === 'auto'): ?>
<meta name="theme-color" content="<?= h(theme_bar_colour('light')) ?>" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="<?= h(theme_bar_colour('dark')) ?>" media="(prefers-color-scheme: dark)">
<?php else: ?>
<meta name="theme-color" content="<?= h(theme_bar_colour($mode)) ?>">
<?php endif; ?>
<title><?= h($title) ?></title>
<link rel="stylesheet" href="<?= $root ?>assets/style.css?v=<?= asset_version('assets/style.css') ?>">
<style><?= theme_css() ?></style>
<?= theme_head_script() ?>
<link rel="icon" href="<?= h($favicon) ?>">
<link rel="apple-touch-icon" href="<?= $root ?>assets/icon-180.png">
<link rel="manifest" href="<?= $root ?>manifest.php">
<?= $extraHead ?>
</head>
<body class="<?= $bodyClass ?>">
<?= flag_stripe_html() ?>
<main class="wrap">
<?= logo_html($root) ?>
<?php
}

/** Changes whenever the file changes, so browsers fetch the new version instead of a cached one. */
function asset_version(string $file): string
{
    return (string) (@filemtime(dirname(__DIR__) . '/' . $file) ?: '1');
}

const APP_VERSION = '1.5';
const APP_REPO_URL = 'https://github.com/MichelleFindlay/tig-doorbell';

function page_end(): void
{
    $repoName = substr(APP_REPO_URL, strlen('https://github.com/'));
    $githubMark = '<svg class="gh-mark" viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" fill="currentColor">'
        . '<path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.013 8.013 0 0016 8c0-4.42-3.58-8-8-8z"/>'
        . '</svg>';
    // Visitor pages get an organiser login link; organiser pages already have their own menu.
    $root = $GLOBALS['TIG_PAGE_ROOT'] ?? '';
    $onOrganiserPage = basename(dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''))) === 'organiser';
    $footerButtons = theme_toggle_html()
        . ($onOrganiserPage ? '' : '<a class="footer-login" href="' . h($root) . 'organiser/">🔑 Organiser login</a>');
    echo '<footer class="site-footer muted">'
        . ($footerButtons !== '' ? '<div class="footer-theme">' . $footerButtons . '</div>' : '')
        . '<div>Version ' . APP_VERSION
        . ' · <a href="' . APP_REPO_URL . '" target="_blank" rel="noopener" title="Source on GitHub">'
        . $githubMark . h($repoName) . '</a></div>'
        . "</footer>\n";
    if (theme_toggle_enabled()) {
        echo '<script src="' . $root . 'assets/theme.js?v=' . asset_version('assets/theme.js') . '"></script>' . "\n";
    }
    if (!empty($GLOBALS['TIG_HELP_TIPS'])) {
        echo '<script src="' . $root . 'assets/help.js?v=' . asset_version('assets/help.js') . '"></script>' . "\n";
    }
    echo "</main>\n</body>\n</html>\n";
}

/**
 * A small "?" button that shows a short explanation when tapped (wired up by assets/help.js).
 * @param string $text   plain text, escaped here
 * @param string $anchor section of organiser/help.php for "More help" ('' for no link, e.g. before login)
 */
function help_tip(string $text, string $anchor = ''): string
{
    static $n = 0;
    $n++;
    $GLOBALS['TIG_HELP_TIPS'] = true; // page_end() then loads help.js
    $more = $anchor !== '' ? ' <a href="help.php#' . h($anchor) . '">More help</a>' : '';
    return '<span class="help-tip">'
        . '<button type="button" class="help-tip-btn" aria-expanded="false" aria-controls="help-tip-' . $n . '" title="What is this?">'
        . '<span aria-hidden="true">?</span><span class="visually-hidden">What is this?</span></button>'
        . '<span class="help-tip-pop" id="help-tip-' . $n . '" role="note" hidden>' . h($text) . $more . '</span>'
        . '</span>';
}

/** Username / display name / password fields shared by setup and team pages. */
function organiser_fields(string $username, string $displayName): void
{
    ?>
    <label for="username">Username <span class="muted">(for logging in)</span></label>
    <input id="username" name="username" type="text" required autocomplete="off" autocapitalize="none"
           pattern="[A-Za-z0-9._\-]{2,40}" value="<?= h($username) ?>" placeholder="alex">
    <label for="display_name">Display name <span class="muted">(shown to visitors)</span></label>
    <input id="display_name" name="display_name" type="text" required maxlength="40" value="<?= h($displayName) ?>" placeholder="Alex">
    <label for="password">Password <span class="muted">(8+ characters)</span></label>
    <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
    <label for="password2">Confirm password</label>
    <input id="password2" name="password2" type="password" required minlength="8" autocomplete="new-password">
    <?php
}

/**
 * Menu bar shown at the top of every logged-in organiser page.
 * @param string $active one of 'door', 'events', 'team', 'help'
 */
function organiser_nav(array $me, string $active): void
{
    $links = ['door' => ['./', '🚪 Door'], 'events' => ['events.php', '📅 Events'], 'team' => ['team.php', '👥 Team'],
        'help' => ['help.php', '❓ Help']];
    ?>
    <header class="orgnav">
        <div class="orgnav-who">
            <strong><?= h(app_name()) ?></strong>
            <span class="muted">· <?= h($me['display_name']) ?></span>
        </div>
        <nav class="orgnav-links" aria-label="Organiser menu">
            <?php foreach ($links as $key => [$href, $label]): ?>
                <a href="<?= h($href) ?>" class="<?= $key === $active ? 'active' : '' ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
            <?php endforeach; ?>
            <form method="post" action="logout.php" id="logoutForm" class="inline">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <button type="submit" class="logout">Log out</button>
            </form>
        </nav>
    </header>
    <script>
    // Logging out stops door alerts on this device: confirm, then drop the browser's push subscription.
    document.getElementById('logoutForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!confirm('Log out? This device will stop getting door alerts until you log in again.')) return;
        try {
            const reg = navigator.serviceWorker && await navigator.serviceWorker.getRegistration(new URL('../', location.href).pathname);
            const sub = reg && await reg.pushManager.getSubscription();
            if (sub) await sub.unsubscribe();
        } catch (_) { /* the server removes this device's subscriptions anyway */ }
        e.target.submit();
    });
    </script>
    <?php
}
