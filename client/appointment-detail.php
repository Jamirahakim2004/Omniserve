<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user      = currentUser();
$userId    = (int)$user['id'];

$bookingId = (int)get('booking_id');
$booking   = db()->fetch(
    "SELECT b.*, p.user_id AS provider_user_id, p.category, p.city, u.name AS provider_name, 
            u.avatar AS provider_avatar, u.email AS provider_email, u.phone AS provider_phone
     FROM bookings b 
     JOIN provider_profiles p ON p.id = b.provider_id
     JOIN users u ON u.id = p.user_id
     WHERE b.id = ? AND b.client_id = ?",
    [$bookingId, $userId]
);
if (!$booking) redirect(APP_URL . '/client/my-bookings.php');

$appointment = db()->fetch(
    "SELECT * FROM consultation_appointments 
     WHERE booking_id = ? AND client_id = ?",
    [$bookingId, $userId]
);

// Handle appointment confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    
    if ($action === 'confirm_time' && $appointment && !$appointment['client_confirmed']) {
        db()->update(
            "UPDATE consultation_appointments 
             SET client_confirmed = 1, status = 'confirmed'
             WHERE id = ?",
            [$appointment['id']]
        );
        
        createNotification($booking['provider_user_id'], 'consultation_confirmed', 'Consultation Confirmed',
            "The client has confirmed the consultation appointment for " . date('F j, Y', strtotime($appointment['appointment_date'])) . " at " . date('g:i A', strtotime($appointment['appointment_time'])),
            APP_URL . '/provider/appointment-detail.php?booking_id=' . $bookingId);
        
        flash('success', 'Consultation appointment confirmed!');
        redirect(APP_URL . '/client/appointment-detail.php?booking_id=' . $bookingId);
    }
    
    if ($action === 'request_reschedule' && $appointment) {
        $preferredDate = post('preferred_date');
        $preferredTime = post('preferred_time');
        $notes = post('notes');
        
        db()->update(
            "UPDATE consultation_appointments 
             SET notes = CONCAT(COALESCE(notes, ''), '\nClient reschedule request: ', ?)
             WHERE id = ?",
            ["Preferred: $preferredDate at $preferredTime. $notes", $appointment['id']]
        );
        
        createNotification($booking['provider_user_id'], 'consultation_reschedule_request', 'Reschedule Request',
            "The client has requested to reschedule the consultation to " . date('F j, Y', strtotime($preferredDate)) . " at " . date('g:i A', strtotime($preferredTime)),
            APP_URL . '/provider/appointment-detail.php?booking_id=' . $bookingId);
        
        flash('success', 'Reschedule request sent to provider!');
        redirect(APP_URL . '/client/appointment-detail.php?booking_id=' . $bookingId);
    }
}

$pageTitle = 'Consultation Appointment';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-4xl mx-auto py-8 px-4">
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <!-- Header -->
        <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-6 py-8">
            <h1 class="text-3xl font-bold text-white">Consultation Appointment</h1>
            <p class="text-indigo-100 mt-2">Booking: <?= htmlspecialchars($booking['event_title']) ?></p>
        </div>

        <?php if ($appointment): ?>
        <div class="p-6">
            <!-- Appointment Details -->
            <div class="mb-8">
                <h2 class="text-xl font-semibold mb-4">Appointment Details</h2>
                <div class="grid md:grid-cols-2 gap-4">
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <p class="text-gray-600 text-sm">Date</p>
                        <p class="font-semibold"><?= date('F j, Y', strtotime($appointment['appointment_date'])) ?></p>
                    </div>
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <p class="text-gray-600 text-sm">Time</p>
                        <p class="font-semibold"><?= date('g:i A', strtotime($appointment['appointment_time'])) ?></p>
                    </div>
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <p class="text-gray-600 text-sm">Type</p>
                        <p class="font-semibold capitalize"><?= htmlspecialchars($appointment['appointment_type']) ?></p>
                    </div>
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <p class="text-gray-600 text-sm">Status</p>
                        <p class="font-semibold capitalize">
                            <span class="px-3 py-1 rounded-full text-sm <?= $appointment['status'] === 'confirmed' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' ?>">
                                <?= htmlspecialchars($appointment['status']) ?>
                            </span>
                        </p>
                    </div>
                </div>
                
                <?php if ($appointment['location']): ?>
                <div class="bg-gray-50 p-4 rounded-lg mt-4">
                    <p class="text-gray-600 text-sm">Location</p>
                    <p class="font-semibold"><?= htmlspecialchars($appointment['location']) ?></p>
                </div>
                <?php endif; ?>
                
                <?php if ($appointment['meeting_link']): ?>
                <div class="bg-gray-50 p-4 rounded-lg mt-4">
                    <p class="text-gray-600 text-sm">Meeting Link</p>
                    <a href="<?= htmlspecialchars($appointment['meeting_link']) ?>" target="_blank" class="text-indigo-600 hover:underline font-semibold">
                        <?= htmlspecialchars($appointment['meeting_link']) ?>
                    </a>
                </div>
                <?php endif; ?>
                
                <?php if ($appointment['phone_number']): ?>
                <div class="bg-gray-50 p-4 rounded-lg mt-4">
                    <p class="text-gray-600 text-sm">Phone Number</p>
                    <p class="font-semibold"><?= htmlspecialchars($appointment['phone_number']) ?></p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Provider Information -->
            <div class="mb-8">
                <h2 class="text-xl font-semibold mb-4">Provider Information</h2>
                <div class="flex items-center gap-4">
                    <?php if ($booking['provider_avatar']): ?>
                        <img src="<?= htmlspecialchars($booking['provider_avatar']) ?>" alt="<?= htmlspecialchars($booking['provider_name']) ?>" class="w-16 h-16 rounded-full object-cover">
                    <?php else: ?>
                        <div class="w-16 h-16 rounded-full bg-indigo-100 flex items-center justify-center">
                            <span class="text-2xl font-bold text-indigo-600"><?= strtoupper(substr($booking['provider_name'], 0, 1)) ?></span>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h3 class="font-semibold text-lg"><?= htmlspecialchars($booking['provider_name']) ?></h3>
                        <p class="text-gray-600 capitalize"><?= htmlspecialchars($booking['category']) ?></p>
                        <?php if ($booking['provider_email']): ?>
                            <p class="text-gray-600"><?= htmlspecialchars($booking['provider_email']) ?></p>
                        <?php endif; ?>
                        <?php if ($booking['provider_phone']): ?>
                            <p class="text-gray-600"><?= htmlspecialchars($booking['provider_phone']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Confirmation Status -->
            <div class="mb-8">
                <h2 class="text-xl font-semibold mb-4">Confirmation Status</h2>
                <div class="grid md:grid-cols-2 gap-4">
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <p class="text-gray-600 text-sm">Provider Confirmed</p>
                        <p class="font-semibold">
                            <?php if ($appointment['provider_confirmed']): ?>
                                <span class="text-green-600">✓ Yes</span>
                            <?php else: ?>
                                <span class="text-yellow-600">Pending</span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <p class="text-gray-600 text-sm">Client Confirmed</p>
                        <p class="font-semibold">
                            <?php if ($appointment['client_confirmed']): ?>
                                <span class="text-green-600">✓ Yes</span>
                            <?php else: ?>
                                <span class="text-yellow-600">Pending</span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Client Confirmation Form -->
            <?php if (!$appointment['client_confirmed'] && $appointment['provider_confirmed']): ?>
            <div class="bg-indigo-50 border border-indigo-200 rounded-lg p-6">
                <h2 class="text-xl font-semibold mb-4">Confirm Appointment</h2>
                <p class="text-gray-600 mb-4">The provider has confirmed the appointment. Please confirm the details to finalize.</p>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                    <input type="hidden" name="action" value="confirm_time">
                    
                    <button type="submit" class="w-full bg-indigo-600 text-white py-3 rounded-lg font-semibold hover:bg-indigo-700 transition">
                        Confirm Appointment
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <!-- Reschedule Request Form -->
            <?php if ($appointment['status'] === 'confirmed'): ?>
            <div class="mt-6">
                <button onclick="document.getElementById('rescheduleForm').classList.toggle('hidden')" 
                        class="text-indigo-600 hover:underline font-semibold">
                    Need to Reschedule?
                </button>
                
                <div id="rescheduleForm" class="hidden mt-4 bg-gray-50 border rounded-lg p-6">
                    <h3 class="font-semibold mb-4">Request Reschedule</h3>
                    <p class="text-gray-600 text-sm mb-4">Submit your preferred time and the provider will confirm.</p>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="action" value="request_reschedule">
                        
                        <div class="grid md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-sm font-medium mb-2">Preferred Date</label>
                                <input type="date" name="preferred_date" value="<?= $appointment['appointment_date'] ?>" 
                                       class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-2">Preferred Time</label>
                                <input type="time" name="preferred_time" value="<?= substr($appointment['appointment_time'], 0, 5) ?>" 
                                       class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500" required>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label class="block text-sm font-medium mb-2">Additional Notes</label>
                            <textarea name="notes" rows="3" 
                                      placeholder="Any specific requirements or preferences..."
                                      class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500"></textarea>
                        </div>
                        
                        <button type="submit" class="bg-yellow-500 text-white py-2 px-6 rounded-lg font-semibold hover:bg-yellow-600 transition">
                            Send Reschedule Request
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="p-6 text-center">
            <p class="text-gray-600">No consultation appointment scheduled yet.</p>
            <a href="<?= APP_URL ?>/client/my-bookings.php" class="text-indigo-600 hover:underline">Back to My Bookings</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
