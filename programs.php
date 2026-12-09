<?php
require_once 'includes/bootstrap.php';
$pageTitle = 'Programs';
$eventsTarget = app_access() ? 'tournaments.php' : 'guest_start.php?next=tournaments.php';
$openPlayTarget = app_access() ? 'open_play.php' : 'guest_start.php?next=open_play.php';
$bookTarget = app_access() ? 'book.php' : 'guest_start.php?next=book.php';
require 'includes/header.php';
?>
<section class="section page-intro program-intro">
    <span class="eyebrow">LEARN · IMPROVE · PLAY</span>
    <h1>Programs for every <em>player.</em></h1>
    <p>Build confidence, sharpen your skills, and enjoy more pickleball with the PaddlePlay community.</p>
</section>
<div class="program-tabs-wrap">
    <nav class="event-tabs" aria-label="Programs and event categories">
        <a href="<?= e($eventsTarget) ?>">Events &amp; tournaments</a>
        <a href="<?= e($openPlayTarget) ?>">Community open play</a>
        <a class="active" href="programs.php">Coaching &amp; programs</a>
    </nav>
</div>
<section class="program-grid" aria-label="PaddlePlay programs">
    <article class="program-card">
        <img src="assets/img/court-01.jpg" alt="Open pickleball court" loading="lazy">
        <div class="program-card-copy">
            <span class="eyebrow">START HERE</span>
            <h2>Beginner Program</h2>
            <p>New to pickleball? Start with a relaxed game and learn as you play.</p>
            <a class="text-link" href="<?= e($openPlayTarget) ?>">Find open play <span>↗</span></a>
        </div>
    </article>
    <article class="program-card">
        <img src="assets/img/court-01.jpg" alt="Pickleball court ready for practice" loading="lazy">
        <div class="program-card-copy">
            <span class="eyebrow">KEEP GROWING</span>
            <h2>Skill Development</h2>
            <p>Build your confidence, meet new partners, and keep improving through play.</p>
            <a class="text-link" href="<?= e($openPlayTarget) ?>">Explore sessions <span>↗</span></a>
        </div>
    </article>
    <article class="program-card">
        <img src="assets/img/court-01.jpg" alt="Pickleball courts for group games" loading="lazy">
        <div class="program-card-copy">
            <span class="eyebrow">PLAY TOGETHER</span>
            <h2>Group Clinics</h2>
            <p>Bring your friends together for a court session and a few friendly games.</p>
            <a class="text-link" href="<?= e($bookTarget) ?>">Book a court <span>↗</span></a>
        </div>
    </article>
</section>
<section class="cta-band programs-cta">
    <div>
        <span class="eyebrow">READY TO GET STARTED?</span>
        <h2>Your next game is waiting.</h2>
    </div>
    <a class="btn btn-lime" href="<?= e($openPlayTarget) ?>">See upcoming sessions <span aria-hidden="true">→</span></a>
</section>
<?php require 'includes/footer.php'; ?>