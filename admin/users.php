<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $userId = (int)post('user_id');
    $action = post('action');
    if ($userId) {
        if ($action === 'toggle_active') {
            $u = db()->fetch('SELECT is_active FROM users WHERE id = ?', [$userId]);
            if ($u) {
                $rows = db()->update('UPDATE users SET is_active = ? WHERE id = ?', [$u['is_active'] ? 0 : 1, $userId]);
                if ($rows > 0) {
                    flash('success', 'User status updated.');
                } else {
                    flash('danger', 'Failed to update user status.');
                }
            } else {
                flash('danger', 'User not found.');
            }
        }
        if ($action === 'delete') {
            $rows = db()->update('DELETE FROM users WHERE id = ? AND role != ?', [$userId, 'admin']);
            if ($rows > 0) {
                flash('success', 'User deleted.');
            } else {
                flash('danger', 'User could not be deleted. Admin accounts cannot be removed here.');
            }
        }
    }
    redirect(APP_URL . '/admin/users.php?' . http_build_query(array_diff_key($_GET, [])));
}

$role   = get('role', 'all');
$search = trim(get('q'));
$status = get('status', 'all');
$page   = max(1, (int)get('page', 1));

$where  = ["u.role != 'admin'"];
$params = [];
if ($role !== 'all' && in_array($role, ['client','provider'])) { $where[] = 'u.role = ?'; $params[] = $role; }
if ($status === 'active')   { $where[] = 'u.is_active = 1'; }
if ($status === 'inactive') { $where[] = 'u.is_active = 0'; }
if ($search) {
    $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $s = "%{$search}%"; $params = array_merge($params, [$s,$s,$s]);
}

$whereStr  = implode(' AND ', $where);
$total     = db()->count('users u', $whereStr, $params);
$paginData = paginate($total, 20, $page, APP_URL . '/admin/users.php?' . http_build_query(array_diff_key($_GET, ['page'=>''])));

$users = db()->fetchAll(
    "SELECT u.*,
            (SELECT COUNT(*) FROM bookings WHERE client_id = u.id) AS booking_count,
            (SELECT id FROM provider_profiles WHERE user_id = u.id) AS provider_profile_id
     FROM users u WHERE {$whereStr}
     ORDER BY u.created_at DESC LIMIT 20 OFFSET " . $paginData['offset'],
    $params
);

$isDashboard = true;
$pageTitle   = 'User Management';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>User Management</h2><p>View and moderate all <?= number_format($total) ?> platform users.</p></div>
</div>

<div class="card mb-20">
  <div class="card-body" style="padding:16px;">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
      <div style="flex:1;min-width:200px;">
        <div class="input-group">
          <i class="fa fa-search input-group-icon"></i>
          <input type="text" name="q" class="form-control" placeholder="Name, email or phone…" value="<?= clean($search) ?>">
        </div>
      </div>
      <select name="role" class="form-control" style="width:140px;">
        <option value="all" <?= $role==='all'?'selected':'' ?>>All Roles</option>
        <option value="client" <?= $role==='client'?'selected':'' ?>>Clients</option>
        <option value="provider" <?= $role==='provider'?'selected':'' ?>>Providers</option>
      </select>
      <select name="status" class="form-control" style="width:140px;">
        <option value="all" <?= $status==='all'?'selected':'' ?>>All Status</option>
        <option value="active" <?= $status==='active'?'selected':'' ?>>Active</option>
        <option value="inactive" <?= $status==='inactive'?'selected':'' ?>>Suspended</option>
      </select>
      <button type="submit" class="btn btn-primary">Filter</button>
      <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-ghost">Reset</a>
    </form>
  </div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>User</th><th>Email</th><th>Role</th><th>Bookings</th><th>Joined</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
      <?php if (empty($users)): ?>
      <tr><td colspan="7" style="text-align:center;padding:40px;color:var(--muted);">No users found.</td></tr>
      <?php else: ?>
      <?php foreach ($users as $u): ?>
      <tr>
        <td>
          <div style="display:flex;align-items:center;gap:10px;">
            <img src="<?= avatarUrl($u['avatar'],$u['name']) ?>" style="width:38px;height:38px;border-radius:50%;object-fit:cover;">
            <div>
              <div style="font-weight:600;font-size:.88rem;"><?= clean($u['name']) ?></div>
              <?php if ($u['phone']): ?><div style="font-size:.75rem;color:var(--muted);"><?= clean($u['phone']) ?></div><?php endif; ?>
            </div>
          </div>
        </td>
        <td style="font-size:.85rem;"><?= clean($u['email']) ?></td>
        <td><span class="badge badge-<?= $u['role']==='provider'?'secondary':'info' ?>"><?= ucfirst($u['role']) ?></span></td>
        <td style="font-size:.88rem;"><?= $u['booking_count'] ?></td>
        <td style="font-size:.8rem;color:var(--muted);"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
        <td><?= $u['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-danger">Suspended</span>' ?></td>
        <td>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <?php if ($u['role']==='provider' && $u['provider_profile_id']): ?>
            <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $u['provider_profile_id'] ?>" class="btn btn-ghost btn-sm" target="_blank">Profile</a>
            <?php endif; ?>
            <form method="POST" style="display:inline;" onsubmit="return confirm('<?= $u['is_active']?'Suspend':'Activate' ?> this user?')">
              <?= csrfField() ?>
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="hidden" name="action" value="toggle_active">
              <button type="submit" class="btn btn-<?= $u['is_active']?'warning':'success' ?> btn-sm"><?= $u['is_active']?'Suspend':'Activate' ?></button>
            </form>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Permanently delete this user and all their data?')">
              <?= csrfField() ?>
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="hidden" name="action" value="delete">
              <button type="submit" class="btn btn-danger btn-sm"><i class="fa fa-trash"></i></button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?= renderPagination($paginData) ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
