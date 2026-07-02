<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user      = currentUser();
$profile   = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

$bookingId = (int)get('id');
$booking   = db()->fetch(
    "SELECT b.*, u.name AS client_name, u.avatar AS client_avatar, u.email AS client_email, u.phone AS client_phone, u.id AS client_user_id,
            pp.lipa_namba, pp.lipa_name
     FROM bookings b 
     JOIN users u ON u.id = b.client_id
     JOIN provider_profiles pp ON pp.id = b.provider_id
     WHERE b.id = ? AND b.provider_id = ?",
    [$bookingId, $pid]
);
if (!$booking) redirect(APP_URL . '/provider/bookings.php');

// Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'confirm' && $booking['booking_status'] === 'pending') {
        db()->update("UPDATE bookings SET booking_status = 'confirmed' WHERE id = ?", [$bookingId]);
        db()->update('UPDATE provider_profiles SET total_bookings = total_bookings + 1 WHERE id = ?', [$pid]);
        
        // Create consultation appointment
        $appointmentDate = date('Y-m-d', strtotime('+2 days'));
        $appointmentTime = '10:00:00';
        
        db()->insert(
            "INSERT INTO consultation_appointments 
            (booking_id, client_id, provider_id, appointment_date, appointment_time, appointment_type, status) 
            VALUES (?, ?, ?, ?, ?, 'physical', 'pending')",
            [$bookingId, $booking['client_user_id'], $pid, $appointmentDate, $appointmentTime]
        );
        
        createNotification($booking['client_user_id'], NOTIF_BOOKING_CONFIRM, 'Booking Confirmed! 🎉',
            "Your booking for \"{$booking['event_title']}\" has been confirmed!",
            APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        
        // Notify about consultation appointment
        createNotification($booking['client_user_id'], 'consultation_scheduled', 'Consultation Appointment Scheduled',
            "A consultation appointment has been scheduled for " . date('F j, Y', strtotime($appointmentDate)) . " at 10:00 AM.",
            APP_URL . '/client/appointment-detail.php?booking_id=' . $bookingId);
        
        createNotification($user['id'], 'consultation_scheduled', 'Consultation Appointment Scheduled',
            "A consultation appointment has been scheduled for " . date('F j, Y', strtotime($appointmentDate)) . " at 10:00 AM.",
            APP_URL . '/provider/appointment-detail.php?booking_id=' . $bookingId);
        
        flash('success', 'Booking confirmed! Consultation appointment has been scheduled.');
    }
    if ($action === 'decline' && $booking['booking_status'] === 'pending') {
        db()->update("UPDATE bookings SET booking_status = 'declined', cancelled_by = 'provider', cancellation_reason = ? WHERE id = ?",
            [trim(post('reason')), $bookingId]);
        createNotification($booking['client_user_id'], NOTIF_BOOKING_DECLINE, 'Booking Declined',
            "Your booking was declined.", APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        flash('info', 'Booking declined.');
    }
    if ($action === 'complete' && $booking['booking_status'] === 'confirmed') {
        db()->update("UPDATE bookings SET booking_status = 'completed' WHERE id = ?", [$bookingId]);
        createNotification($booking['client_user_id'], NOTIF_BOOKING_COMPLETE, 'Event Completed ✅',
            "Your event has been marked as completed. Please leave a review!",
            APP_URL . '/client/review.php?booking_id=' . $bookingId);
        flash('success', 'Event marked as completed!');
    }
    if ($action === 'respond_review') {
        $reviewId = (int)post('review_id');
        $response = trim(post('response'));
        if ($reviewId && $response) {
            db()->update('UPDATE reviews SET provider_response = ? WHERE id = ? AND provider_id = ?',
                [$response, $reviewId, $pid]);
            flash('success', 'Response posted.');
        }
        redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
    }
    if ($action === 'message') {
        $msg = trim(post('message_text'));
        if ($msg) {
            db()->insert('INSERT INTO messages (booking_id, sender_id, receiver_id, message) VALUES (?,?,?,?)',
                [$bookingId, $user['id'], $booking['client_user_id'], $msg]);
            createNotification($booking['client_user_id'], NOTIF_MESSAGE, 'New Message',
                "{$user['name']} sent a message.", APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        }
    }
    redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
}

$messages = db()->fetchAll(
    "SELECT m.*, u.name AS sender_name FROM messages m JOIN users u ON u.id = m.sender_id
     WHERE m.booking_id = ? ORDER BY m.created_at ASC",
    [$bookingId]
);
db()->update('UPDATE messages SET is_read = 1 WHERE booking_id = ? AND receiver_id = ?', [$bookingId, $user['id']]);

$payment = db()->fetch('SELECT * FROM payments WHERE booking_id = ? ORDER BY created_at DESC LIMIT 1', [$bookingId]);
$review  = db()->fetch('SELECT * FROM reviews WHERE booking_id = ?', [$bookingId]);

$isDashboard = true;
$pageTitle   = 'Booking ' . $booking['booking_ref'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Booking <code><?= clean($booking['booking_ref']) ?></code></h2>
    <p>From <?= clean($booking['client_name']) ?> · <?= statusBadge($booking['booking_status']) ?></p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/provider/bookings.php" class="btn btn-ghost"><i class="fa fa-arrow-left"></i> All Bookings</a>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 300px;gap:24px;" class="detail-grid">
  <div>
    <!-- Event info -->
    <div class="card mb-16">
      <div class="card-header"><h4>📅 Event Information</h4></div>
      <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
          <div><div style="font-size:.75rem;color:var(--muted);">Booking Reference</div><div style="font-weight:600;"><?= clean($booking['booking_ref']) ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Event</div><div style="font-weight:600;"><?= clean($booking['event_title']) ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Type</div><div style="font-weight:600;"><?= clean($booking['event_type'] ?: '—') ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Date</div><div style="font-weight:600;"><?= dateHuman($booking['event_date']) ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Time</div><div style="font-weight:600;"><?= timeHuman($booking['event_time']) ?> · <?= $booking['event_duration'] ?>hr</div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Location</div><div style="font-weight:600;"><?= clean($booking['event_location']) ?></div></div>
          <?php if ($booking['agreed_price']): ?>
          <div><div style="font-size:.75rem;color:var(--muted);">Agreed Price</div><div style="font-size:1.2rem;font-weight:800;color:var(--primary);"><?= money((float)$booking['agreed_price']) ?></div></div>
          <?php endif; ?>
          <?php if ($booking['requirements']): ?>
          <div style="grid-column:1/-1;">
            <div style="font-size:.75rem;color:var(--muted);">Client Requirements</div>
            <div style="font-size:.9rem;line-height:1.7;background:var(--light);padding:12px;border-radius:var(--radius-sm);margin-top:4px;"><?= nl2br(clean($booking['requirements'])) ?></div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Status Timeline -->
    <div class="card mb-16">
      <div class="card-header"><h4>📋 Status Timeline</h4></div>
      <div class="card-body">
        <div style="position:relative;padding-left:30px;">
          <div style="position:absolute;left:0;top:0;bottom:0;width:2px;background:var(--border);"></div>
          
          <div style="position:relative;margin-bottom:20px;">
            <div style="position:absolute;left:-26px;width:12px;height:12px;border-radius:50%;background:#10B981;"></div>
            <div style="font-weight:600;">Request Submitted</div>
            <div style="font-size:.85rem;color:var(--muted);"><?= date('D, d M Y H:i', strtotime($booking['created_at'])) ?></div>
          </div>
          
          <?php if ($booking['booking_status'] !== 'pending'): ?>
          <div style="position:relative;margin-bottom:20px;">
            <div style="position:absolute;left:-26px;width:12px;height:12px;border-radius:50%;background:#10B981;"></div>
            <div style="font-weight:600;">Booking Confirmed</div>
            <div style="font-size:.85rem;color:var(--muted);">You accepted this booking</div>
          </div>
          <?php endif; ?>
          
          <?php if ($booking['payment_status'] === 'payment_submitted'): ?>
          <div style="position:relative;margin-bottom:20px;">
            <div style="position:absolute;left:-26px;width:12px;height:12px;border-radius:50%;background:#F59E0B;"></div>
            <div style="font-weight:600;">Payment Submitted</div>
            <div style="font-size:.85rem;color:var(--muted);"><?= date('D, d M Y H:i', strtotime($booking['payment_submitted_at'])) ?></div>
          </div>
          <?php endif; ?>
          
          <?php if ($booking['payment_status'] === 'confirmed'): ?>
          <div style="position:relative;margin-bottom:20px;">
            <div style="position:absolute;left:-26px;width:12px;height:12px;border-radius:50%;background:#10B981;"></div>
            <div style="font-weight:600;">Payment Confirmed / Completed</div>
            <div style="font-size:.85rem;color:var(--muted);"><?= date('D, d M Y H:i', strtotime($booking['payment_confirmed_at'])) ?></div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Payment Confirmation Section - Strict Logic -->
    <?php
    // Calculate event end time (start time + duration in hours)
    $eventStart = strtotime($booking['event_date'] . ' ' . $booking['event_time']);
    $eventEnd = strtotime('+' . $booking['event_duration'] . ' hours', $eventStart);
    $eventPassed = time() > $eventEnd;
    $paymentStatus = $booking['payment_status'] ?? 'unpaid';
    $bookingStatus = $booking['booking_status'] ?? 'confirmed';
    ?>

    <?php if ($bookingStatus === 'pending'): ?>
        <!-- PENDING BOOKING — Accept or Decline -->
        <div class="card mb-16" style="background:#eff6ff;border:2px solid #3b82f6;border-radius:12px;padding:20px;">
          <div class="card-body">
            <h3 style="color:#3b82f6;">📋 New Booking Request</h3>
            <p>Client <strong><?= htmlspecialchars($booking['client_name']) ?></strong> has requested your services.</p>
            <p>Event: <strong><?= clean($booking['event_title']) ?></strong> on <strong><?= date('D, d M Y', strtotime($booking['event_date'])) ?></strong></p>
            <p>Amount: <strong>TZS <?= number_format($booking['agreed_price']) ?></strong></p>
            <div style="display:flex;gap:12px;margin-top:15px;">
                <form method="POST" style="flex:1;">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="confirm">
                    <button type="submit" class="btn btn-success" style="width:100%;">
                        ✅ Accept Booking
                    </button>
                </form>
                <button class="btn btn-danger" data-modal-open="declineModal" style="flex:1;">
                    ❌ Decline
                </button>
            </div>
          </div>
        </div>

    <?php elseif ($bookingStatus === 'completed' && $paymentStatus === 'confirmed'): ?>
        <!-- FULLY COMPLETED -->
        <div class="card mb-16" style="background:#ecfdf5;border:2px solid #10b981;border-radius:12px;padding:20px;text-align:center;">
          <div class="card-body">
            <h3 style="color:#10b981;">✅ Booking Completed</h3>
            <p>Payment confirmed on <?= date('D, d M Y', strtotime($booking['payment_confirmed_at'])) ?></p>
          </div>
        </div>

    <?php elseif ($paymentStatus === 'payment_submitted'): ?>
        <!-- CLIENT SUBMITTED PROOF — provider must confirm -->
        <div class="card mb-16" style="background:#fffbeb;border:2px solid #f59e0b;border-radius:12px;padding:20px;">
          <div class="card-body">
            <h3 style="color:#d97706;">⚠️ Payment Proof Submitted — Your Action Required</h3>
            <p>Client <strong><?= htmlspecialchars($booking['client_name']) ?></strong> has submitted payment proof.</p>
            <p>Check your Lipa Namba <strong><?= htmlspecialchars($profile['lipa_namba'] ?? 'Not set') ?></strong> to verify <strong>TZS <?= number_format($booking['agreed_price']) ?></strong> was received.</p>

            <!-- Screenshot display -->
            <?php
            $imgPath = '/opt/lampp/htdocs/jamila/' . ($booking['payment_screenshot'] ?? '');
            $imgUrl = '/jamila/' . ($booking['payment_screenshot'] ?? '') . '?v=' . time();
            ?>
            <?php if (!empty($booking['payment_screenshot']) && file_exists($imgPath)): ?>
                <div style="margin:15px 0;">
                    <p><strong>Payment Screenshot:</strong></p>
                    <img src="<?= htmlspecialchars($imgUrl) ?>"
                         alt="Payment Proof"
                         style="max-width:400px;width:100%;border:2px solid #f59e0b;border-radius:8px;cursor:pointer;"
                         onclick="window.open(this.src)">
                    <br><small>Click to view full size</small>
                </div>
            <?php else: ?>
                <p class="text-danger">⚠️ Screenshot not found. Ask client to resubmit.</p>
            <?php endif; ?>

            <div style="display:flex;gap:12px;margin-top:15px;">
                <form method="POST" action="confirm-payment.php" style="flex:1;">
                    <?= csrfField() ?>
                    <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                    <input type="hidden" name="action" value="confirm">
                    <button type="submit" class="btn btn-success"
                            onclick="return confirm('Confirm you received TZS <?= number_format($booking['agreed_price']) ?>?')">
                        ✅ Confirm Payment Received
                    </button>
                </form>
                <form method="POST" action="confirm-payment.php" style="flex:1;">
                    <?= csrfField() ?>
                    <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                    <input type="hidden" name="action" value="dispute">
                    <button type="submit" class="btn btn-danger"
                            onclick="return confirm('Are you sure you did not receive this payment?')">
                        ❌ Payment Not Received
                    </button>
                </form>
            </div>
          </div>
        </div>

    <?php elseif ($paymentStatus === 'disputed'): ?>
        <!-- DISPUTED -->
        <div class="card mb-16" style="background:#fef2f2;border:2px solid #ef4444;border-radius:12px;padding:20px;">
          <div class="card-body">
            <h3 style="color:#ef4444;">⚠️ Payment Disputed</h3>
            <p>You reported that payment was not received. Client has been notified to contact support.</p>
          </div>
        </div>

    <?php elseif ($eventPassed && $paymentStatus === 'unpaid'): ?>
        <!-- EVENT PASSED — WAITING FOR CLIENT -->
        <div class="card mb-16" style="background:#eef2ff;border:2px solid #6366f1;border-radius:12px;padding:20px;">
          <div class="card-body">
            <h3 style="color:#6366f1;">⌛ Waiting for Client to Submit Payment</h3>
            <p>The event date has passed. Waiting for <strong><?= htmlspecialchars($booking['client_name']) ?></strong> to submit payment proof.</p>
            <p>Your Lipa Namba: <strong><?= htmlspecialchars($profile['lipa_namba'] ?? '⚠️ Not set — please update your profile') ?></strong></p>
            <!-- COMPLETE BUTTON LOCKED -->
            <button class="btn btn-secondary" disabled style="cursor:not-allowed;opacity:0.6;margin-top:10px;">
                🔒 Complete Event — Waiting for Payment Proof
            </button>
          </div>
        </div>

    <?php else: ?>
        <!-- EVENT NOT YET HAPPENED -->
        <div class="card mb-16" style="background:#f9fafb;border:2px solid #6b7280;border-radius:12px;padding:20px;">
          <div class="card-body">
            <h3 style="color:#6b7280;">⏳ Upcoming Event</h3>
            <p>Event scheduled for <strong><?= date('D, d M Y', strtotime($booking['event_date'])) ?></strong>.</p>
            <p>The complete button will appear here after the client submits payment proof.</p>
            <!-- COMPLETE BUTTON LOCKED -->
            <button class="btn btn-secondary" disabled style="cursor:not-allowed;opacity:0.6;margin-top:10px;">
                🔒 Complete Event — Event Not Done Yet
            </button>
          </div>
        </div>
    <?php endif; ?>

    <!-- Review -->
    <?php if ($review): ?>
    <div class="card mb-16">
      <div class="card-header"><h4>⭐ Client Review</h4></div>
      <div class="card-body">
        <div style="display:flex;gap:12px;margin-bottom:12px;">
          <img src="<?= avatarUrl($booking['client_avatar'],$booking['client_name']) ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;">
          <div>
            <div style="font-weight:700;"><?= clean($booking['client_name']) ?></div>
            <?= renderStars((float)$review['overall_rating']) ?>
          </div>
        </div>
        <?php if ($review['comment']): ?><p style="font-size:.9rem;line-height:1.7;"><?= clean($review['comment']) ?></p><?php endif; ?>
        <?php if (!$review['provider_response']): ?>
        <div style="margin-top:16px;">
          <form method="POST" id="responseForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="respond_review">
            <input type="hidden" name="review_id" value="<?= $review['id'] ?>">
            <textarea name="response" class="form-control" rows="3" placeholder="Write a response to this review…"></textarea>
            <button type="submit" class="btn btn-primary btn-sm mt-8">Post Response</button>
          </form>
        </div>
        <?php else: ?>
        <div style="background:var(--primary-light);border-radius:var(--radius-sm);padding:12px;margin-top:12px;">
          <p style="font-size:.82rem;font-weight:700;color:var(--primary);margin-bottom:4px;">Your Response:</p>
          <p style="font-size:.88rem;"><?= clean($review['provider_response']) ?></p>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Messages -->
    <div class="card">
      <div class="card-header"><h4>💬 Messages</h4></div>
      <div class="chat-messages" style="max-height:320px;overflow-y:auto;padding:16px;background:var(--light);display:flex;flex-direction:column;gap:10px;" data-booking-id="<?= $bookingId ?>">
        <?php if (empty($messages)): ?>
        <div class="empty-state" style="padding:16px;"><i class="fa fa-comments" style="opacity:.3;"></i><p style="font-size:.85rem;">No messages yet.</p></div>
        <?php else: ?>
        <?php foreach ($messages as $m): ?>
        <div class="msg-bubble <?= $m['sender_id'] == $user['id'] ? 'sent' : 'recv' ?>" data-id="<?= $m['id'] ?>">
          <div class="msg-text"><?= nl2br(clean($m['message'])) ?></div>
          <div class="msg-time"><?= timeAgo($m['created_at']) ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <div class="card-footer">
        <form method="POST" style="display:flex;gap:10px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="message">
          <textarea name="message_text" class="form-control" rows="1" placeholder="Type a reply…" style="resize:none;"></textarea>
          <button type="submit" class="btn btn-primary"><i class="fa fa-paper-plane"></i></button>
        </form>
      </div>
    </div>
  </div>

  <!-- Client sidebar -->
  <div>
    <div class="card mb-16">
      <div class="card-header"><h4>Client Details</h4></div>
      <div class="card-body">
        <div style="text-align:center;margin-bottom:16px;">
          <img src="<?= avatarUrl($booking['client_avatar'],$booking['client_name']) ?>" style="width:72px;height:72px;border-radius:50%;margin:0 auto 10px;object-fit:cover;">
          <div style="font-weight:700;"><?= clean($booking['client_name']) ?></div>
        </div>
        <div style="font-size:.85rem;display:flex;flex-direction:column;gap:8px;">
          <div><i class="fa fa-envelope" style="width:16px;color:var(--primary);"></i> <?= clean($booking['client_email']) ?></div>
          <?php if ($booking['client_phone']): ?>
          <div><i class="fa fa-phone" style="width:16px;color:var(--primary);"></i> <?= clean($booking['client_phone']) ?></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if ($payment): ?>
    <div class="card">
      <div class="card-header"><h4>Payment</h4></div>
      <div class="card-body" style="font-size:.85rem;">
        <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span style="color:var(--muted);">Amount</span><strong><?= money((float)$payment['amount']) ?></strong></div>
        <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span style="color:var(--muted);">Method</span><span><?= ucfirst(str_replace('_',' ',$payment['payment_method'])) ?></span></div>
        <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Status</span><?= statusBadge($payment['status']) ?></div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Decline Modal -->
<?php if ($booking['booking_status'] === 'pending'): ?>
<div class="modal-overlay" id="declineModal" hidden>
  <div class="modal">
    <div class="modal-header"><h4>Decline Booking</h4><button class="modal-close" data-modal-close>×</button></div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="decline">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Reason for declining</label>
          <textarea name="reason" class="form-control" rows="3" placeholder="e.g., Already booked on that date…"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-danger">Decline Booking</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<style>@media(max-width:768px){.detail-grid{grid-template-columns:1fr !important;}}</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
