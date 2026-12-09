<?php
require_once 'includes/bootstrap.php';
$pageTitle = 'About Us';
$playerCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='player'")->fetchColumn();
$courtCount = (int)$pdo->query('SELECT COUNT(*) FROM courts')->fetchColumn();
$eventCount = (int)$pdo->query('SELECT COUNT(*) FROM tournaments WHERE tournament_date>=CURDATE()')->fetchColumn();
$sessionCount = (int)$pdo->query("SELECT COUNT(*) FROM open_play_sessions WHERE session_date>=CURDATE() AND status='open'")->fetchColumn();
require 'includes/header.php';
?>
<section class="about-hero">
    <div class="about-intro">
        <span class="eyebrow">PLAY · LEARN · COMPETE · CONNECT</span>
        <h1>More than a court.<br><em>A community.</em></h1>
        <p>PaddlePlay makes it easier to find your game, meet your people, and keep coming back for more.</p>
    </div>
</section>
<section class="about-story">
    <img src="assets/img/court-01.jpg" alt="PaddlePlay pickleball courts" loading="lazy">
    <div class="about-story-copy">
        <span class="eyebrow">OUR STORY</span>
        <h2>A place for every kind of player.</h2>
        <p>Whether you are picking up a paddle for the first time or looking for your next competitive match, PaddlePlay brings court reservations and community play together in one place.</p>
        <div class="about-points">
            <article><span aria-hidden="true">✦</span>
                <div>
                    <h3>Our mission</h3>
                    <p>Make pickleball welcoming, accessible, and easy to play.</p>
                </div>
            </article>
            <article><span aria-hidden="true">◎</span>
                <div>
                    <h3>Our vision</h3>
                    <p>Help every player find a court, a team, and a reason to return.</p>
                </div>
            </article>
        </div>
    </div>
</section>
<section class="about-stats" aria-label="PaddlePlay at a glance">
    <div><strong><?= number_format($playerCount) ?></strong><span>Players</span></div>
    <div><strong><?= number_format($courtCount) ?></strong><span>Courts</span></div>
    <div><strong><?= number_format($eventCount) ?></strong><span>Upcoming events</span></div>
    <div><strong><?= number_format($sessionCount) ?></strong><span>Open play sessions</span></div>
</section>
<?php require 'includes/footer.php'; ?>