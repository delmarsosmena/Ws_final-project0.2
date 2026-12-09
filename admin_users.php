<?php
require_once 'includes/bootstrap.php';
require_admin();
$pageTitle = 'User management';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['user_id'] ?? 0);
    try {
        if ($action === 'add') {
            $name = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = $_POST['password'] ?? '';
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) throw new DomainException('Enter a name, valid email, and password with at least 8 characters.');
            $role = ($_POST['role'] ?? 'player') === 'admin' ? 'admin' : 'player';
            if ($role === 'admin' && !str_ends_with($email, '@admin.com')) throw new DomainException('Administrator accounts must use an @admin.com address.');
            $insert = $pdo->prepare('INSERT INTO users(full_name,email,password,role) VALUES(?,?,?,?)');
            $insert->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            flash('User account created.');
        } elseif ($action === 'update') {
            $name = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $role = $_POST['role'] ?? '';
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['player', 'admin'], true)) throw new DomainException('Enter valid user details and role.');
            if ($role === 'admin' && !str_ends_with($email, '@admin.com')) throw new DomainException('Administrator accounts must use an @admin.com address.');
            if ($id === (int)$_SESSION['admin_id'] && ($role !== 'admin' || $email !== $_SESSION['admin_email'])) throw new DomainException('You cannot remove your own administrator access.');
            $update = $pdo->prepare('UPDATE users SET full_name=?,email=?,role=? WHERE user_id=?');
            $update->execute([$name, $email, $role, $id]);
            flash('User details updated.');
        } elseif ($action === 'delete') {
            if ($id === (int)$_SESSION['admin_id']) throw new DomainException('You cannot delete your current administrator account.');
            $pdo->beginTransaction();
            $preserve = $pdo->prepare('UPDATE bookings b JOIN users u ON u.user_id=b.user_id SET b.guest_name=u.full_name,b.guest_email=u.email,b.user_id=NULL WHERE u.user_id=?');
            $preserve->execute([$id]);
            $delete = $pdo->prepare('DELETE FROM users WHERE user_id=?');
            $delete->execute([$id]);
            if (!$delete->rowCount()) throw new DomainException('User account not found.');
            $pdo->commit();
            flash('User deleted. Existing bookings and payments were retained as guest records.');
        }
    } catch (DomainException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($e->getMessage(), 'error');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((int)$e->getCode() === 23000) flash('That email address is already in use.', 'error');
        else throw $e;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    header('Location: admin_users.php');
    exit;
}
$search = trim($_GET['q'] ?? '');
$params = [];
$sql = 'SELECT user_id,full_name,email,role,created_at FROM users';
if ($search !== '') {
    $sql .= ' WHERE full_name LIKE ? OR email LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like];
}
$sql .= ' ORDER BY created_at DESC LIMIT 300';
$query = $pdo->prepare($sql);
$query->execute($params);
$users = $query->fetchAll();
require 'includes/header.php';
require 'includes/admin_nav.php'; ?>
<div class="app-layout">
    <section class="app-main admin-main">
        <div class="page-top">
            <div><span class="eyebrow">ACCOUNT DIRECTORY</span>
                <h1>User <em>management.</em></h1>
                <p class="muted">Manage player accounts and explicitly authorized administrator roles.</p>
            </div>
        </div>
        <?php if ($f = take_flash()): ?><div class="alert <?= e($f[1]) ?>"><?= e($f[0]) ?></div><?php endif; ?>
        <details class="admin-add-panel">
            <summary class="btn btn-lime">＋ Add user</summary>
            <form method="post" class="admin-form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add"><label>Full name<input name="full_name" maxlength="100" required></label><label>Email<input type="email" name="email" required></label><label>Temporary password<input type="password" name="password" minlength="8" required></label><label>Role<select name="role">
                        <option value="player">Player</option>
                        <option value="admin">Admin (@admin.com only)</option>
                    </select></label><button class="btn btn-lime">Create account</button></form>
        </details>
        <form method="get" class="admin-filter"><input name="q" value="<?= e($search) ?>" placeholder="Search name or email"><button class="btn btn-dark">Search</button><a class="text-link" href="admin_users.php">Clear</a></form>
        <div class="table-card">
            <div class="table-title">
                <h2>User accounts</h2><span><?= count($users) ?> records</span>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>NAME</th>
                            <th>EMAIL</th>
                            <th>ROLE</th>
                            <th>CREATED</th>
                            <th>MANAGE</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($users as $user): ?><tr>
                                <td><strong><?= e($user['full_name']) ?></strong></td>
                                <td><?= e($user['email']) ?></td>
                                <td><span class="status <?= $user['role'] === 'admin' ? 'open' : 'pending' ?>"><?= e(ucfirst($user['role'])) ?></span></td>
                                <td><?= e(date('M j, Y', strtotime($user['created_at']))) ?></td>
                                <td class="admin-row-actions">
                                    <details>
                                        <summary class="link-button">Edit</summary>
                                        <form method="post" class="admin-edit-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>"><label>Name<input name="full_name" value="<?= e($user['full_name']) ?>" maxlength="100" required></label><label>Email<input type="email" name="email" value="<?= e($user['email']) ?>" required></label><label>Role<select name="role">
                                                    <option value="player" <?= $user['role'] === 'player' ? 'selected' : '' ?>>Player</option>
                                                    <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                                </select></label><button class="btn btn-lime btn-small">Save</button></form>
                                    </details><?php if ((int)$user['user_id'] !== (int)$_SESSION['admin_id']): ?><form method="post" data-confirm="Delete this account? Booking and payment records will be retained."><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>"><button class="link-button">Delete</button></form><?php endif; ?>
                                </td>
                            </tr><?php endforeach; ?><?php if (!$users): ?><tr>
                                <td colspan="5" class="empty-state">No users match your search.</td>
                            </tr><?php endif; ?></tbody>
                </table>
            </div>
        </div>
    </section>
</div>
<?php require 'includes/footer.php'; ?>