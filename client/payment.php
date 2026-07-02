<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user = currentUser();
$bookingId = (int)get('id');

// Security check - must come from booking detail page
if (!isset($_SESSION['payment_booking_id']) || $_SESSION['payment_booking_id'] != $bookingId) {
    flash('error', 'Please complete the event from your booking detail page first.');
    redirect(APP_URL . '/client/my-bookings.php');
}

$booking = db()->fetch(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, u.email AS provider_email, u.phone AS provider_phone,
            u.id AS provider_user_id, pp.category, pp.city, pp.lipa_namba, pp.lipa_name
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.id = ? AND b.client_id = ?",
    [$bookingId, $user['id']]
);

if (!$booking) {
    flash('error', 'Booking not found.');
    redirect(APP_URL . '/client/my-bookings.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    // Validate payment screenshot — accept ALL common image formats
    if (isset($_FILES['payment_screenshot']) && $_FILES['payment_screenshot']['error'] === UPLOAD_ERR_OK) {

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $_FILES['payment_screenshot']['tmp_name']);
        finfo_close($finfo);

        $allowedMimes = [
            'image/jpeg'    => 'jpg',
            'image/jpg'     => 'jpg',
            'image/png'     => 'png',
            'image/webp'    => 'webp',
            'image/gif'     => 'gif',
            'image/bmp'     => 'bmp',
            'image/tiff'    => 'tiff',
            'image/heic'    => 'heic',
            'image/heif'    => 'heif',
            'image/svg+xml' => 'svg',
        ];

        if (!isset($allowedMimes[$mimeType])) {
            $errors[] = 'Unsupported file type (' . $mimeType . '). Please upload JPG, PNG, WebP, GIF or BMP';
        } elseif ($_FILES['payment_screenshot']['size'] > 10 * 1024 * 1024) {
            $errors[] = 'File too large. Maximum 10MB allowed';
        } else {
            $ext = $allowedMimes[$mimeType];
            $uploadDir = '/opt/lampp/htdocs/jamila/uploads/payment_proofs/';

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $filename = 'proof_' . $bookingId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $fullPath = $uploadDir . $filename;
            $relativePath = 'uploads/payment_proofs/' . $filename;

            if (move_uploaded_file($_FILES['payment_screenshot']['tmp_name'], $fullPath)) {
                chmod($fullPath, 0644);
                $screenshotFile = $relativePath;
            } else {
                $errors[] = 'Failed to save file. Please try again.';
                error_log('Payment proof upload failed. Dir: ' . $uploadDir . ' File: ' . $fullPath);
            }
        }
    } else {
        $uploadError = $_FILES['payment_screenshot']['error'] ?? 4;
        $uploadErrors = [
            1 => 'File too large (server limit)',
            2 => 'File too large (form limit)',
            3 => 'File partially uploaded',
            4 => 'No file selected',
            6 => 'Missing temp folder',
            7 => 'Cannot write to disk',
        ];
        $errors[] = $uploadErrors[$uploadError] ?? 'Upload error code ' . $uploadError;
    }

    if (empty($errors)) {
        // Update booking
        db()->update(
            "UPDATE bookings SET payment_status = 'payment_submitted', payment_screenshot = ?, payment_submitted_at = NOW() WHERE id = ?",
            [$screenshotFile, $bookingId]
        );

        // Notify provider
        createNotification(
            $booking['provider_user_id'],
            NOTIF_PAYMENT,
            'Payment Proof Submitted',
            "Client {$user['name']} has submitted payment proof for booking {$booking['booking_ref']}. Please verify and confirm.",
            APP_URL . '/provider/booking-detail.php?id=' . $bookingId
        );

        // Clear session
        unset($_SESSION['payment_booking_id']);
        unset($_SESSION['payment_booking_ref']);

        flash('success', 'Payment proof submitted successfully!');
        redirect(APP_URL . '/client/payment-waiting.php?id=' . $bookingId);
    }
}

$isDashboard = true;
$pageTitle = 'Pay for Your Event';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Pay for Your Event</h2>
    <p>Complete payment via Lipa Namba</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $bookingId ?>" class="btn btn-ghost"><i class="fa fa-arrow-left"></i> Back to Booking</a>
  </div>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger"><ul style="margin:0;padding-left:18px;"><?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 400px;gap:24px;" class="payment-grid">
  <!-- Payment Instructions -->
  <div>
    <div class="card mb-16">
      <div class="card-header"><h4>📱 Pay via Lipa Namba</h4></div>
      <div class="card-body">
        <div style="background:var(--light);padding:20px;border-radius:8px;border:1px solid var(--border);">
          <div style="font-size:.9rem;color:var(--muted);margin-bottom:8px;">Provider</div>
          <div style="font-size:1.1rem;font-weight:700;margin-bottom:16px;"><?= clean($booking['provider_name']) ?></div>
          
          <div style="font-size:.9rem;color:var(--muted);margin-bottom:8px;">Till Number</div>
          <div style="font-size:1.5rem;font-weight:700;color:#7C3AED;margin-bottom:16px;"><?= clean($booking['lipa_namba']) ?></div>
          
          <?php if ($booking['lipa_name']): ?>
          <div style="font-size:.9rem;color:var(--muted);margin-bottom:8px;">Business Name</div>
          <div style="font-size:1.1rem;font-weight:600;margin-bottom:16px;"><?= clean($booking['lipa_name']) ?></div>
          <?php endif; ?>
          
          <div style="margin-top:20px;padding-top:20px;border-top:1px solid var(--border);">
            <div style="font-weight:600;margin-bottom:12px;">Steps to pay:</div>
            <ol style="margin:0;padding-left:18px;line-height:1.8;">
              <li>Open M-Pesa, Airtel Money, or Tigo Pesa</li>
              <li>Select "Lipa na M-Pesa" or "Pay Bill"</li>
              <li>Enter Till Number: <strong><?= htmlspecialchars($booking['lipa_namba'] ?? 'Contact provider for till number') ?></strong></li>
              <li>Enter Amount: <strong><?= money((float)$booking['agreed_price']) ?></strong></li>
              <li>Complete payment and save the screenshot</li>
            </ol>
          </div>
        </div>
      </div>
    </div>
    
    <div class="card">
      <div class="card-header"><h4>📸 Upload Payment Screenshot</h4></div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?>
          
          <div class="form-group">
            <label class="form-label">Payment Screenshot <span class="req">*</span></label>
            <div class="upload-area" data-input-id="screenshotInput" style="padding:30px;text-align:center;">
              <i class="fa fa-camera" style="font-size:2rem;margin-bottom:12px;display:block;color:var(--muted);"></i>
              <p style="font-size:.9rem;">Click to upload or drag & drop</p>
              <p style="font-size:.82rem;color:var(--muted);">JPG, PNG, WebP — Max 10MB</p>
              <input type="file" id="screenshotInput" name="payment_screenshot" accept="image/*" style="display:none;" required>
            </div>
          </div>
          
          <button type="submit" class="btn btn-primary" style="width:100%;">
            <i class="fa fa-check"></i> I Have Paid - Submit Proof
          </button>
        </form>
      </div>
    </div>
  </div>
  
  <!-- Booking Summary -->
  <div>
    <div class="card">
      <div class="card-header"><h4>📋 Booking Summary</h4></div>
      <div class="card-body">
        <div style="display:flex;gap:12px;align-items:center;margin-bottom:16px;">
          <img src="<?= avatarUrl($booking['provider_avatar'], $booking['provider_name']) ?>" style="width:48px;height:48px;border-radius:50%;object-fit:cover;">
          <div>
            <div style="font-weight:600;"><?= clean($booking['provider_name']) ?></div>
            <div style="font-size:.82rem;color:var(--muted);"><?= categoryLabel($booking['category']) ?></div>
          </div>
        </div>
        
        <div style="display:flex;flex-direction:column;gap:12px;">
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--muted);">Event</span>
            <span style="font-weight:600;"><?= clean($booking['event_title']) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--muted);">Date</span>
            <span style="font-weight:600;"><?= dateHuman($booking['event_date']) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--muted);">Time</span>
            <span style="font-weight:600;"><?= timeHuman($booking['event_time']) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--muted);">Location</span>
            <span style="font-weight:600;"><?= clean($booking['event_location']) ?></span>
          </div>
          <div style="margin-top:8px;padding-top:12px;border-top:1px solid var(--border);">
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <span style="color:var(--muted);">Amount Due</span>
              <span style="font-size:1.2rem;font-weight:700;color:#7C3AED;"><?= money((float)$booking['agreed_price']) ?></span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
@media(max-width:768px){ .payment-grid{ grid-template-columns:1fr !important; } }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const uploadArea = document.querySelector('.upload-area');
  const screenshotInput = document.getElementById('screenshotInput');
  
  if (uploadArea && screenshotInput) {
    uploadArea.addEventListener('click', () => screenshotInput.click());
    
    uploadArea.addEventListener('dragover', (e) => {
      e.preventDefault();
      uploadArea.style.background = 'var(--light)';
    });
    
    uploadArea.addEventListener('dragleave', () => {
      uploadArea.style.background = '';
    });
    
    uploadArea.addEventListener('drop', (e) => {
      e.preventDefault();
      uploadArea.style.background = '';
      if (e.dataTransfer.files.length) {
        screenshotInput.files = e.dataTransfer.files;
      }
    });
    
    screenshotInput.addEventListener('change', function() {
      if (this.files && this.files[0]) {
        // Keep the file input, just update the display text
        const fileName = this.files[0].name;
        uploadArea.innerHTML = '<i class="fa fa-check" style="font-size:2rem;margin-bottom:12px;display:block;color:var(--success);"></i><p style="font-size:.9rem;">' + fileName + '</p><input type="file" id="screenshotInput" name="payment_screenshot" accept="image/*" style="display:none;" required>';
        // Re-attach the file to the new input
        const newInput = document.getElementById('screenshotInput');
        const dt = new DataTransfer();
        dt.items.add(this.files[0]);
        newInput.files = dt.files;
        // Re-attach event listener
        newInput.addEventListener('change', arguments.callee);
      }
    });
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
