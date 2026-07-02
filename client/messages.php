<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user      = currentUser();
$userId    = (int)$user['id'];
$activeBookingId = (int)get('booking_id');

// All conversations (distinct booking_ids where this user is involved)
$conversations = db()->fetchAll(
    "SELECT b.id AS booking_id, b.booking_ref, b.event_title, b.booking_status,
            u.name AS other_name, u.avatar AS other_avatar, pp.category,
            (SELECT message FROM messages WHERE booking_id = b.id ORDER BY created_at DESC LIMIT 1) AS last_msg,
            (SELECT created_at FROM messages WHERE booking_id = b.id ORDER BY created_at DESC LIMIT 1) AS last_time,
            (SELECT COUNT(*) FROM messages WHERE booking_id = b.id AND receiver_id = ? AND is_read = 0) AS unread_count
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.client_id = ? AND EXISTS (SELECT 1 FROM messages WHERE booking_id = b.id)
     ORDER BY last_time DESC",
    [$userId, $userId]
);

// If provider_id passed (new conversation), find or pick a booking
if (!$activeBookingId && get('provider_id')) {
    $pb = db()->fetch(
        "SELECT id FROM bookings WHERE client_id = ? AND provider_id = ? ORDER BY created_at DESC LIMIT 1",
        [$userId, (int)get('provider_id')]
    );
    if ($pb) $activeBookingId = $pb['id'];
}

$activeConv  = null;
$chatMessages = [];
if ($activeBookingId) {
    $activeConv = db()->fetch(
        "SELECT b.*, u.name AS other_name, u.avatar AS other_avatar, u.id AS other_user_id, pp.category
         FROM bookings b
         JOIN provider_profiles pp ON pp.id = b.provider_id
         JOIN users u ON u.id = pp.user_id
         WHERE b.id = ? AND b.client_id = ?",
        [$activeBookingId, $userId]
    );
    if ($activeConv) {
        $chatMessages = db()->fetchAll(
            "SELECT m.*, u.name AS sender_name FROM messages m
             JOIN users u ON u.id = m.sender_id
             WHERE m.booking_id = ? ORDER BY m.created_at ASC",
            [$activeBookingId]
        );
        db()->update('UPDATE messages SET is_read = 1 WHERE booking_id = ? AND receiver_id = ?', [$activeBookingId, $userId]);
    }
}

// Send message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $activeConv) {
    verifyCsrf();
    $msg = trim(post('message_text'));
    if ($msg) {
        db()->insert('INSERT INTO messages (booking_id, sender_id, receiver_id, message) VALUES (?,?,?,?)',
            [$activeBookingId, $userId, $activeConv['other_user_id'], $msg]);
        createNotification($activeConv['other_user_id'], NOTIF_MESSAGE, 'New Message',
            "{$user['name']} sent you a message.", APP_URL . '/provider/booking-detail.php?id=' . $activeBookingId);
        redirect(APP_URL . '/client/messages.php?booking_id=' . $activeBookingId);
    }
}

$isDashboard = true;
$pageTitle   = 'Messages';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Messages</h2><p>Communicate with entertainment providers about your bookings.</p></div>
</div>

<div class="messages-layout" style="height:calc(100vh - 200px);min-height:400px;">
  <!-- Conversation list -->
  <div class="conversation-list">
    <?php if (empty($conversations)): ?>
    <div class="empty-state" style="padding:24px;"><i class="fa fa-comments" style="font-size:1.5rem;display:block;margin-bottom:8px;opacity:.4;"></i><p style="font-size:.85rem;">No conversations yet.</p></div>
    <?php else: ?>
    <?php foreach ($conversations as $conv): ?>
    <a href="<?= APP_URL ?>/client/messages.php?booking_id=<?= $conv['booking_id'] ?>" style="text-decoration:none;">
      <div class="conversation-item <?= $activeBookingId == $conv['booking_id'] ? 'active' : '' ?>">
        <img src="<?= avatarUrl($conv['other_avatar'], $conv['other_name']) ?>" class="conv-avatar" alt="">
        <div style="flex:1;min-width:0;">
          <div style="display:flex;justify-content:space-between;align-items:baseline;">
            <span class="conv-name"><?= clean($conv['other_name']) ?></span>
            <span class="conv-time"><?= $conv['last_time'] ? timeAgo($conv['last_time']) : '' ?></span>
          </div>
          <div style="font-size:.75rem;color:var(--muted);margin-bottom:2px;"><?= clean(truncate($conv['event_title'], 25)) ?> · <?= statusBadge($conv['status']) ?></div>
          <div class="conv-preview"><?= clean($conv['last_msg'] ?? 'No messages yet') ?></div>
        </div>
        <?php if ($conv['unread_count'] > 0): ?>
        <div class="conv-unread" style="width:18px;height:18px;font-size:.7rem;display:flex;align-items:center;justify-content:center;color:#fff;"><?= $conv['unread_count'] ?></div>
        <?php endif; ?>
      </div>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Chat Area -->
  <div class="chat-area">
    <?php if ($activeConv): ?>
    <div class="chat-header">
      <img src="<?= avatarUrl($activeConv['other_avatar'], $activeConv['other_name']) ?>" style="width:38px;height:38px;border-radius:50%;object-fit:cover;">
      <div>
        <div style="font-weight:700;"><?= clean($activeConv['other_name']) ?></div>
        <div style="font-size:.78rem;color:var(--muted);"><?= categoryLabel($activeConv['category']) ?> · Booking <?= clean($activeConv['booking_ref']) ?> · <?= statusBadge($activeConv['booking_status']) ?></div>
      </div>
      <a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $activeBookingId ?>" class="btn btn-ghost btn-sm" style="margin-left:auto;">View Booking</a>
    </div>

    <div class="chat-messages" data-booking-id="<?= $activeBookingId ?>">
      <?php if (empty($chatMessages)): ?>
      <div class="empty-state" style="margin:auto;"><i class="fa fa-comments"></i><h4>Start the conversation</h4><p>Send a message to discuss your event details.</p></div>
      <?php else: ?>
      <?php foreach ($chatMessages as $m): ?>
      <div class="msg-bubble <?= $m['sender_id'] == $userId ? 'sent' : 'recv' ?>" data-id="<?= $m['id'] ?>">
        <div class="msg-text"><?= nl2br(clean($m['message'])) ?></div>
        <div class="msg-time"><?= timeAgo($m['created_at']) ?></div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form class="chat-input" method="POST">
      <?= csrfField() ?>
      <textarea name="message_text" placeholder="Type a message… (Enter to send, Shift+Enter for new line)" required></textarea>
      <button type="submit" class="btn btn-primary btn-icon"><i class="fa fa-paper-plane"></i></button>
    </form>

    <?php else: ?>
    <div class="chat-area" style="flex:1;display:flex;align-items:center;justify-content:center;">
      <div class="empty-state">
        <i class="fa fa-comment-dots"></i>
        <h4>Select a conversation</h4>
        <p>Choose a booking from the list to view messages, or make a new booking to start chatting.</p>
        <a href="<?= APP_URL ?>/client/search.php" class="btn btn-primary mt-16">Find Providers</a>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
