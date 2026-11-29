<?php
// Organiser guide: how to get alerts, answer the door, manage events and the team.
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

$me = current_organiser();
if (!$me) {
    redirect('login.php');
}

$app = h(app_name());
$opens = (int) config('door_opens_before');
$closes = (int) config('door_closes_after');
$ringAgain = (int) config('ring_again_after');
$retention = (int) config('retention_days');
$knockWithoutEvent = (bool) config('allow_knock_without_event');

$sections = [
    'start'    => 'Getting started',
    'alerts'   => 'Door alerts on your phone',
    'door'     => 'Answering the door',
    'visitors' => 'What visitors see',
    'events'   => 'Events',
    'team'     => 'Team and passwords',
    'updates'  => 'Updating the app',
    'trouble'  => 'Troubleshooting',
    'privacy'  => 'Privacy and data',
];

page_start('Help — ' . app_name(), '../');
?>
<?php organiser_nav($me, 'help'); ?>

<section class="card docs">
    <h1>Organiser guide</h1>
    <p class="lead">Everything you need to look after the door with <?= $app ?>.</p>
    <nav aria-label="Contents">
        <ol class="docs-toc">
            <?php foreach ($sections as $id => $title): ?>
                <li><a href="#<?= $id ?>"><?= h($title) ?></a></li>
            <?php endforeach; ?>
        </ol>
    </nav>
</section>

<section class="card docs" id="start">
    <h2>Getting started</h2>
    <ol>
        <li>Log in on the phone you'll carry at the event.</li>
        <li>On the <a href="./">Door</a> page, tap <strong>Enable notifications</strong> and allow them.</li>
        <li>Tap <strong>Send test alert</strong>. If a notification arrives, you're ready.</li>
        <li>Check the <a href="events.php">Events</a> page has today's session, so visitors see the right event.</li>
    </ol>
    <p>Do this on every phone or computer you want alerts on. Each device is set up separately.</p>
</section>

<section class="card docs" id="alerts">
    <h2>Door alerts on your phone</h2>
    <p>When someone knocks, every organiser device with alerts on gets a notification showing the visitor's
       name, which event they're here for, the time and any note they left. It arrives even when the page is closed.</p>
    <h3>Android, Windows, Mac</h3>
    <p>Open the organiser page in Chrome, Edge, Firefox or Safari (Mac), tap <strong>Enable notifications</strong>
       and choose <strong>Allow</strong>.</p>
    <h3>iPhone and iPad</h3>
    <p>Apple only allows alerts from apps on the home screen (iOS 16.4 or newer):</p>
    <ol>
        <li>Open the organiser page in <strong>Safari</strong>.</li>
        <li>Tap <strong>Share</strong> (square with an arrow ↑), then <strong>Add to Home Screen</strong>.</li>
        <li>Open <strong><?= $app ?></strong> from your home screen and log in again.</li>
        <li>Tap <strong>Enable notifications</strong> and <strong>Allow</strong>.</li>
    </ol>
    <h3>Turning alerts off</h3>
    <p>Tap <strong>Turn off</strong> on the Door page to stop alerts on that device only. <strong>Logging out</strong>
       also stops alerts on that device until you log in and enable them again.</p>
</section>

<section class="card docs" id="door">
    <h2>Answering the door</h2>
    <p>Tap <strong>I'm on my way</strong>, either on the notification itself or next to the visitor's name on the
       <a href="./">Door</a> page. Then:</p>
    <ul>
        <li>The visitor's screen changes to <em>"<?= h($me['display_name']) ?> is on the way!"</em>.</li>
        <li>Everyone else's alert changes to say you're getting the door, so only one person goes.</li>
        <li>If someone beat you to it, you'll be told they're already on it.</li>
    </ul>
    <p>If nobody answers, the visitor can tap <strong>Knock again</strong> after <?= $ringAgain ?> seconds,
       which sends everyone a fresh alert.</p>
    <p>The Door page lists the latest knocks, so you can see who has arrived and who let them in.</p>
</section>

<section class="card docs" id="visitors">
    <h2>What visitors see</h2>
    <p>Visitors open the <a href="../" target="_blank" rel="noopener">door page</a>, usually from a QR code on the
       door. They enter their name, an optional note (for example access needs), confirm which event they're here
       for and tap <strong>Knock on the door</strong>. Their screen then waits until someone answers.</p>
    <p>The door page shows an event from <?= $opens ?> minutes before it starts until <?= $closes ?> minutes after
       it ends. When no event is on, <?= $knockWithoutEvent
            ? 'visitors can still knock for <strong>' . h(config('event_name')) . '</strong>.'
            : 'the door page says there\'s no event right now, shows the next session, and knocking is switched off.' ?></p>
</section>

<section class="card docs" id="events">
    <h2>Events</h2>
    <p>On the <a href="events.php">Events</a> page you can add one-off or repeating sessions, with a name, location
       and details that visitors see on the door page.</p>
    <ul>
        <li><strong>Repeats:</strong> daily, weekdays, weekly, every 2 weeks, or monthly (same weekday, last
            weekday or same date). Add an optional <strong>Repeat until</strong> date.</li>
        <li><strong>Skip dates</strong> leave out holidays. You can also tap <strong>×</strong> on an upcoming
            session to cancel just that one.</li>
        <li><strong>Pause</strong> hides an event without deleting it; <strong>Resume</strong> brings it back.</li>
        <li>If two events overlap, visitors choose which one they're here for.</li>
    </ul>
</section>

<section class="card docs" id="team">
    <h2>Team and passwords</h2>
    <p>On the <a href="team.php">Team</a> page you can see who has alerts switched on, and change your own password.</p>
    <p>Adding or removing organisers needs the <strong>admin access word</strong>, which is set in the server's
       <code>config.php</code>. Ask whoever set up <?= $app ?> if you don't know it. After you enter it, team management
       stays unlocked until you tap <strong>Lock team management</strong>.</p>
    <p>Removing an organiser immediately stops alerts on all their devices.</p>
</section>

<section class="card docs" id="updates">
    <h2>Updating the app</h2>
    <p>Go to <a href="team.php">Team</a> → <strong>Check for updates</strong> (needs the admin access word). If a
       newer version is available, tap <strong>Update</strong>. Your settings, organisers, events and alerts are kept,
       and a backup is made first, which you can restore from the same page if something goes wrong.</p>
    <p>You're running version <?= h(APP_VERSION) ?>.</p>
</section>

<section class="card docs" id="trouble">
    <h2>Troubleshooting</h2>
    <dl>
        <dt>The test alert doesn't arrive</dt>
        <dd>Check notifications are allowed for the browser (or the <?= $app ?> home-screen app) in your phone's
            settings, and that Focus / Do Not Disturb isn't hiding them. Then tap <strong>Turn off</strong> and
            <strong>Enable notifications</strong> again.</dd>
        <dt>No "Enable notifications" button on iPhone</dt>
        <dd>Alerts only work from the home-screen app. Follow the iPhone steps in
            <a href="#alerts">Door alerts</a>.</dd>
        <dt>Alerts stopped after a while</dt>
        <dd>Phones sometimes drop old alert subscriptions. Open the Door page: if it doesn't say alerts are on,
            enable them again. Battery-saver modes can also delay notifications.</dd>
        <dt>Visitors see the wrong event, or "no event right now"</dt>
        <dd>Check the session on the <a href="events.php">Events</a> page: the date, start and end times, that it
            isn't paused, and that today isn't a skip date.</dd>
        <dt>"Your session expired"</dt>
        <dd>The page was open for a long time. Just try again.</dd>
    </dl>
</section>

<section class="card docs" id="privacy">
    <h2>Privacy and data</h2>
    <p>For each knock, <?= $app ?> stores the visitor's name, note, event, time, who answered and their IP address
       (used to limit repeated knocking). Knocks are deleted automatically after <?= $retention ?> days.
       Nothing is sent to outside services except the alerts themselves, which carry no visitor details.</p>
    <p>The code is open source: <a href="<?= h(APP_REPO_URL) ?>" target="_blank" rel="noopener"><?= h(APP_REPO_URL) ?></a>.</p>
</section>
<?php page_end();
