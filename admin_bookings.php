<?php
require_once 'includes/bootstrap.php';
require_admin();

$pageTitle = 'Booking management';
$openHour = 8;
$closeHour = 24;
$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $action = $_POST['action'] ?? '';
  $id = filter_var($_POST['booking_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  try {
    if (!in_array($action, ['add', 'update', 'cancel', 'confirm', 'delete'], true)) {
      throw new DomainException('Invalid booking action.');
    }

    if ($action !== 'add' && $id < 1) {
      throw new DomainException('Invalid booking selected.');
    }

    if ($action === 'add' || $action === 'update') {
      $courtId = filter_var($_POST['court_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
      $dateInput = $_POST['reservation_date'] ?? '';
      $timeInput = $_POST['time_slot'] ?? '';
      $durationInput = $_POST['duration_hours'] ?? null;

      $date = is_string($dateInput) ? $dateInput : '';
      $time = is_string($timeInput) ? $timeInput : '';
      $durationHours = is_string($durationInput) ? filter_var($durationInput, FILTER_VALIDATE_INT) : false;

      $dateError = validate_booking_date($date, false);
      $slotError = $durationHours === false
        ? 'Please select a valid booking duration.'
        : validate_time_slot($time, $durationHours, $openHour, $closeHour);

      if ($courtId < 1 || $dateError !== null || $slotError !== null || ($date === $today && $time <= date('H:00'))) {
        throw new DomainException($dateError ?? $slotError ?? 'Choose a valid court, future date, and consecutive duration within 8:00 AM to midnight.');
      }

      $method = $_POST['payment_method'] ?? 'cash';
      if ($action === 'add' && $method !== 'cash') {
        throw new DomainException('Choose a valid payment method.');
      }

      $pdo->beginTransaction();

      $lock = $pdo->prepare("SELECT court_id FROM courts WHERE court_id = ? AND status = 'available' FOR UPDATE");
      $lock->execute([$courtId]);
      if (!$lock->fetchColumn()) {
        throw new DomainException('That court is blocked or unavailable.');
      }

      $end = date('H:i:s', strtotime($time . ' +' . $durationHours . ' hours'));
      $overlapEnd = $end === '00:00:00' ? '24:00:00' : $end;

      $check = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE court_id = ? AND reservation_date = ? AND status IN ('pending_payment', 'confirmed') AND booking_id <> ? AND start_time < ? AND (end_time > ? OR end_time = '00:00:00')");
      $check->execute([$courtId, $date, $id, $overlapEnd, $time . ':00']);
      if ($check->fetchColumn()) {
        throw new DomainException('That time slot is already occupied.');
      }

      $price = booking_price_for_period($time, $durationHours);

      if ($action === 'add') {
        $name = preg_replace('/\s+/', ' ', trim($_POST['customer_name'] ?? ''));
        $email = strtolower(trim($_POST['customer_email'] ?? ''));

        if ($msg = validate_person_name($name, 'Customer name')) {
          throw new DomainException($msg);
        }
        if ($msg = validate_email($email)) {
          throw new DomainException($msg);
        }

        $userQuery = $pdo->prepare("SELECT user_id FROM users WHERE email = ? AND role = 'player' LIMIT 1");
        $userQuery->execute([$email]);
        $userId = $userQuery->fetchColumn();

        $insert = $pdo->prepare("INSERT INTO bookings (user_id, guest_name, guest_email, court_id, reservation_date, start_time, end_time, booking_price, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment')");
        $insert->execute([$userId ?: null, $userId ? null : $name, $userId ? null : $email, $courtId, $date, $time . ':00', $end, $price]);

        $bookingId = (int)$pdo->lastInsertId();
        $payment = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, status) VALUES (?, ?, ?, 'pending')");
        $payment->execute([$bookingId, $price, $method]);

        $pdo->commit();
        flash('Booking added. Payment remains pending until verified.');
      } else {
        $existing = $pdo->prepare("SELECT b.status, p.status AS payment_status FROM bookings b LEFT JOIN payments p ON p.booking_id = b.booking_id WHERE b.booking_id = ? FOR UPDATE");
        $existing->execute([$id]);
        $booking = $existing->fetch();

        if (!$booking || $booking['status'] === 'cancelled') {
          throw new DomainException('This booking cannot be edited.');
        }
        if ($booking['payment_status'] === 'paid') {
          throw new DomainException('Paid bookings cannot be edited; cancel or refund them first.');
        }

        $update = $pdo->prepare('UPDATE bookings SET court_id = ?, reservation_date = ?, start_time = ?, end_time = ?, booking_price = ? WHERE booking_id = ?');
        $update->execute([$courtId, $date, $time . ':00', $end, $price, $id]);

        $updatePayment = $pdo->prepare("UPDATE payments SET amount = ? WHERE booking_id = ? AND status IN ('pending', 'failed')");
        $updatePayment->execute([$price, $id]);

        $pdo->commit();
        flash('Booking details updated. Payment remains pending.');
      }
    } elseif ($action === 'cancel') {
      $update = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE booking_id = ? AND status IN ('pending_payment', 'confirmed')");
      $update->execute([$id]);
      flash(
        $update->rowCount() ? 'Booking cancelled.' : 'Booking was not found or is already cancelled.',
        $update->rowCount() ? 'success' : 'error'
      );
    } elseif ($action === 'confirm') {
      $pdo->beginTransaction();

      $find = $pdo->prepare('SELECT b.court_id, b.reservation_date, b.start_time, b.end_time, p.status AS payment_status FROM bookings b LEFT JOIN payments p ON p.booking_id = b.booking_id WHERE b.booking_id = ? FOR UPDATE');
      $find->execute([$id]);
      $booking = $find->fetch();

      if (!$booking || $booking['payment_status'] !== 'paid') {
        throw new DomainException('Only a booking with verified payment can be confirmed.');
      }

      $courtLock = $pdo->prepare('SELECT court_id FROM courts WHERE court_id = ? FOR UPDATE');
      $courtLock->execute([$booking['court_id']]);

      $overlapEnd = $booking['end_time'] === '00:00:00' ? '24:00:00' : $booking['end_time'];
      $check = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE court_id = ? AND reservation_date = ? AND status = 'confirmed' AND booking_id <> ? AND start_time < ? AND (end_time > ? OR end_time = '00:00:00')");
      $check->execute([$booking['court_id'], $booking['reservation_date'], $id, $overlapEnd, $booking['start_time']]);

      if ($check->fetchColumn()) {
        throw new DomainException('Another confirmed booking now occupies this slot.');
      }

      $update = $pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE booking_id = ?");
      $update->execute([$id]);

      $pdo->commit();
      flash('Verified booking confirmed.');
    } elseif ($action === 'delete') {
      $check = $pdo->prepare('SELECT b.status, p.status AS payment_status FROM bookings b LEFT JOIN payments p ON p.booking_id = b.booking_id WHERE b.booking_id = ?');
      $check->execute([$id]);
      $booking = $check->fetch();

      if (!$booking || $booking['status'] !== 'cancelled' || in_array($booking['payment_status'], ['paid', 'refunded'], true)) {
        throw new DomainException('Only cancelled bookings without paid or refunded payments can be deleted.');
      }

      $delete = $pdo->prepare('DELETE FROM bookings WHERE booking_id = ?');
      $delete->execute([$id]);
      flash('Cancelled booking deleted.');
    }
  } catch (DomainException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    flash($e->getMessage(), 'error');
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }

  header('Location: admin_bookings.php');
  exit;
}

$courts = $pdo->query("SELECT court_id, court_name FROM courts WHERE status = 'available' ORDER BY court_id")->fetchAll();

// Active court & date for the Add Booking slot picker
$addPanelOpen = isset($_GET['add_open']) && $_GET['add_open'] === '1';
$selectedCourtId = filter_var($_GET['add_court_id'] ?? ($courts[0]['court_id'] ?? 0), FILTER_VALIDATE_INT) ?: (int)($courts[0]['court_id'] ?? 0);
$selectedDateInput = $_GET['add_date'] ?? $today;
$selectedDate = (is_string($selectedDateInput) && validate_booking_date($selectedDateInput, false) === null)
  ? $selectedDateInput
  : $today;
$prefillName = trim((string)($_GET['add_name'] ?? ''));
$prefillEmail = trim((string)($_GET['add_email'] ?? ''));

// Fetch occupied hours for the selected court & date
$occupiedHours = [];
if ($selectedCourtId > 0) {
  $occStmt = $pdo->prepare("SELECT start_time, end_time FROM bookings WHERE court_id = ? AND reservation_date = ? AND status IN ('pending_payment', 'confirmed')");
  $occStmt->execute([$selectedCourtId, $selectedDate]);
  foreach ($occStmt->fetchAll() as $row) {
    $startH = (int)substr($row['start_time'], 0, 2);
    $endH = (int)substr($row['end_time'], 0, 2);
    if ($endH <= $startH) {
      $endH += 24;
    }
    for ($h = $startH; $h < $endH; $h++) {
      $occupiedHours[$h] = true;
    }
  }
}

$hourlyRate = (float)booking_price_for_period('08:00', 1);

$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$dateFilter = $_GET['date'] ?? '';

$where = [];
$params = [];

if ($search !== '') {
  $where[] = "(COALESCE(u.full_name, b.guest_name, 'Guest') LIKE ? OR COALESCE(u.email, b.guest_email, '') LIKE ? OR c.court_name LIKE ?)";
  $like = '%' . $search . '%';
  array_push($params, $like, $like, $like);
}
if (in_array($status, ['pending_payment', 'confirmed', 'cancelled'], true)) {
  $where[] = 'b.status = ?';
  $params[] = $status;
}
if (is_string($dateFilter) && validate_booking_date($dateFilter, true) === null) {
  $where[] = 'b.reservation_date = ?';
  $params[] = $dateFilter;
}

$sql = "SELECT b.*, c.court_name, COALESCE(u.full_name, b.guest_name, 'Guest') AS customer_name, COALESCE(u.email, b.guest_email, '') AS customer_email, p.payment_id, p.method, p.status AS payment_status FROM bookings b JOIN courts c ON c.court_id = b.court_id LEFT JOIN users u ON u.user_id = b.user_id LEFT JOIN payments p ON p.booking_id = b.booking_id";
if ($where) {
  $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY b.reservation_date DESC, b.start_time DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

require 'includes/header.php';
require 'includes/admin_nav.php';
?>

<div class="app-layout">
  <section class="app-main admin-main">
    <div class="page-top">
      <div>
        <span class="eyebrow">RESERVATION CONTROL</span>
        <h1>Booking <em>management.</em></h1>
        <p class="muted">Search, add, edit, confirm, or cancel player and guest bookings.</p>
      </div>
    </div>

    <?php if ($f = take_flash()): ?>
      <div class="alert <?= e($f[1]) ?>"><?= e($f[0]) ?></div>
    <?php endif; ?>

    <details id="admin-add-booking-panel" class="admin-add-panel" <?= $addPanelOpen ? 'open' : '' ?>>
      <summary class="btn btn-lime">＋ Add booking</summary>
      <form method="post" id="admin-add-booking-form" class="form-stack" style="margin-top:1rem;">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="time_slot" id="admin-time-slot" value="">
        <input type="hidden" name="duration_hours" id="admin-duration-hours" value="1">

        <div class="admin-form-grid">
          <label>
            Customer name
            <input type="text" name="customer_name" id="admin-customer-name" value="<?= e($prefillName) ?>" minlength="2" maxlength="100" required>
          </label>

          <label>
            Contact email
            <input type="email" name="customer_email" id="admin-customer-email" value="<?= e($prefillEmail) ?>" maxlength="150" required>
          </label>

          <label>
            Court
            <select name="court_id" id="admin-court-select" required>
              <?php foreach ($courts as $court): ?>
                <option value="<?= (int)$court['court_id'] ?>" <?= (int)$court['court_id'] === $selectedCourtId ? 'selected' : '' ?>>
                  <?= e($court['court_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label>
            Date
            <input type="date" name="reservation_date" id="admin-date-select" value="<?= e($selectedDate) ?>" min="<?= e($today) ?>" required>
          </label>

          <label>
            Payment method
            <select name="payment_method" required>
              <option value="cash">Pay at venue</option>
              <option value="online" disabled>Online payment (coming soon)</option>
            </select>
          </label>
        </div>

        <div>
          <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;margin-bottom:0.5rem;">
            <strong style="font-size:0.9rem;">Select time slot(s) <span class="muted" style="font-weight:400;">(click one hour or consecutive hours)</span></strong>
            <span id="admin-slot-summary" class="status open" style="font-size:0.82rem;">No slot selected</span>
          </div>

          <div class="slot-grid" id="admin-slot-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(135px,1fr));gap:0.55rem;">
            <?php for ($hour = $openHour; $hour < $closeHour; $hour++): ?>
              <?php
              $slotVal = sprintf('%02d:00', $hour);
              $labelStart = date('g:i A', strtotime($slotVal));
              $labelEnd = ($hour + 1 === 24) ? '12:00 AM' : date('g:i A', strtotime(($hour + 1) . ':00'));
              $isPast = ($selectedDate === $today && $slotVal <= date('H:00'));
              $isBooked = isset($occupiedHours[$hour]);
              $isDisabled = $isPast || $isBooked;
              $badgeText = $isBooked ? 'Booked' : ($isPast ? 'Past' : 'Available');
              ?>
              <button
                type="button"
                class="slot-btn <?= $isDisabled ? 'is-booked' : '' ?>"
                data-hour="<?= $hour ?>"
                data-slot="<?= e($slotVal) ?>"
                <?= $isDisabled ? 'disabled' : '' ?>
                style="display:flex;flex-direction:column;align-items:flex-start;gap:0.2rem;padding:0.65rem 0.75rem;border-radius:12px;border:1.5px solid <?= $isDisabled ? '#e2e5df' : '#cfd8cb' ?>;background:<?= $isDisabled ? '#f3f4f1' : '#ffffff' ?>;color:<?= $isDisabled ? '#8a9488' : '#1b3623' ?>;cursor:<?= $isDisabled ? 'not-allowed' : 'pointer' ?>;text-align:left;transition:all .15s ease;">
                <strong style="font-size:0.85rem;"><?= e($labelStart) ?></strong>
                <small style="font-size:0.74rem;opacity:0.85;">to <?= e($labelEnd) ?> · <?= e($badgeText) ?></small>
              </button>
            <?php endfor; ?>
          </div>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;margin-top:0.25rem;">
          <small>New admin-created bookings and payments remain pending verification.</small>
          <button type="submit" class="btn btn-lime">Save pending booking</button>
        </div>
      </form>
    </details>

    <form method="get" class="admin-filter">
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search customer, email, or court">
      <select name="status">
        <option value="">All booking statuses</option>
        <?php foreach (['pending_payment' => 'Pending payment', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled'] as $value => $label): ?>
          <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="date" name="date" value="<?= e($dateFilter) ?>">
      <button type="submit" class="btn btn-dark">Filter</button>
      <a class="text-link" href="admin_bookings.php">Clear</a>
    </form>

    <div class="table-card">
      <div class="table-title">
        <h2>Bookings</h2>
        <span><?= count($bookings) ?> records (maximum 300 shown)</span>
      </div>
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>BOOKED BY / CONTACT</th>
              <th>COURT</th>
              <th>DATE / SLOT</th>
              <th>PRICE</th>
              <th>BOOKING</th>
              <th>PAYMENT</th>
              <th>ACTIONS</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $booking): ?>
              <tr>
                <td>
                  <strong><?= e($booking['customer_name']) ?></strong>
                  <small class="cell-sub"><?= e($booking['customer_email']) ?></small>
                </td>
                <td><?= e($booking['court_name']) ?></td>
                <td>
                  <?= e(date('M j, Y', strtotime($booking['reservation_date']))) ?>
                  <small class="cell-sub"><?= e(date('g:i A', strtotime($booking['start_time']))) ?>–<?= e(date('g:i A', strtotime($booking['end_time']))) ?></small>
                </td>
                <td>₱<?= e(number_format((float)$booking['booking_price'], 2)) ?></td>
                <td>
                  <span class="status <?= e($booking['status'] === 'pending_payment' ? 'pending' : $booking['status']) ?>">
                    <?= e(ucwords(str_replace('_', ' ', $booking['status']))) ?>
                  </span>
                </td>
                <td>
                  <span class="status <?= e($booking['payment_status'] ?? 'pending') ?>">
                    <?= e(ucfirst($booking['payment_status'] ?? 'Missing')) ?>
                  </span>
                </td>
                <td class="admin-row-actions">
                  <?php if ($booking['status'] !== 'cancelled' && $booking['payment_status'] !== 'paid'): ?>
                    <?php
                    $bookingDuration = (int)substr($booking['end_time'], 0, 2) - (int)substr($booking['start_time'], 0, 2);
                    if ($bookingDuration <= 0) {
                      $bookingDuration += 24;
                    }
                    ?>
                    <details>
                      <summary class="link-button">Edit</summary>
                      <form method="post" class="admin-edit-form">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">

                        <label>
                          Court
                          <select name="court_id" required>
                            <?php foreach ($courts as $court): ?>
                              <option value="<?= (int)$court['court_id'] ?>" <?= (int)$court['court_id'] === (int)$booking['court_id'] ? 'selected' : '' ?>>
                                <?= e($court['court_name']) ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </label>

                        <label>
                          Date
                          <input type="date" name="reservation_date" value="<?= e($booking['reservation_date']) ?>" min="<?= e($today) ?>" required>
                        </label>

                        <label>
                          Time
                          <select name="time_slot">
                            <?php for ($hour = $openHour; $hour < $closeHour; $hour++): $slot = sprintf('%02d:00', $hour); ?>
                              <option value="<?= $slot ?>" <?= $booking['start_time'] === $slot . ':00' ? 'selected' : '' ?>>
                                <?= e(date('g:i A', strtotime($slot))) ?>
                              </option>
                            <?php endfor; ?>
                          </select>
                        </label>

                        <label>
                          Duration
                          <select name="duration_hours">
                            <?php for ($duration = 1; $duration <= ($closeHour - $openHour); $duration++): ?>
                              <option value="<?= $duration ?>" <?= $bookingDuration === $duration ? 'selected' : '' ?>>
                                <?= $duration ?> <?= $duration === 1 ? 'hour' : 'hours' ?>
                              </option>
                            <?php endfor; ?>
                          </select>
                        </label>

                        <button type="submit" class="btn btn-lime btn-small">Save</button>
                      </form>
                    </details>
                  <?php endif; ?>

                  <?php if ($booking['status'] === 'pending_payment' && $booking['payment_status'] === 'paid'): ?>
                    <form method="post" data-confirm="Confirm this verified booking?">
                      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="confirm">
                      <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">
                      <button type="submit" class="link-button">Confirm</button>
                    </form>
                  <?php endif; ?>

                  <?php if ($booking['status'] !== 'cancelled'): ?>
                    <form method="post" data-confirm="Cancel this booking?">
                      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="cancel">
                      <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">
                      <button type="submit" class="link-button">Cancel</button>
                    </form>
                  <?php elseif (!in_array($booking['payment_status'], ['paid', 'refunded'], true)): ?>
                    <form method="post" data-confirm="Delete this cancelled booking and its pending payment record?">
                      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">
                      <button type="submit" class="link-button">Delete</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>

            <?php if (!$bookings): ?>
              <tr>
                <td colspan="7" class="empty-state">No bookings match your filters.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</div>

<script>
  (function() {
    const courtSelect = document.getElementById('admin-court-select');
    const dateSelect = document.getElementById('admin-date-select');
    const slotGrid = document.getElementById('admin-slot-grid');
    const timeInput = document.getElementById('admin-time-slot');
    const durationInput = document.getElementById('admin-duration-hours');
    const summaryEl = document.getElementById('admin-slot-summary');
    const addForm = document.getElementById('admin-add-booking-form');
    const hourlyRate = <?= json_encode($hourlyRate) ?>;

    if (!slotGrid || !timeInput || !durationInput) return;

    // Reload live availability when court or date changes while keeping panel open & inputs filled
    function refreshSlotAvailability() {
      const params = new URLSearchParams(window.location.search);
      params.set('add_open', '1');
      params.set('add_court_id', courtSelect.value);
      params.set('add_date', dateSelect.value);
      const nameVal = document.getElementById('admin-customer-name')?.value || '';
      const emailVal = document.getElementById('admin-customer-email')?.value || '';
      if (nameVal) params.set('add_name', nameVal);
      if (emailVal) params.set('add_email', emailVal);
      window.location.href = 'admin_bookings.php?' + params.toString();
    }

    courtSelect?.addEventListener('change', refreshSlotAvailability);
    dateSelect?.addEventListener('change', refreshSlotAvailability);

    const buttons = Array.from(slotGrid.querySelectorAll('.slot-btn'));
    let startHour = null;
    let endHour = null; // exclusive

    function formatHour(h) {
      const normalized = h % 24;
      const suffix = normalized >= 12 ? 'PM' : 'AM';
      const hour12 = normalized % 12 === 0 ? 12 : normalized % 12;
      return hour12 + ':00 ' + suffix;
    }

    function hasBlockedInRange(s, e) {
      for (let h = s; h < e; h++) {
        const btn = buttons.find(b => Number(b.dataset.hour) === h);
        if (!btn || btn.disabled) return true;
      }
      return false;
    }

    function renderSelection() {
      buttons.forEach(btn => {
        const h = Number(btn.dataset.hour);
        const isSelected = startHour !== null && h >= startHour && h < endHour;
        btn.classList.toggle('is-selected', isSelected);
        if (!btn.disabled) {
          btn.style.background = isSelected ? '#c9eb3b' : '#ffffff';
          btn.style.borderColor = isSelected ? '#1b3623' : '#cfd8cb';
          btn.style.color = '#1b3623';
          btn.style.boxShadow = isSelected ? '0 0 0 2px rgba(27,54,35,0.18)' : 'none';
        }
      });

      if (startHour === null) {
        timeInput.value = '';
        durationInput.value = '1';
        summaryEl.textContent = 'No slot selected';
        return;
      }

      const duration = endHour - startHour;
      const paddedStart = String(startHour).padStart(2, '0') + ':00';
      timeInput.value = paddedStart;
      durationInput.value = String(duration);
      const total = (duration * hourlyRate).toFixed(2);
      summaryEl.textContent = `${formatHour(startHour)} – ${formatHour(endHour)} (${duration} hr${duration > 1 ? 's' : ''} · ₱${total})`;
    }

    buttons.forEach(btn => {
      btn.addEventListener('click', () => {
        if (btn.disabled) return;
        const h = Number(btn.dataset.hour);

        if (startHour === null) {
          startHour = h;
          endHour = h + 1;
        } else if (h === startHour && endHour === h + 1) {
          // Deselect if clicking the single selected slot again
          startHour = null;
          endHour = null;
        } else if (h >= startHour && !hasBlockedInRange(startHour, h + 1)) {
          // Extend contiguous range forward
          endHour = h + 1;
        } else if (h < startHour && !hasBlockedInRange(h, endHour)) {
          // Extend contiguous range backward
          startHour = h;
        } else {
          // Start a fresh selection at clicked hour
          startHour = h;
          endHour = h + 1;
        }

        renderSelection();
      });
    });

    addForm?.addEventListener('submit', (e) => {
      if (!timeInput.value) {
        e.preventDefault();
        alert('Please select at least one available time slot.');
      }
    });
  })();
</script>

<?php require 'includes/footer.php'; ?>