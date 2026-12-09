<?php
require_once 'includes/bootstrap.php';

$isAdmin = !empty($_SESSION['admin_id']) || (($_SESSION['role'] ?? '') === 'admin');
if ($isAdmin) {
  require_admin();
} else {
  require_app_access();
}

$activeUserId = (int)($isAdmin ? ($_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? 0) : ($_SESSION['user_id'] ?? 0));
$pageTitle = $isAdmin ? 'Admin profile' : 'Player profile';
$error = '';
$today = date('Y-m-d');

$profile = [
  'full_name' => $isAdmin ? ($_SESSION['admin_name'] ?? $_SESSION['full_name'] ?? 'Administrator') : app_name(),
  'email' => $_SESSION['email'] ?? $_SESSION['guest_email'] ?? '',
];

if ($activeUserId > 0) {
  $user = $pdo->prepare('SELECT full_name, email, role, created_at FROM users WHERE user_id = ? LIMIT 1');
  $user->execute([$activeUserId]);
  if ($row = $user->fetch()) {
    $profile = $row;
    $_SESSION['email'] = $profile['email'];
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $name = preg_replace('/\s+/', ' ', trim($_POST['full_name'] ?? ''));
  $email = strtolower(trim($_POST['email'] ?? ''));

  if ($msg = validate_person_name($name)) {
    $error = $msg;
  } elseif ($msg = validate_email($email)) {
    $error = $msg;
  } elseif ($isAdmin && !str_ends_with($email, '@admin.com')) {
    $error = 'Administrator accounts must use an @admin.com email address.';
  } elseif (!$isAdmin && str_ends_with($email, '@admin.com')) {
    $error = 'Reserved administrator email domains cannot be used for player accounts.';
  } elseif ($activeUserId > 0) {
    $duplicate = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
    $duplicate->execute([$email, $activeUserId]);

    if ($duplicate->fetch()) {
      $error = 'That email address is already associated with another account.';
    } else {
      try {
        $update = $pdo->prepare('UPDATE users SET full_name = ?, email = ? WHERE user_id = ?');
        $update->execute([$name, $email, $activeUserId]);

        $_SESSION['full_name'] = $name;
        $_SESSION['email'] = $email;
        if ($isAdmin) {
          $_SESSION['admin_name'] = $name;
          $_SESSION['admin_email'] = $email;
        }

        flash('Your profile was updated.');
        header('Location: profile.php');
        exit;
      } catch (PDOException $e) {
        if (($e->errorInfo[0] ?? '') === '23000') {
          $error = 'That email address is already associated with another account.';
        } else {
          throw $e;
        }
      }
    }
  } else {
    $_SESSION['guest_name'] = $name;
    $_SESSION['guest_email'] = $email;
    $_SESSION['full_name'] = $name;
    $_SESSION['email'] = $email;
    flash('Your guest profile was updated.');
    header('Location: profile.php');
    exit;
  }

  // Preserve submitted values on validation error
  $profile['full_name'] = $name;
  $profile['email'] = $email;
}

if ($isAdmin) {
  $totalBookings = (int)$pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
  $upcomingStmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE reservation_date >= ? AND status IN ('pending_payment', 'confirmed')");
  $upcomingStmt->execute([$today]);
  $upcomingBookings = (int)$upcomingStmt->fetchColumn();

  $playerStats = ['total' => $totalBookings, 'upcoming' => $upcomingBookings];
  $history = $pdo->query("SELECT r.*, c.court_name, p.status AS payment_status FROM bookings r JOIN courts c ON c.court_id = r.court_id LEFT JOIN payments p ON p.booking_id = r.booking_id ORDER BY r.reservation_date DESC, r.start_time DESC LIMIT 10")->fetchAll();
} else {
  $owner = reservation_owner_sql();
  $ownerValue = reservation_owner_value();

  $bookings = $pdo->prepare("SELECT r.*, c.court_name, p.status AS payment_status FROM bookings r JOIN courts c ON c.court_id = r.court_id LEFT JOIN payments p ON p.booking_id = r.booking_id WHERE $owner ORDER BY r.reservation_date DESC, r.start_time DESC LIMIT 10");
  $bookings->execute([$ownerValue]);
  $history = $bookings->fetchAll();

  $stats = $pdo->prepare("SELECT COUNT(*) AS total, SUM(reservation_date >= ? AND status IN ('pending_payment', 'confirmed')) AS upcoming FROM bookings r WHERE $owner");
  $stats->execute([$today, $ownerValue]);
  $playerStats = $stats->fetch();
}

require 'includes/header.php';
if ($isAdmin) {
  require 'includes/admin_nav.php';
}
?>

<div class="app-layout">
  <section class="app-main <?= $isAdmin ? 'admin-main' : '' ?>">
    <div class="page-top">
      <div>
        <span class="eyebrow"><?= $isAdmin ? 'YOUR ADMIN CARD' : 'YOUR PLAYER CARD' ?></span>
        <h1><?= $isAdmin ? 'Admin' : 'Player' ?> <em>profile.</em></h1>
        <p class="muted"><?= $isAdmin ? 'Update your administrator details and review recent court activity.' : 'Update your details and keep track of your court time.' ?></p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="profile-layout">
      <section class="profile-card">
        <div class="profile-avatar"><?= e(strtoupper(substr($profile['full_name'] !== '' ? $profile['full_name'] : ($isAdmin ? 'A' : 'P'), 0, 1))) ?></div>
        <span class="eyebrow"><?= $isAdmin ? 'ADMINISTRATOR ACCOUNT' : (logged_in() ? 'PLAYER ACCOUNT' : 'GUEST BOOKING') ?></span>
        <h2><?= e($profile['full_name']) ?></h2>
        <p><?= e($profile['email'] ?: 'Add an email address to manage your account') ?></p>
        <div class="profile-stats">
          <div>
            <strong><?= (int)($playerStats['total'] ?? 0) ?></strong>
            <span>Bookings</span>
          </div>
          <div>
            <strong><?= (int)($playerStats['upcoming'] ?? 0) ?></strong>
            <span>Upcoming</span>
          </div>
        </div>
      </section>

      <section class="table-card profile-settings">
        <div class="table-title">
          <h2>Account settings</h2>
          <span><?= $isAdmin ? 'Secure administrator profile' : (logged_in() ? 'Secure player profile' : 'Guest contact details') ?></span>
        </div>
        <form method="post" class="form-stack profile-form">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <label>
            Full name
            <input type="text" name="full_name" value="<?= e($profile['full_name']) ?>" minlength="2" maxlength="100" autocomplete="name" required>
          </label>
          <label>
            Email address
            <input type="email" name="email" value="<?= e($profile['email']) ?>" maxlength="150" autocomplete="email" required>
          </label>
          <button type="submit" class="btn btn-lime">Save profile ↗</button>
        </form>
      </section>
    </div>

    <section class="table-card profile-history">
      <div class="table-title">
        <h2><?= $isAdmin ? 'Recent venue bookings' : 'Booking history' ?></h2>
        <span><?= $isAdmin ? 'Latest court activity' : 'Upcoming and past visits' ?></span>
      </div>
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>COURT</th>
              <th>DATE</th>
              <th>TIME</th>
              <th>BOOKING</th>
              <th>PAYMENT</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($history as $booking): ?>
              <tr>
                <td><strong><?= e($booking['court_name']) ?></strong></td>
                <td><?= e(date('M j, Y', strtotime($booking['reservation_date']))) ?></td>
                <td><?= e(date('g:i A', strtotime($booking['start_time']))) ?>–<?= e(date('g:i A', strtotime($booking['end_time']))) ?></td>
                <td>
                  <span class="status <?= e($booking['status'] === 'pending_payment' ? 'pending' : $booking['status']) ?>">
                    <?= $booking['reservation_date'] < $today ? 'Past' : e(ucwords(str_replace('_', ' ', $booking['status']))) ?>
                  </span>
                </td>
                <td>
                  <span class="status <?= e($booking['payment_status'] ?? 'pending') ?>">
                    <?= e(ucfirst($booking['payment_status'] ?? 'pending')) ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>

            <?php if (!$history): ?>
              <tr>
                <td colspan="5" class="empty-state">No bookings to display yet.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </section>
</div>

<?php if (!$isAdmin) {
  require 'includes/app_nav.php';
}
require 'includes/footer.php'; ?>