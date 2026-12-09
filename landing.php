<?php
require_once 'includes/bootstrap.php';
$pageTitle = 'Home';
$hideTopbar = true;
$isPlayerLoggedIn = logged_in() && (($_SESSION['role'] ?? 'player') === 'player');
$availableCourts = $pdo->query("SELECT * FROM courts WHERE status='available' ORDER BY court_id")->fetchAll();
$courtImages = [
    'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSyvDJRj2-4pOS2VJ_zZXd3IdZaWVbux3SEoayiHy6sjmQ9ZM4RqT0rU7Wu&s=10',
    'https://utahcourtsurfacing.com/wp-content/uploads/2026/01/Mountain-Green-1-Indoor1.jpg',
    'https://cebudailynews.inquirer.net/files/2026/09/4-3-1200x740.png',
    'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRkafw_UVarZUqobAZPLByuSqb1e_8jkiMvNLBGA2zJAzQ6vMs3yrJqa37b&s=10',
    'https://aptasiapacific.com.au/wp-content/uploads/2024/10/pb-2.jpg',
];
require 'includes/header.php';
?>
<section class="lp-v3-hero" aria-labelledby="hero-title">
    <div class="lp-v3-bg" aria-hidden="true"></div>
    <div class="lp-v3-orb" aria-hidden="true"></div>

    <div class="lp-v3-shell">
        <div class="lp-v3-top-row lp-anim-1">
            <a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
        </div>

        <div class="lp-v3-center-block lp-anim-1">
            <span class="lp-v3-kicker">PREMIUM PICKLEBALL CLUB · OPEN DAILY</span>
            <h1 id="hero-title">Book. Play. <em>Repeat.</em></h1>
            <p>Reserve tournament-ready pickleball courts in seconds. Real-time hourly scheduling from 8:00 AM to midnight with instant slot confirmation.</p>
            <div class="lp-v3-cta-row">
                <a class="btn btn-lime lp-v3-btn-main" href="#courts">Explore Available Courts ↓</a>
            </div>
        </div>

        <div class="lp-v3-bottom-bar lp-anim-2">
            <div class="lp-v3-stats">
                <div>
                    <strong>8 AM – 12 AM</strong>
                    <span>Operating Hours</span>
                </div>
                <div>
                    <strong>₱250 / hr</strong>
                    <span>Standard Rate</span>
                </div>
                <div>
                    <strong><?= count($availableCourts) ?> Courts</strong>
                    <span>Ready Today</span>
                </div>
            </div>

            <div class="lp-v3-bottom-auth">
                <?php if (!$isPlayerLoggedIn): ?>
                    <a class="lp-v3-link" href="login.php" data-auth-modal="login">Login</a>
                    <a class="btn btn-lime lp-v3-auth-btn" href="register.php" data-auth-modal="register">Create an Account</a>
                <?php else: ?>
                    <a class="btn btn-lime lp-v3-auth-btn" href="index.php">Dashboard ↗</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<section class="lp-v3-courts" id="courts" aria-labelledby="courts-title">
    <div class="lp-v3-section-head">
        <div>
            <span class="eyebrow">PADDLEPLAY ARENA · COURTS 01–<?= str_pad((string)max(1, count($availableCourts)), 2, '0', STR_PAD_LEFT) ?></span>
            <h2 id="courts-title">Available <em>courts.</em></h2>
        </div>
        <p>All courts feature tournament-grade cushioned acrylic surfaces and LED lighting.</p>
    </div>

    <?php if ($availableCourts): ?>
        <div class="lp-v3-cards">
            <?php foreach ($availableCourts as $index => $court): ?>
                <?php
                $courtNo = str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT);
                $angleClass = 'court-angle-' . (($index % 5) + 1);
                $fallbackImg = $courtImages[$index % count($courtImages)];
                $imgSrc = !empty($court['image_url']) ? $court['image_url'] : $fallbackImg;
                $courtDetail = trim((string)($court['description'] ?? 'Tournament-grade cushioned court inside PaddlePlay Arena with full perimeter fencing.'));
                $courtRate = isset($court['hourly_rate']) && is_numeric($court['hourly_rate'])
                    ? '₱' . number_format((float)$court['hourly_rate'], 2) . ' / hr'
                    : '₱250.00 / hr';
                ?>
                <article class="lp-v3-card">
                    <div class="lp-v3-card-media <?= e($angleClass) ?>">
                        <img src="<?= e($imgSrc) ?>" alt="<?= e($court['court_name']) ?>" loading="lazy" onerror="this.onerror=null;this.src='<?= e($fallbackImg) ?>';">
                        <span class="lp-v3-card-badge">COURT <?= e($courtNo) ?></span>
                        <span class="lp-v3-card-rate"><?= e($courtRate) ?></span>
                    </div>
                    <div class="lp-v3-card-body">
                        <div class="lp-v3-card-status"><i aria-hidden="true"></i> PaddlePlay Arena · Open</div>
                        <h3><?= e($court['court_name']) ?></h3>
                        <p><?= e($courtDetail !== '' ? $courtDetail : 'Tournament-grade cushioned court inside PaddlePlay Arena.') ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="lp-v3-empty">
            <h3>All courts are temporarily undergoing maintenance</h3>
            <p>Please check back shortly for updated court availability.</p>
        </div>
    <?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>