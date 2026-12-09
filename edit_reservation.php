<?php
require_once 'includes/bootstrap.php';

if (!logged_in() || ($_SESSION['role'] ?? '') === 'admin') {
  header('Location: login.php');
  exit;
}

$pageTitle = 'Edit booking';
$hourlyRate = 250.00;
$openHour = 8;
$closeHour = 24;
$today = date('Y-m-d');

$id = filter_var($_GET['id'] ?? $_POST['booking_id'] ?? 0, FILTER_VALIDATE_INT);
$owner = reservation_owner_sql();
$ownerValue = reservation_owner_value();

if (!$id || $id < 1) {
  flash('Invalid booking selected.', 'error');
  header('Location: reservations.php');
  exit;
}

$query = $pdo->prepare("SELECT r.*, p.status AS payment_status FROM bookings r LEFT JOIN payments p ON p.booking_id = r.booking_id WHERE r.booking_id = ? AND $owner AND r.status IN ('pending_payment', 'confirmed') AND r.reservation_date >= ?");
$query->execute([$id, $ownerValue, $today]);
$booking = $query->fetch();

if (!$booking) {
  flash('Only upcoming active bookings can be edited.', 'error');
  header('Location: reservations.php');
  exit;
}

$currentDuration = (int)substr($booking['end_time'], 0, 2) - (int)substr($booking['start_time'], 0, 2);
if ($currentDuration <= 0) {
  $currentDuration += 24;
}

$courtId = (int)($_POST['court_id'] ?? $_GET['court_id'] ?? $booking['court_id']);
$dateInput = $_POST['reservation_date'] ?? $_GET['date'] ?? $booking['reservation_date'];
$selectedDate = is_string($dateInput) ? $dateInput : $booking['reservation_date'];

$isSameContext = ($courtId === (int)$booking['court_id'] && $selectedDate === $booking['reservation_date']);
$timeInput = $_POST['time_slot'] ?? ($isSameContext ? substr($booking['start_time'], 0, 5) : '');
$selectedTime = is_string($timeInput) ? $timeInput : '';
$durationInput = $_POST['duration_hours'] ?? ($isSameContext ? (string)$currentDuration : '1');
$selectedDuration = is_string($durationInput) ? $durationInput : '1';

$error = '';
$reserved = [];
$isDateValid = validate_booking_date($selectedDate, true) === null;

if ($courtId && $isDateValid) {
  $busy = $pdo->prepare("SELECT start_time, end_time FROM bookings WHERE court_id = ? AND reservation_date = ? AND booking_id <> ? AND status IN ('pending_payment', 'confirmed')");
  $busy->execute([$courtId, $selectedDate, $id]);
  $reserved = $busy->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $durationHours = filter_var($selectedDuration, FILTER_VALIDATE_INT);
  $dateError = validate_booking_date($selectedDate, false);
  $slotError = $durationHours === false
    ? 'Please select at least one valid hour.'
    : validate_time_slot($selectedTime, $durationHours, $openHour, $closeHour);

  if (!$courtId || $dateError !== null || $slotError !== null || ($selectedDate === $today && $selectedTime <= date('H:00'))) {
    $error = $dateError ?? $slotError ?? 'Choose an available court, a future date, and at least one valid hour within the 8:00 AM to midnight schedule.';
  } else {
    try {
      $pdo->beginTransaction();

      $lock = $pdo->prepare("SELECT court_id FROM courts WHERE court_id = ? AND status = 'available' FOR UPDATE");
      $lock->execute([$courtId]);

      if (!$lock->fetchColumn()) {
        $error = 'This court is not currently available. Choose another court.';
        $pdo->rollBack();
      } else {
        $endTime = date('H:i:s', strtotime($selectedTime . ' +' . $durationHours . ' hours'));
        $overlapEnd = $endTime === '00:00:00' ? '24:00:00' : $endTime;

        $check = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE court_id = ? AND reservation_date = ? AND booking_id <> ? AND status IN ('pending_payment', 'confirmed') AND start_time < ? AND (end_time > ? OR end_time = '00:00:00')");
        $check->execute([$courtId, $selectedDate, $id, $overlapEnd, $selectedTime . ':00']);

        if ($check->fetchColumn()) {
          $error = 'One or more selected hours are no longer available. Please choose another time or duration.';
          $pdo->rollBack();
        } else {
          $price = booking_price_for_period($selectedTime, $durationHours);

          $update = $pdo->prepare("UPDATE bookings r SET r.court_id = ?, r.reservation_date = ?, r.start_time = ?, r.end_time = ?, r.booking_price = ? WHERE r.booking_id = ? AND $owner AND r.status IN ('pending_payment', 'confirmed')");
          $update->execute([$courtId, $selectedDate, $selectedTime . ':00', $endTime, $price, $id, $ownerValue]);

          if (($booking['payment_status'] ?? 'pending') === 'pending') {
            $payment = $pdo->prepare("UPDATE payments SET amount = ? WHERE booking_id = ? AND status = 'pending'");
            $payment->execute([$price, $id]);
          }

          $pdo->commit();
          flash('Your booking has been updated (₱' . number_format($price, 2) . ').');
          header('Location: reservations.php');
          exit;
        }
      }
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      throw $e;
    }
  }
}

$courtQuery = $pdo->prepare("SELECT court_id, court_name FROM courts WHERE status = 'available' OR court_id = ? ORDER BY court_id");
$courtQuery->execute([$booking['court_id']]);
$courts = $courtQuery->fetchAll();

$courtName = 'Choose a court';
foreach ($courts as $court) {
  if ((int)$court['court_id'] === $courtId) {
    $courtName = $court['court_name'];
  }
}

$hours = range($openHour, $closeHour - 1);
$slotStates = [];
foreach ($hours as $hour) {
  $startTime = sprintf('%02d:00', $hour);
  $endTime = sprintf('%02d:00', $hour + 1);
  $isBusy = false;

  foreach ($reserved as $interval) {
    if ($interval['start_time'] < $endTime . ':00' && ($interval['end_time'] > $startTime . ':00' || $interval['end_time'] === '00:00:00')) {
      $isBusy = true;
    }
  }

  $slotStates[$hour] = [
    'busy' => $isBusy,
    'past' => $selectedDate === $today && $hour <= (int)date('G'),
  ];
}

$payStatus = ucfirst($booking['payment_status'] ?? 'pending');
$initialDuration = max(1, (int)$selectedDuration);
$initialTotal = $initialDuration * $hourlyRate;

require 'includes/header.php';
?>

<div class="app-layout">
  <section class="app-main booking-main">
    <div class="booking-heading">
      <div>
        <span class="eyebrow">CHANGE YOUR PLANS</span>
        <h1>Edit <em>booking.</em></h1>
        <p class="muted">Click a single hour for a 1-hour session (₱250/hr), or click adjacent hours to extend your court time.</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="court-booking-form" id="booking-form" data-edit-id="<?= (int)$id ?>">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="booking_id" value="<?= (int)$id ?>">
      <input id="booking-time-slot" type="hidden" name="time_slot" value="<?= e($selectedTime) ?>">
      <input id="booking-duration" type="hidden" name="duration_hours" value="<?= e($selectedDuration) ?>">

      <section class="schedule-card">
        <div class="booking-form-title">
          <span>01</span>
          <div>
            <h2>Updated court schedule</h2>
            <p>Select a court and date to see live hourly availability.</p>
          </div>
        </div>

        <label class="booking-field">
          Choose a court
          <select id="booking-court" name="court_id" required>
            <?php foreach ($courts as $c): ?>
              <option value="<?= (int)$c['court_id'] ?>" <?= (int)$c['court_id'] === $courtId ? 'selected' : '' ?>>
                <?= e($c['court_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="booking-field">
          Choose a date
          <input id="booking-date" type="date" name="reservation_date" min="<?= e($today) ?>" value="<?= e($selectedDate) ?>" required>
        </label>

        <div class="booking-field">
          <span>Select one or more consecutive available hours</span>
          <div class="time-slot-grid">
            <?php
            $selectedStartHour = preg_match('/^(0[8-9]|1[0-9]|2[0-3]):00$/', $selectedTime) ? (int)substr($selectedTime, 0, 2) : null;
            $selectedEndHour = $selectedStartHour === null ? null : $selectedStartHour + max(1, (int)$selectedDuration);

            foreach ($hours as $hour):
              $startTime = sprintf('%02d:00', $hour);
              $isBusy = $slotStates[$hour]['busy'];
              $isPast = $slotStates[$hour]['past'];
              $isSelected = $selectedStartHour !== null && $hour >= $selectedStartHour && $hour < $selectedEndHour;
            ?>
              <button
                type="button"
                class="time-slot <?= $isBusy ? 'unavailable' : ($isPast ? 'passed' : 'available') ?> <?= $isSelected ? 'selected' : '' ?>"
                data-time="<?= $startTime ?>"
                data-price="<?= (int)$hourlyRate ?>"
                <?= ($isBusy || $isPast) ? 'disabled' : '' ?>>
                <span><?= e(date('g:i A', strtotime($startTime))) ?>–<?= e(date('g:i A', strtotime($startTime . ' +1 hour'))) ?></span>
                <?php if ($isBusy): ?>
                  <small>Reserved</small>
                <?php elseif ($isPast): ?>
                  <small>Passed</small>
                <?php else: ?>
                  <small>₱250 / hr</small>
                <?php endif; ?>
              </button>
            <?php endforeach; ?>
          </div>
          <span class="slot-legend">
            <i class="legend-available"></i> Available
            <i class="legend-selected"></i> Selected
            <i class="legend-unavailable"></i> Reserved / passed
          </span>
          <small>Click any single hour for 1 hour. Click adjacent hours to add more hours, or click a selected end hour to shorten it.</small>
        </div>
      </section>

      <section class="payment-section" id="payment-section" aria-labelledby="payment-title">
        <div class="booking-form-title">
          <span>02</span>
          <div>
            <h2 id="payment-title">Review changes</h2>
            <p>Confirm your updated court, date, and hourly schedule.</p>
          </div>
        </div>

        <div class="payment-review">
          <div>
            <span>COURT</span>
            <strong id="summary-court"><?= e($courtName) ?></strong>
          </div>
          <div>
            <span>DATE</span>
            <strong id="summary-date"><?= $isDateValid ? e(date('D, M j, Y', strtotime($selectedDate))) : 'Choose a date' ?></strong>
          </div>
          <div>
            <span>TIME SLOT</span>
            <strong id="summary-time"><?= $selectedStartHour !== null ? e(date('g:i A', strtotime($selectedTime)) . ' – ' . date('g:i A', strtotime($selectedTime . ' +' . $initialDuration . ' hours')) . ' (' . $initialDuration . ' hr' . ($initialDuration > 1 ? 's' : '') . ')') : 'Select an available slot' ?></strong>
          </div>
          <div>
            <span>TOTAL</span>
            <strong id="summary-price">₱<?= e(number_format($initialTotal, 2)) ?></strong>
          </div>
        </div>

        <div class="payment-status">
          <span>PAYMENT STATUS</span>
          <strong id="payment-status"><?= e($payStatus) ?></strong>
          <small>Updating your schedule recalculates the total at ₱250/hour automatically.</small>
        </div>

        <button type="submit" class="btn btn-lime booking-submit" id="confirm-payment" <?= $selectedStartHour === null ? 'disabled' : '' ?>>Save booking changes ↗</button>
        <a class="text-link" href="reservations.php">← Back to bookings</a>
      </section>
    </form>
  </section>
</div>

<?php require 'includes/app_nav.php';
require 'includes/footer.php'; ?>