<?php
require_once 'includes/bootstrap.php';
require_admin();

$pageTitle = 'Court management';
$today = date('Y-m-d');
$maxCourts = 10;

// Ensure image_url column exists on courts table
$hasImageCol = (bool)$pdo->query("SHOW COLUMNS FROM courts LIKE 'image_url'")->fetch();
if (!$hasImageCol) {
  $pdo->exec("ALTER TABLE courts ADD COLUMN image_url VARCHAR(500) NULL DEFAULT NULL AFTER description");
}

$defaultCourtImages = [
  'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSyvDJRj2-4pOS2VJ_zZXd3IdZaWVbux3SEoayiHy6sjmQ9ZM4RqT0rU7Wu&s=10',
  'https://utahcourtsurfacing.com/wp-content/uploads/2026/01/Mountain-Green-1-Indoor1.jpg',
  'https://cebudailynews.inquirer.net/files/2026/09/4-3-1200x740.png',
  'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRkafw_UVarZUqobAZPLByuSqb1e_8jkiMvNLBGA2zJAzQ6vMs3yrJqa37b&s=10',
  'https://aptasiapacific.com.au/wp-content/uploads/2024/10/pb-2.jpg',
];

function resolve_court_image_upload(array $fileInput, ?string $currentImage = null): ?string
{
  if (!empty($fileInput['name']) && ($fileInput['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    if (($fileInput['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
      throw new DomainException('Image upload failed. Please try another file.');
    }
    if (($fileInput['size'] ?? 0) > 5 * 1024 * 1024) {
      throw new DomainException('Court image must be 5 MB or smaller.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($fileInput['tmp_name']);
    $allowedMimes = [
      'image/jpeg' => 'jpg',
      'image/png'  => 'png',
      'image/webp' => 'webp',
      'image/gif'  => 'gif',
    ];

    if (!isset($allowedMimes[$mime])) {
      throw new DomainException('Only JPG, PNG, WEBP, or GIF court images are allowed.');
    }

    $uploadDir = __DIR__ . '/assets/img/courts';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
      throw new DomainException('Could not create court image upload folder.');
    }

    $filename = 'court_' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
    $destination = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($fileInput['tmp_name'], $destination)) {
      throw new DomainException('Could not save uploaded court image.');
    }

    return 'assets/img/courts/' . $filename;
  }

  return $currentImage;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $action = $_POST['action'] ?? '';
  $id = filter_var($_POST['court_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  try {
    if (!in_array($action, ['save', 'add', 'delete'], true)) {
      throw new DomainException('Invalid court action.');
    }

    if ($action !== 'add' && $id < 1) {
      throw new DomainException('Invalid court selected.');
    }

    if ($action === 'save') {
      $name = preg_replace('/\s+/', ' ', trim($_POST['court_name'] ?? ''));
      $description = preg_replace('/\s+/', ' ', trim($_POST['description'] ?? ''));
      $status = $_POST['status'] ?? '';

      if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        throw new DomainException('Court name must be between 2 and 100 characters.');
      }
      if (mb_strlen($description) > 255) {
        throw new DomainException('Description must not exceed 255 characters.');
      }
      if (!in_array($status, ['available', 'occupied', 'maintenance'], true)) {
        throw new DomainException('Select a valid court availability status.');
      }

      $existingStmt = $pdo->prepare('SELECT image_url FROM courts WHERE court_id = ? LIMIT 1');
      $existingStmt->execute([$id]);
      $existingCourt = $existingStmt->fetch();
      if (!$existingCourt) {
        throw new DomainException('Court not found.');
      }

      $dup = $pdo->prepare('SELECT court_id FROM courts WHERE court_name = ? AND court_id <> ? LIMIT 1');
      $dup->execute([$name, $id]);
      if ($dup->fetch()) {
        throw new DomainException('Another court already uses that name.');
      }

      $imageUrl = resolve_court_image_upload(
        $_FILES['court_image_file'] ?? [],
        $existingCourt['image_url'] ?? null
      );

      $update = $pdo->prepare('UPDATE courts SET court_name = ?, description = ?, image_url = ?, status = ? WHERE court_id = ?');
      $update->execute([$name, $description, $imageUrl, $status, $id]);
      flash($update->rowCount() ? 'Court details updated.' : 'No court details changed.');
    } elseif ($action === 'add') {
      $name = preg_replace('/\s+/', ' ', trim($_POST['court_name'] ?? ''));
      $description = preg_replace('/\s+/', ' ', trim($_POST['description'] ?? ''));

      if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        throw new DomainException('Court name must be between 2 and 100 characters.');
      }
      if (mb_strlen($description) > 255) {
        throw new DomainException('Description must not exceed 255 characters.');
      }

      $imageUrl = resolve_court_image_upload(
        $_FILES['court_image_file'] ?? [],
        null
      );

      $pdo->beginTransaction();

      $lockedRows = $pdo->query('SELECT court_id, court_name FROM courts FOR UPDATE')->fetchAll();
      if (count($lockedRows) >= $maxCourts) {
        throw new DomainException("The venue has reached its {$maxCourts}-court capacity.");
      }

      foreach ($lockedRows as $existing) {
        if (strcasecmp($existing['court_name'], $name) === 0) {
          throw new DomainException('A court with that name already exists.');
        }
      }

      $insert = $pdo->prepare("INSERT INTO courts (court_name, description, image_url, status) VALUES (?, ?, ?, 'available')");
      $insert->execute([$name, $description, $imageUrl]);

      $pdo->commit();
      flash('New court added and is now visible to players for booking.');
    } elseif ($action === 'delete') {
      $activeStmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE court_id = ? AND status IN ('pending_payment', 'confirmed') AND reservation_date >= ?");
      $activeStmt->execute([$id, $today]);
      if ((int)$activeStmt->fetchColumn() > 0) {
        throw new DomainException('Courts with upcoming active bookings cannot be deleted. Cancel those bookings or mark the court unavailable instead.');
      }

      try {
        $delete = $pdo->prepare('DELETE FROM courts WHERE court_id = ?');
        $delete->execute([$id]);
        flash(
          $delete->rowCount() ? 'Court deleted.' : 'Court not found.',
          $delete->rowCount() ? 'success' : 'error'
        );
      } catch (PDOException $e) {
        if (($e->errorInfo[0] ?? '') === '23000') {
          throw new DomainException('This court has past booking records and cannot be deleted. Mark it unavailable instead.');
        }
        throw $e;
      }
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

  header('Location: admin_courts.php');
  exit;
}

$stmt = $pdo->prepare("SELECT c.*, (SELECT COUNT(*) FROM bookings b WHERE b.court_id = c.court_id AND b.status IN ('pending_payment', 'confirmed') AND b.reservation_date >= ?) AS active_bookings FROM courts c ORDER BY c.court_id");
$stmt->execute([$today]);
$courts = $stmt->fetchAll();

require 'includes/header.php';
require 'includes/admin_nav.php';
?>

<div class="app-layout">
  <section class="app-main admin-main">
    <div class="page-top">
      <div>
        <span class="eyebrow">FACILITY AVAILABILITY</span>
        <h1>Court <em>management.</em></h1>
        <p class="muted">Add new courts, upload court photos, or manage availability. Available courts are immediately visible to players.</p>
      </div>
      <?php if (count($courts) < $maxCourts): ?>
        <button type="button" class="btn btn-lime" onclick="const p=document.getElementById('add-court-panel'); p.hidden=!p.hidden; if(!p.hidden){ p.querySelector('input[name=court_name]').focus(); }">
          ＋ Add new court
        </button>
      <?php endif; ?>
    </div>

    <?php if ($f = take_flash()): ?>
      <div class="alert <?= e($f[1]) ?>"><?= e($f[0]) ?></div>
    <?php endif; ?>

    <?php if (count($courts) < $maxCourts): ?>
      <div id="add-court-panel" class="admin-add-panel" hidden>
        <form method="post" enctype="multipart/form-data" class="admin-form-grid">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="add">

          <label>
            Court name
            <input type="text" name="court_name" placeholder="e.g. Court 6 — Championship" minlength="2" maxlength="100" required>
          </label>

          <label>
            Description
            <input type="text" name="description" placeholder="Tournament-grade cushioned court with LED lighting" maxlength="255">
          </label>

          <label>
            Upload court picture
            <input type="file" name="court_image_file" accept="image/jpeg,image/png,image/webp,image/gif">
          </label>

          <button type="submit" class="btn btn-lime">Save & publish court</button>
        </form>
      </div>
    <?php endif; ?>

    <div class="court-grid admin-court-grid">
      <?php foreach ($courts as $index => $court): ?>
        <?php
        $previewImg = !empty($court['image_url'])
          ? $court['image_url']
          : $defaultCourtImages[$index % count($defaultCourtImages)];
        ?>
        <article class="admin-court-card">
          <div class="admin-court-header">
            <span class="court-number"><?= (int)$court['court_id'] ?></span>
            <span class="status <?= e($court['status'] === 'available' ? 'open' : ($court['status'] === 'occupied' ? 'pending' : 'cancelled')) ?>">
              <?= e(ucfirst($court['status'])) ?>
            </span>
          </div>

          <div style="margin-bottom:0.85rem;border-radius:12px;overflow:hidden;height:140px;background:#e8ede6;">
            <img
              src="<?= e($previewImg) ?>"
              alt="<?= e($court['court_name']) ?>"
              style="width:100%;height:100%;object-fit:cover;display:block;"
              onerror="this.onerror=null;this.src='<?= e($defaultCourtImages[$index % count($defaultCourtImages)]) ?>';">
          </div>

          <form method="post" enctype="multipart/form-data" class="form-stack admin-court-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="court_id" value="<?= (int)$court['court_id'] ?>">

            <label>
              Court name
              <input type="text" name="court_name" value="<?= e($court['court_name']) ?>" minlength="2" maxlength="100" required>
            </label>

            <label>
              Description
              <input type="text" name="description" value="<?= e($court['description'] ?? '') ?>" maxlength="255">
            </label>

            <label>
              Change picture
              <input type="file" name="court_image_file" accept="image/jpeg,image/png,image/webp,image/gif">
            </label>

            <label>
              Availability
              <select name="status">
                <option value="available" <?= $court['status'] === 'available' ? 'selected' : '' ?>>Available</option>
                <option value="occupied" <?= $court['status'] === 'occupied' ? 'selected' : '' ?>>Occupied / blocked</option>
                <option value="maintenance" <?= $court['status'] === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
              </select>
            </label>

            <p class="muted"><?= (int)$court['active_bookings'] ?> pending or confirmed booking(s) from today onward.</p>
            <button type="submit" class="btn btn-lime">Save court</button>
          </form>

          <form method="post" data-confirm="Delete this court?">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="court_id" value="<?= (int)$court['court_id'] ?>">
            <button type="submit" class="link-button">Delete court</button>
          </form>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<?php require 'includes/footer.php'; ?>