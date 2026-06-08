<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'];
$action = get('action', 'list');

// ── GET: list reviews for a provider ────────────────────────────────────────
if ($method === 'GET') {
    $providerId = (int)get('provider_id');
    if (!$providerId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'provider_id required']);
        exit;
    }

    $page   = max(1, (int)get('page', 1));
    $limit  = min(50, max(1, (int)get('limit', 10)));
    $offset = ($page - 1) * $limit;

    $total   = db()->count('reviews', 'provider_id = ? AND is_approved = 1', [$providerId]);
    $reviews = db()->fetchAll(
        "SELECT r.id, r.overall_rating, r.professionalism_rating, r.quality_rating,
                r.punctuality_rating, r.value_rating, r.comment, r.provider_response,
                r.created_at, u.name AS client_name, u.avatar AS client_avatar
         FROM reviews r JOIN users u ON u.id = r.client_id
         WHERE r.provider_id = ? AND r.is_approved = 1
         ORDER BY r.created_at DESC
         LIMIT {$limit} OFFSET {$offset}",
        [$providerId]
    );

    $summary = db()->fetch(
        "SELECT AVG(overall_rating) AS avg_overall, AVG(professionalism_rating) AS avg_prof,
                AVG(quality_rating) AS avg_quality, AVG(punctuality_rating) AS avg_punct,
                AVG(value_rating) AS avg_value, COUNT(*) AS total
         FROM reviews WHERE provider_id = ? AND is_approved = 1",
        [$providerId]
    );

    foreach ($reviews as &$r) {
        $r['client_avatar_url'] = avatarUrl($r['client_avatar'], $r['client_name']);
        $r['time_ago']          = timeAgo($r['created_at']);
        $r['overall_rating']    = (float)$r['overall_rating'];
    }

    echo json_encode([
        'success' => true,
        'total'   => $total,
        'page'    => $page,
        'pages'   => (int)ceil($total / $limit),
        'summary' => [
            'avg_overall' => round((float)$summary['avg_overall'], 2),
            'avg_prof'    => round((float)$summary['avg_prof'], 2),
            'avg_quality' => round((float)$summary['avg_quality'], 2),
            'avg_punct'   => round((float)$summary['avg_punct'], 2),
            'avg_value'   => round((float)$summary['avg_value'], 2),
            'total'       => (int)$summary['total'],
        ],
        'reviews' => $reviews,
    ]);
    exit;
}

// ── POST: submit review ──────────────────────────────────────────────────────
if ($method === 'POST') {
    verifyCsrf();
    if (!isLoggedIn() || !isClient()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Must be logged in as a client']);
        exit;
    }

    $user   = currentUser();
    $raw    = file_get_contents('php://input');
    $data   = json_decode($raw, true) ?: $_POST;

    $bookingId = (int)($data['booking_id'] ?? 0);
    $overall   = (int)($data['overall_rating'] ?? 0);
    $prof      = (int)($data['professionalism_rating'] ?? 0) ?: null;
    $qual      = (int)($data['quality_rating'] ?? 0) ?: null;
    $punct     = (int)($data['punctuality_rating'] ?? 0) ?: null;
    $val       = (int)($data['value_rating'] ?? 0) ?: null;
    $comment   = trim($data['comment'] ?? '');

    if (!$bookingId || $overall < 1 || $overall > 5) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'booking_id and overall_rating (1–5) are required']);
        exit;
    }

    $booking = db()->fetch(
        "SELECT * FROM bookings WHERE id = ? AND client_id = ? AND status = 'completed'",
        [$bookingId, $user['id']]
    );
    if (!$booking) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Booking not found or not completed']);
        exit;
    }

    if (db()->fetch('SELECT id FROM reviews WHERE booking_id = ?', [$bookingId])) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Review already submitted for this booking']);
        exit;
    }

    $reviewId = db()->insert(
        "INSERT INTO reviews (booking_id, client_id, provider_id, overall_rating,
          professionalism_rating, quality_rating, punctuality_rating, value_rating, comment)
         VALUES (?,?,?,?,?,?,?,?,?)",
        [$bookingId, $user['id'], $booking['provider_id'], $overall, $prof, $qual, $punct, $val, $comment ?: null]
    );

    // Recalculate provider average
    $avg = db()->fetch(
        'SELECT AVG(overall_rating) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE provider_id = ? AND is_approved = 1',
        [$booking['provider_id']]
    );
    db()->update('UPDATE provider_profiles SET rating = ?, total_reviews = ? WHERE id = ?',
        [round($avg['avg_r'], 2), $avg['cnt'], $booking['provider_id']]);

    // Notify provider
    $pu = db()->fetch('SELECT user_id FROM provider_profiles WHERE id = ?', [$booking['provider_id']]);
    if ($pu) createNotification($pu['user_id'], NOTIF_REVIEW, 'New Review Received',
        "{$user['name']} left you a {$overall}-star review!",
        APP_URL . '/provider/bookings.php');

    echo json_encode([
        'success'   => true,
        'review_id' => $reviewId,
        'message'   => 'Review submitted successfully',
    ]);
    exit;
}

// ── PUT/PATCH: provider responds to review ───────────────────────────────────
if ($method === 'PUT' || $method === 'PATCH') {
    verifyCsrf();
    if (!isLoggedIn() || !isProvider()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Must be logged in as a provider']);
        exit;
    }

    $user    = currentUser();
    $raw     = file_get_contents('php://input');
    $data    = json_decode($raw, true) ?: [];
    $reviewId = (int)($data['review_id'] ?? 0);
    $response = trim($data['response'] ?? '');

    if (!$reviewId || !$response) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'review_id and response required']);
        exit;
    }

    $profile = getProviderProfile((int)$user['id']);
    if (!$profile) { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Provider profile not found']); exit; }

    $review = db()->fetch('SELECT * FROM reviews WHERE id = ? AND provider_id = ?', [$reviewId, $profile['id']]);
    if (!$review) { http_response_code(404); echo json_encode(['success'=>false,'message'=>'Review not found']); exit; }

    db()->update('UPDATE reviews SET provider_response = ? WHERE id = ?', [$response, $reviewId]);

    echo json_encode(['success' => true, 'message' => 'Response posted successfully']);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed']);
