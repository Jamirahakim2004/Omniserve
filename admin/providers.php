<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

// Quick actions via GET (approve / feature / reject)
if (get('action') && get('id') && get('csrf') === csrfToken()) {
    $pid    = (int)get('id');
    $action = get('action');
    if ($action === 'approve') {
        db()->update('UPDATE provider_profiles SET is_approved = 1 WHERE id = ?', [$pid]);
        $pu = db()->fetch('SELECT u.id, u.name FROM provider_profiles pp JOIN users u ON u.id = pp.user_id WHERE pp.id = ?', [$pid]);
        if ($pu) createNotification($pu['id'], NOTIF_APPROVAL, 'Profile Approved! 🎉',
            "Congratulations {$pu['name']}! Your provider profile has been approved. You're now visible to clients.",
            APP_URL . '/provider/dashboard.php');
        flash('success', 'Provider approved and notified.');
    } elseif ($action === 'reject') {
        db()->update('UPDATE provider_profiles SET is_approved = 0 WHERE id = ?', [$pid]);
        flash('info', 'Provider unapproved.');
    } elseif ($action === 'feature') {
        db()->update('UPDATE provider_profiles SET is_featured = NOT is_featured WHERE id = ?', [$pid]);
        flash('success', 'Featured status toggled.');
    }
    redirect(APP_URL . '/admin/providers.php?' . http_build_query(array_diff_key($_GET, ['action'=>'','id'=>'','csrf'=>''])));
}

$status   = get('status', 'all');
$category = get('category', '');
$search   = trim(get('q'));
$page     = max(1, (int)get('page', 1));

$where  = ['1=1'];
$params = [];
if ($status === 'pending')  { $where[] = 'pp.is_approved = 0'; }
if ($status === 'approved') { $where[] = 'pp.is_approved = 1'; }
if ($status === 'featured') { $where[] = 'pp.is_featured = 1'; }
if ($category && array_key_exists($category, PROVIDER_CATEGORIES)) { $where[] = 'pp.category = ?'; $params[] = $category; }
if ($search) { $where[] = '(u.name LIKE ? OR u.email LIKE ? OR pp.city LIKE ?)'; $s = "%{$search}%"; $params = array_merge($params, [$s,$s,$s]); }

$whereStr  = implode(' AND ', $where);
$total     = db()->count('provider_profiles pp JOIN users u ON u.id = pp.user_id', $whereStr, $params);
$paginData = paginate($total, 15, $page, APP_URL . '/admin/providers.php?' . http_build_query(array_diff_key($_GET, ['page'=>''])));

$providers = db()->fetchAll(
    "SELECT pp.*, u.name, u.email, u.avatar, u.is_active, u.created_at AS joined
     FROM provider_profiles pp JOIN users u ON u.id = pp.user_id
     WHERE {$whereStr}
     ORDER BY pp.created_at DESC
     LIMIT 15 OFFSET " . $paginData['offset'],
    $params
);

$counts = [
    'all'      => db()->count('provider_profiles', '1=1'),
    'pending'  => db()->count('provider_profiles', 'is_approved = 0'),
    'approved' => db()->count('provider_profiles', 'is_approved = 1'),
    'featured' => db()->count('provider_profiles', 'is_featured = 1'),
];

$isDashboard = true;
$pageTitle   = 'Provider Management';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Provider Management</h2><p>Review and approve entertainment provider profiles.</p></div>
</div>

<!-- Tabs -->
<div class="tabs mb-20">
  <?php foreach (['all'=>'All','pending'=>'Pending Approval','approved'=>'Approved','featured'=>'Featured'] as $s => $label): ?>
  <a href="?status=<?= $s ?>" class="tab-btn <?= $status===$s?'active':'' ?>" style="text-decoration:none;">
    <?= $label ?> <span class="badge badge-<?= $status===$s?'primary':'dark' ?>" style="font-size:.7rem;"><?= $counts[$s] ?></span>
  </a>
  <?php endforeach; ?>
</div>

<!-- Filters -->
<div class="card mb-20">
  <div class="card-body" style="padding:14px;">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;">
      <input type="hidden" name="status" value="<?= clean($status) ?>">
      <div style="flex:1;min-width:200px;">
        <div class="input-group">
          <i class="fa fa-search input-group-icon"></i>
          <input type="text" name="q" class="form-control" placeholder="Name, email or city…" value="<?= clean($search) ?>">
        </div>
      </div>
      <select name="category" class="form-control" style="width:180px;">
        <option value="">All Categories</option>
        <?php foreach (PROVIDER_CATEGORIES as $key => $cat): ?>
        <option value="<?= $key ?>" <?= $category===$key?'selected':'' ?>><?= $cat['icon'] ?> <?= $cat['label'] ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-primary">Filter</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>Provider</th><th>Category</th><th>Location</th><th>Rating</th><th>Bookings</th><th>Joined</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
      <?php if (empty($providers)): ?>
      <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--muted);">No providers found.</td></tr>
      <?php else: ?>
      <?php foreach ($providers as $p): ?>
      <tr>
        <td>
          <div style="display:flex;align-items:center;gap:10px;">
            <img src="<?= avatarUrl($p['avatar'],$p['name']) ?>" style="width:40px;height:40px;border-radius:50%;object-fit:cover;">
            <div>
              <div style="font-weight:600;font-size:.88rem;"><?= clean($p['name']) ?></div>
              <div style="font-size:.75rem;color:var(--muted);"><?= clean($p['email']) ?></div>
            </div>
          </div>
        </td>
        <td style="font-size:.85rem;"><?= categoryIcon($p['category'], $p['subcategory'] ?? null) ?> <?= categoryLabel($p['category'], $p['subcategory'] ?? null) ?></td>
        <td style="font-size:.85rem;"><?= clean($p['city'] ?? '—') ?></td>
        <td style="font-size:.85rem;"><?= renderStars((float)$p['rating']) ?> <?= number_format((float)$p['rating'],1) ?> (<?= $p['total_reviews'] ?>)</td>
        <td style="font-size:.88rem;"><?= $p['total_bookings'] ?></td>
        <td style="font-size:.8rem;color:var(--muted);"><?= date('d M Y', strtotime($p['joined'])) ?></td>
        <td>
          <?php if ($p['is_approved']): ?><span class="badge badge-success">Approved</span><?php else: ?><span class="badge badge-warning">Pending</span><?php endif; ?>
          <?php if ($p['is_featured']): ?><span class="badge badge-secondary" style="margin-left:4px;">⭐ Featured</span><?php endif; ?>
        </td>
        <td>
          <div style="display:flex;gap:5px;flex-wrap:wrap;">
            <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $p['id'] ?>" class="btn btn-ghost btn-sm" target="_blank">View</a>
            <?php if (!$p['is_approved']): ?>
            <a href="?action=approve&id=<?= $p['id'] ?>&csrf=<?= csrfToken() ?>&status=<?= $status ?>" class="btn btn-success btn-sm" onclick="return confirm('Approve this provider?')"><i class="fa fa-check"></i> Approve</a>
            <?php else: ?>
            <a href="?action=reject&id=<?= $p['id'] ?>&csrf=<?= csrfToken() ?>&status=<?= $status ?>" class="btn btn-warning btn-sm" onclick="return confirm('Revoke approval?')">Revoke</a>
            <?php endif; ?>
            <a href="?action=feature&id=<?= $p['id'] ?>&csrf=<?= csrfToken() ?>&status=<?= $status ?>" class="btn btn-outline btn-sm" title="Toggle Featured">⭐</a>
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
