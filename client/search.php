<?php
require_once __DIR__ . '/../includes/functions.php';

$category  = get('category');
$city      = trim(get('city'));
$minPrice  = (float)get('min_price');
$maxPrice  = (float)get('max_price');
$date      = get('date');
$keyword   = trim(get('q'));
$subcategory = get('subcategory');
$sortBy    = get('sort', 'rating');
$page      = max(1, (int)get('page', 1));

// Build WHERE
$where  = ['pp.is_approved = 1'];
$params = [];

if ($category && array_key_exists($category, PROVIDER_CATEGORIES)) {
    $where[] = 'pp.category = ?';
    $params[] = $category;
}
// Add subcategory filter only if specifically selected
if ($category === 'performance_group' && $subcategory && array_key_exists($subcategory, PERFORMANCE_GROUP_SUBCATEGORIES)) {
    try {
        db()->update("ALTER TABLE provider_profiles ADD COLUMN IF NOT EXISTS subcategory ENUM('dancers','artists','comedians') NULL AFTER category");
    } catch (Exception $e) {
        // Column might already exist, ignore error
    }
    $where[] = '(pp.subcategory = ? OR pp.subcategory IS NULL)';
    $params[] = $subcategory;
}
if ($city) {
    $where[] = '(pp.city LIKE ? OR pp.region LIKE ?)';
    $params[] = "%{$city}%";
    $params[] = "%{$city}%";
}
if ($minPrice > 0) { $where[] = 'pp.base_rate >= ?'; $params[] = $minPrice; }
if ($maxPrice > 0) { $where[] = 'pp.base_rate <= ?'; $params[] = $maxPrice; }
if ($keyword) {
    $where[] = '(u.name LIKE ? OR pp.bio LIKE ? OR pp.tagline LIKE ? OR pp.specializations LIKE ?)';
    $kw = "%{$keyword}%";
    $params = array_merge($params, [$kw, $kw, $kw, $kw]);
}
if ($date) {
    // Exclude providers who are blocked on this date
    $where[] = 'pp.id NOT IN (SELECT provider_id FROM provider_availability WHERE avail_date = ? AND is_available = 0)';
    $params[] = $date;
}
$hasPackages = get('has_packages');
if ($hasPackages === '1') {
    $where[] = 'pp.id IN (SELECT provider_id FROM provider_packages WHERE is_active = 1)';
}

$whereStr = implode(' AND ', $where);
$orderBy  = match($sortBy) {
    'price_asc'  => 'pp.base_rate ASC',
    'price_desc' => 'pp.base_rate DESC',
    'newest'     => 'pp.created_at DESC',
    default      => 'pp.rating DESC, pp.total_reviews DESC',
};

$total     = db()->count('provider_profiles pp JOIN users u ON u.id = pp.user_id', $whereStr, $params);
$paginData = paginate($total, ITEMS_PER_PAGE, $page, APP_URL . '/client/search.php');

$providers = db()->fetchAll(
    "SELECT pp.*, u.name, u.avatar,
            (SELECT COUNT(*) FROM provider_packages WHERE provider_id = pp.id AND is_active = 1) as package_count
     FROM provider_profiles pp
     JOIN users u ON u.id = pp.user_id
     WHERE {$whereStr}
     ORDER BY {$orderBy}
     LIMIT " . ITEMS_PER_PAGE . " OFFSET " . $paginData['offset'],
    $params
);

// Cities for filter
$cities = db()->fetchAll("SELECT DISTINCT city FROM provider_profiles WHERE city IS NOT NULL AND city != '' ORDER BY city LIMIT 50");

$pageTitle = 'Search Providers';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Search Hero -->
<div class="search-hero">
  <div class="container">
    <h2>Find Your Perfect Entertainment</h2>
    <form id="searchForm" action="" method="GET" class="search-bar-full">
      <select name="category" class="form-control" style="max-width:190px;">
        <option value="">All Categories</option>
        <?php foreach (PROVIDER_CATEGORIES as $key => $cat): ?>
        <option value="<?= $key ?>" <?= $category === $key ? 'selected' : '' ?>><?= $cat['icon'] ?> <?= $cat['label'] ?></option>
        <?php endforeach; ?>
      </select>
      <select name="subcategory" class="form-control" style="max-width:170px;">
        <option value="">All Group Types</option>
        <?php foreach (PERFORMANCE_GROUP_SUBCATEGORIES as $key => $subcat): ?>
        <option value="<?= $key ?>" <?= $subcategory === $key ? 'selected' : '' ?>><?= $subcat['icon'] ?> <?= $subcat['label'] ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="q" class="form-control" placeholder="🔍 Search keyword…" value="<?= clean($keyword) ?>">
      <input type="text" name="city" class="form-control" placeholder="📍 City" value="<?= clean($city) ?>">
      <input type="date" name="date" class="form-control" style="max-width:160px;" value="<?= clean($date) ?>" min="<?= date('Y-m-d') ?>">
      <button type="submit" class="btn btn-secondary"><i class="fa fa-search"></i> Search</button>
    </form>
  </div>
</div>

<div class="container">
  <div class="search-layout">
    <!-- Filters Sidebar -->
    <aside class="search-filters">
      <h4 style="margin-bottom:20px;">Filters</h4>

      <div class="filter-group">
        <h5>Category</h5>
        <?php foreach (PROVIDER_CATEGORIES as $key => $cat): ?>
        <div class="filter-option">
          <input type="radio" name="category" id="cat_<?= $key ?>" value="<?= $key ?>" form="filterForm" <?= $category === $key ? 'checked' : '' ?>>
          <label for="cat_<?= $key ?>"><?= $cat['icon'] ?> <?= $cat['label'] ?></label>
        </div>
        <?php endforeach; ?>
        <?php if ($category): ?>
        <a href="?<?= http_build_query(array_diff_key($_GET, ['category'=>''])) ?>" style="font-size:.82rem;margin-top:6px;display:block;">Clear</a>
        <?php endif; ?>
      </div>

      <div class="filter-group">
        <h5>Location</h5>
        <select name="city" form="filterForm" class="form-control" style="font-size:.85rem;">
          <option value="">Any City</option>
          <?php foreach ($cities as $c): ?>
          <option value="<?= clean($c['city']) ?>" <?= $city === $c['city'] ? 'selected' : '' ?>><?= clean($c['city']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="filter-group">
        <h5>Price Range (TZS)</h5>
        <div class="price-range">
          <input type="number" name="min_price" class="form-control" placeholder="Min" value="<?= $minPrice ?: '' ?>" form="filterForm" min="0">
          <input type="number" name="max_price" class="form-control" placeholder="Max" value="<?= $maxPrice ?: '' ?>" form="filterForm" min="0">
        </div>
      </div>

      <div class="filter-group">
        <h5>Availability Date</h5>
        <input type="date" name="date" class="form-control" value="<?= clean($date) ?>" form="filterForm" min="<?= date('Y-m-d') ?>">
      </div>

      <div class="filter-group">
        <h5>Packages</h5>
        <div class="filter-option">
          <input type="checkbox" name="has_packages" id="has_packages" value="1" form="filterForm" <?= $hasPackages === '1' ? 'checked' : '' ?>>
          <label for="has_packages">Has packages uploaded</label>
        </div>
      </div>

      <div class="filter-group">
        <h5>Sort By</h5>
        <select name="sort" form="filterForm" class="form-control" style="font-size:.85rem;">
          <option value="rating" <?= $sortBy === 'rating' ? 'selected' : '' ?>>Highest Rated</option>
          <option value="price_asc" <?= $sortBy === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
          <option value="price_desc" <?= $sortBy === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
          <option value="newest" <?= $sortBy === 'newest' ? 'selected' : '' ?>>Newest</option>
        </select>
      </div>

      <form id="filterForm" method="GET" action="">
        <input type="hidden" name="q" value="<?= clean($keyword) ?>">
        <button type="submit" class="btn btn-primary btn-block">Apply Filters</button>
        <a href="<?= APP_URL ?>/client/search.php" class="btn btn-ghost btn-block mt-8">Reset All</a>
      </form>
    </aside>

    <!-- Results -->
    <div>
      <div class="search-results-header">
        <h3><?= $total ?> provider<?= $total !== 1 ? 's' : '' ?> found<?= $keyword ? " for \"" . clean($keyword) . "\"" : '' ?><?= $city ? " in " . clean($city) : '' ?></h3>
      </div>

      <?php if (empty($providers)): ?>
      <div class="empty-state card">
        <i class="fa fa-search"></i>
        <h4>No providers found</h4>
        <p>Try adjusting your search filters or browse all categories.</p>
        <a href="<?= APP_URL ?>/client/search.php" class="btn btn-outline mt-16">Clear Filters</a>
      </div>
      <?php else: ?>
      <div class="provider-grid">
        <?php foreach ($providers as $p): ?>
        <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $p['id'] ?>" style="text-decoration:none;">
          <div class="provider-card">
            <div class="provider-card-cover" style="background:<?= categoryColor($p['category']) ?>22;">
              <?php if ($p['cover_image']): ?>
              <img src="<?= coverUrl($p['cover_image']) ?>" alt="cover" loading="lazy">
              <?php endif; ?>
              <span class="provider-cat-badge"><?= categoryIcon($p['category'], $p['subcategory'] ?? null) ?> <?= categoryLabel($p['category'], $p['subcategory'] ?? null) ?></span>
              <?php if ($p['is_featured']): ?><span class="featured-badge">⭐ Featured</span><?php endif; ?>
              <?php if ($p['package_count'] > 0): ?><span class="package-badge">📦 <?= $p['package_count'] ?> Package<?= $p['package_count'] > 1 ? 's' : '' ?></span><?php endif; ?>
              <?php if ($date): ?>
              <?php $isAvailable = !db()->fetch("SELECT COUNT(*) as count FROM provider_availability WHERE provider_id = ? AND avail_date = ? AND is_available = 0", [$p['id'], $date])['count']; ?>
              <?php if ($isAvailable): ?><span class="available-badge">✓ Available</span><?php else: ?><span class="unavailable-badge">✗ Unavailable</span><?php endif; ?>
              <?php endif; ?>
            </div>
            <div class="provider-card-body">
              <img src="<?= avatarUrl($p['avatar'], $p['name']) ?>" alt="<?= clean($p['name']) ?>" class="provider-card-avatar" loading="lazy">
              <div class="provider-card-name"><?= clean($p['name']) ?></div>
              <div class="provider-card-location"><i class="fa fa-map-marker-alt"></i> <?= clean($p['city'] ?? 'Tanzania') ?></div>
              <div class="provider-card-rating">
                <?= renderStars((float)$p['rating']) ?>
                <strong><?= number_format((float)$p['rating'], 1) ?></strong>
                <span>(<?= $p['total_reviews'] ?>)</span>
              </div>
              <?php if ($p['tagline']): ?>
              <p style="font-size:.83rem;color:var(--muted);margin-bottom:8px;"><?= clean(truncate($p['tagline'], 65)) ?></p>
              <?php endif; ?>
              <div class="provider-card-footer">
                <span class="btn btn-outline btn-sm">View →</span>
              </div>
            </div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>

      <?= renderPagination($paginData) ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
