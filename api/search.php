<?php
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: ' . APP_URL);

$keyword  = trim(get('q'));
$category = get('category');
$city     = trim(get('city'));
$date     = get('date');
$minPrice = (float)get('min_price');
$maxPrice = (float)get('max_price');
$sortBy   = get('sort', 'rating');
$page     = max(1, (int)get('page', 1));
$limit    = min(20, max(1, (int)get('limit', 12)));
$offset   = ($page - 1) * $limit;

$where  = ['pp.is_approved = 1'];
$params = [];

if ($keyword) {
    $where[] = '(u.name LIKE ? OR pp.bio LIKE ? OR pp.tagline LIKE ? OR pp.specializations LIKE ?)';
    $kw = "%{$keyword}%";
    $params = array_merge($params, [$kw, $kw, $kw, $kw]);
}
if ($category && array_key_exists($category, PROVIDER_CATEGORIES)) {
    $where[] = 'pp.category = ?';
    $params[] = $category;
}
if ($city) {
    $where[] = '(pp.city LIKE ? OR pp.region LIKE ?)';
    $params[] = "%{$city}%";
    $params[] = "%{$city}%";
}
if ($minPrice > 0) { $where[] = 'pp.base_rate >= ?'; $params[] = $minPrice; }
if ($maxPrice > 0) { $where[] = 'pp.base_rate <= ?'; $params[] = $maxPrice; }
if ($date) {
    $where[] = 'pp.id NOT IN (SELECT provider_id FROM provider_availability WHERE avail_date = ? AND is_available = 0)';
    $params[] = $date;
}

$whereStr = implode(' AND ', $where);
$orderBy  = match($sortBy) {
    'price_asc'  => 'pp.base_rate ASC',
    'price_desc' => 'pp.base_rate DESC',
    'newest'     => 'pp.created_at DESC',
    'reviews'    => 'pp.total_reviews DESC',
    default      => 'pp.rating DESC, pp.total_reviews DESC',
};

$total = db()->count('provider_profiles pp JOIN users u ON u.id = pp.user_id', $whereStr, $params);

$providers = db()->fetchAll(
    "SELECT pp.id, pp.category, pp.city, pp.region, pp.tagline, pp.base_rate, pp.rate_type,
            pp.rating, pp.total_reviews, pp.total_bookings, pp.is_featured, pp.cover_image,
            u.name, u.avatar
     FROM provider_profiles pp JOIN users u ON u.id = pp.user_id
     WHERE {$whereStr}
     ORDER BY {$orderBy}
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

// Format output
$results = array_map(function($p) {
    return [
        'id'            => (int)$p['id'],
        'name'          => $p['name'],
        'category'      => $p['category'],
        'category_label'=> categoryLabel($p['category'], $p['subcategory'] ?? null),
        'category_icon' => categoryIcon($p['category'], $p['subcategory'] ?? null),
        'city'          => $p['city'],
        'region'        => $p['region'],
        'tagline'       => $p['tagline'],
        'base_rate'     => $p['base_rate'] ? (float)$p['base_rate'] : null,
        'rate_type'     => $p['rate_type'],
        'rating'        => (float)$p['rating'],
        'total_reviews' => (int)$p['total_reviews'],
        'total_bookings'=> (int)$p['total_bookings'],
        'is_featured'   => (bool)$p['is_featured'],
        'avatar_url'    => avatarUrl($p['avatar'], $p['name']),
        'cover_url'     => $p['cover_image'] ? coverUrl($p['cover_image']) : null,
        'profile_url'   => APP_URL . '/client/provider-profile.php?id=' . $p['id'],
    ];
}, $providers);

echo json_encode([
    'success'  => true,
    'total'    => $total,
    'page'     => $page,
    'limit'    => $limit,
    'pages'    => (int)ceil($total / $limit),
    'results'  => $results,
    'query'    => [
        'keyword'  => $keyword,
        'category' => $category,
        'city'     => $city,
        'date'     => $date,
        'sort'     => $sortBy,
    ],
]);
