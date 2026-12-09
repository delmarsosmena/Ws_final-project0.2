<?php
require_once 'includes/bootstrap.php';
if (!logged_in()) {
    header('Location: landing.php');
    exit;
}
$pageTitle = !empty($dashboardBackground) ? 'Find your court' : 'Dashboard';
$totalCourts = (int)$pdo->query('SELECT COUNT(*) FROM courts')->fetchColumn();
$availableCourts = (int)$pdo->query("SELECT COUNT(*) FROM courts WHERE status='available'")->fetchColumn();
$totalBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
$recentBookings = [];
$nextBooking = null;
if (app_access()) {
    $owner = reservation_owner_sql();
    $ownerValue = reservation_owner_value();
    $recent = $pdo->prepare("SELECT r.*,c.court_name FROM bookings r JOIN courts c ON c.court_id=r.court_id WHERE $owner ORDER BY r.reservation_date DESC,r.start_time DESC LIMIT 5");
    $recent->execute([$ownerValue]);
    $recentBookings = $recent->fetchAll();
    $next = $pdo->prepare("SELECT r.*,c.court_name FROM bookings r JOIN courts c ON c.court_id=r.court_id WHERE $owner AND r.status IN ('pending_payment','confirmed') AND r.reservation_date>=CURDATE() ORDER BY r.reservation_date,r.start_time LIMIT 1");
    $next->execute([$ownerValue]);
    $nextBooking = $next->fetch();
}
$courts = $pdo->query('SELECT * FROM courts ORDER BY court_id')->fetchAll();
$courtImages = [
    'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSyvDJRj2-4pOS2VJ_zZXd3IdZaWVbux3SEoayiHy6sjmQ9ZM4RqT0rU7Wu&s=10',
    'https://utahcourtsurfacing.com/wp-content/uploads/2026/01/Mountain-Green-1-Indoor1.jpg',
    'https://cebudailynews.inquirer.net/files/2026/09/4-3-1200x740.png',
    'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRkafw_UVarZUqobAZPLByuSqb1e_8jkiMvNLBGA2zJAzQ6vMs3yrJqa37b&s=10',
    'https://aptasiapacific.com.au/wp-content/uploads/2024/10/pb-2.jpg',
];
require 'includes/header.php';
?>
<div class="app-layout">
    <section class="app-main">
        <div class="page-top">
            <div><span class="eyebrow">YOUR PADDLEPLAY</span>
                <h1>Welcome, <em><?= e(app_name()) ?>.</em></h1>
                <p class="muted">Your next great game is just around the corner.</p>
            </div><?php if (($_SESSION['role'] ?? '') === 'admin'): ?><div class="page-actions"><a class="btn btn-dark" href="admin.php">Admin tools</a></div><?php endif; ?>
        </div>
        <div class="stat-grid dashboard-stats">
            <div class="stat-card"><span>TOTAL COURTS</span><strong><?= $totalCourts ?></strong><small>At PaddlePlay Center</small></div>
            <div class="stat-card"><span>AVAILABLE COURTS</span><strong><?= $availableCourts ?></strong><small>Ready to reserve</small></div>
            <div class="stat-card stat-dark"><span>BOOKINGS</span><strong><?= $totalBookings ?></strong><small>Total reservations</small></div>
        </div>
        <?php if ($nextBooking): ?><section class="next-booking">
                <div class="next-booking-icon">✦</div>
                <div class="next-booking-copy"><span class="eyebrow">YOUR NEXT BOOKING</span>
                    <h2><?= e($nextBooking['court_name']) ?> <span>·</span> <?= e(date('D, M j, Y', strtotime($nextBooking['reservation_date']))) ?></h2>
                    <p><?= e(date('g:i A', strtotime($nextBooking['start_time']))) ?> – <?= e(date('g:i A', strtotime($nextBooking['end_time']))) ?> <span class="next-booking-dot"></span> <?= e(ucwords(str_replace('_', ' ', $nextBooking['status']))) ?></p>
                </div><a class="next-booking-action" href="reservations.php">View bookings <span>↗</span></a>
            </section><?php endif; ?>
        <div class="dashboard-columns">
            <section class="dashboard-section">
                <div class="content-heading">
                    <div><span class="eyebrow">CHOOSE YOUR COURT</span>
                        <h2>Court availability</h2>
                    </div><a class="text-link" href="book.php">Book now ↗</a>
                </div>
                <div class="court-grid"><?php foreach ($courts as $i => $court): ?><?php $fallbackImg = $courtImages[$i % count($courtImages)];
                                                                                $imgSrc = !empty($court['image_url']) ? $court['image_url'] : $fallbackImg; ?><article class="court-card">
                        <div class="court-art"><img class="court-photo" src="<?= e($imgSrc) ?>" alt="<?= e($court['court_name']) ?> pickleball court" loading="lazy" onerror="this.onerror=null;this.src='<?= e($fallbackImg) ?>';"></div>
                        <div class="court-info">
                            <div>
                                <h3><?= e($court['court_name']) ?></h3>
                                <p><?= e($court['description'] ?: 'Ready for your next game') ?></p><span class="court-availability <?= $court['status'] !== 'available' ? 'is-maintenance' : '' ?>"><i></i><?= $court['status'] === 'available' ? 'Available' : e(ucfirst($court['status'])) ?></span>
                            </div><a class="round-arrow" href="book.php?court_id=<?= (int)$court['court_id'] ?>" aria-label="Reserve <?= e($court['court_name']) ?>">↗</a>
                        </div>
                    </article><?php endforeach; ?></div>
            </section>
            <aside class="dashboard-section recent-panel">
                <div class="content-heading">
                    <div><span class="eyebrow">YOUR SCHEDULE</span>
                        <h2>Recent bookings</h2>
                    </div><a class="text-link" href="reservations.php">History ↗</a>
                </div>
                <div class="recent-list"><?php foreach ($recentBookings as $booking): ?><article class="recent-booking"><span class="recent-icon">◷</span>
                            <div><strong><?= e($booking['court_name']) ?></strong><small><?= e(date('M j, Y', strtotime($booking['reservation_date']))) ?> · <?= e(date('g:i A', strtotime($booking['start_time']))) ?>–<?= e(date('g:i A', strtotime($booking['end_time']))) ?></small></div><span class="status <?= e($booking['status'] === 'pending_payment' ? 'pending' : $booking['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $booking['status']))) ?></span>
                        </article><?php endforeach; ?><?php if (!$recentBookings): ?><p class="empty-state">No bookings yet. Your next game starts here.</p><?php endif; ?></div><a class="btn btn-dark btn-wide" href="book.php">Find a time <span>↗</span></a>
            </aside>
        </div>
    </section>
</div>
<?php require 'includes/app_nav.php';
if (!empty($dashboardBackground)) require 'includes/booking_modal.php';
require 'includes/footer.php'; ?>