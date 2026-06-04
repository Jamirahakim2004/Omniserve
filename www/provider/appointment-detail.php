<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user      = currentUser();
$profile   = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

$bookingId = (int)get('booking_id');
$booking   = db()->fetch(
    "SELECT b.*, u.name AS client_name, u.avatar AS client_avatar, u.email AS client_email, u.phone AS client_phone, u.id AS client_user_id
     FROM bookings b JOIN users u ON u.id = b.client_id
     WHERE b.id = ? AND b.provider_id = ?",
    [$bookingId, $pid]
);
if (!$booking) redirect(APP_URL . '/provider/bookings.php');

$appointment = db()->fetch(
    "SELECT * FROM consultation_appointments 
     WHERE booking_id = ? AND provider_id = ?",
    [$bookingId, $pid]
);

// Handle appointment confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    
    if ($action === 'confirm_time' && $appointment) {
        $newDate = post('appointment_date');
        $newTime = post('appointment_time');
        $appointmentType = post('appointment_type');
        $location = post('location');
        $meetingLink = post('meeting_link');
        $phoneNumber = post('phone_number');
        
        db()->update(
            "UPDATE consultation_appointments 
             SET appointment_date = ?, appointment_time = ?, appointment_type = ?, 
                 location = ?, meeting_link = ?, phone_number = ?, 
                 provider_confirmed = 1, status = 'confirmed'
             WHERE id = ?",
            [$newDate, $newTime, $appointmentType, $location, $meetingLink, $phoneNumber, $appointment['id']]
        );
        
        createNotification($booking['client_user_id'], 'consultation_confirmed', 'Consultation Confirmed',
            "Your consultation appointment has been confirmed for " . date('F j, Y', strtotime($newDate)) . " at " . date('g:i A', strtotime($newTime)),
            APP_URL . '/client/appointment-detail.php?booking_id=' . $bookingId);
        
        flash('success', 'Consultation appointment confirmed!');
        redirect(APP_URL . '/provider/appointment-detail.php?booking_id=' . $bookingId);
    }
    
    if ($action === 'reschedule' && $appointment) {
        $newDate = post('appointment_date');
        $newTime = post('appointment_time');
        
        db()->update(
            "UPDATE consultation_appointments 
             SET appointment_date = ?, appointment_time = ?, 
                 provider_confirmed = 0, status = 'pending'
             WHERE id = ?",
            [$newDate, $newTime, $appointment['id']]
        );
        
        createNotification($booking['client_user_id'], 'consultation_rescheduled', 'Consultation Rescheduled',
            "The consultation appointment has been rescheduled to " . date('F j, Y', strtotime($newDate)) . " at " . date('g:i A', strtotime($newTime)),
            APP_URL . '/client/appointment-detail.php?booking_id=' . $bookingId);
        
        flash('success', 'Consultation appointment rescheduled!');
        redirect(APP_URL . '/provider/appointment-detail.php?booking_id=' . $bookingId);
    }
}

$pageTitle = 'Consultation Appointment';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-4xl mx-auto py-8 px-4">
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <!-- Header -->
        <div class="bg-gradient-to-r from-purple-600 to-indigo-600 px-6 py-8">
            <h1 class="text-3xl font-bold text-white">Consultation Appointment</h1>
            <p class="text-purple-100 mt-2">Booking: <?= htmlspecialchars($booking['event_title']) ?></p>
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
                    <a href="<?= htmlspecialchars($appointment['meeting_link']) ?>" target="_blank" class="text-purple-600 hover:underline font-semibold">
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

            <!-- Client Information -->
            <div class="mb-8">
                <h2 class="text-xl font-semibold mb-4">Client Information</h2>
                <div class="flex items-center gap-4">
                    <?php if ($booking['client_avatar']): ?>
                        <img src="<?= htmlspecialchars($booking['client_avatar']) ?>" alt="<?= htmlspecialchars($booking['client_name']) ?>" class="w-16 h-16 rounded-full object-cover">
                    <?php else: ?>
                        <div class="w-16 h-16 rounded-full bg-purple-100 flex items-center justify-center">
                            <span class="text-2xl font-bold text-purple-600"><?= strtoupper(substr($booking['client_name'], 0, 1)) ?></span>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h3 class="font-semibold text-lg"><?= htmlspecialchars($booking['client_name']) ?></h3>
                        <p class="text-gray-600"><?= htmlspecialchars($booking['client_email']) ?></p>
                        <?php if ($booking['client_phone']): ?>
                            <p class="text-gray-600"><?= htmlspecialchars($booking['client_phone']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Confirmation Form -->
            <?php if (!$appointment['provider_confirmed']): ?>
            <div class="bg-purple-50 border border-purple-200 rounded-lg p-6">
                <h2 class="text-xl font-semibold mb-4">Confirm Appointment Details</h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                    <input type="hidden" name="action" value="confirm_time">
                    
                    <div class="grid md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium mb-2">Appointment Date</label>
                            <input type="date" name="appointment_date" value="<?= $appointment['appointment_date'] ?>" 
                                   class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-2">Appointment Time</label>
                            <input type="time" name="appointment_time" value="<?= substr($appointment['appointment_time'], 0, 5) ?>" 
                                   class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500" required>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-2">Appointment Type</label>
                        <select name="appointment_type" class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500">
                            <option value="physical" <?= $appointment['appointment_type'] === 'physical' ? 'selected' : '' ?>>Physical Meeting</option>
                            <option value="phone" <?= $appointment['appointment_type'] === 'phone' ? 'selected' : '' ?>>Phone Call</option>
                            <option value="video" <?= $appointment['appointment_type'] === 'video' ? 'selected' : '' ?>>Video Call</option>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-2">Location (for physical meetings)</label>
                        <input type="text" name="location" value="<?= htmlspecialchars($appointment['location']) ?>" 
                               placeholder="Enter meeting location" 
                               class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500">
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-2">Meeting Link (for video calls)</label>
                        <input type="url" name="meeting_link" value="<?= htmlspecialchars($appointment['meeting_link']) ?>" 
                               placeholder="https://zoom.us/..." 
                               class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500">
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-2">Phone Number (for phone calls)</label>
                        <input type="tel" name="phone_number" value="<?= htmlspecialchars($appointment['phone_number']) ?>" 
                               placeholder="+255 123 456 789" 
                               class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500">
                    </div>
                    
                    <button type="submit" class="w-full bg-purple-600 text-white py-3 rounded-lg font-semibold hover:bg-purple-700 transition">
                        Confirm Appointment
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <!-- Reschedule Form -->
            <?php if ($appointment['status'] === 'confirmed'): ?>
            <div class="mt-6">
                <button onclick="document.getElementById('rescheduleForm').classList.toggle('hidden')" 
                        class="text-purple-600 hover:underline font-semibold">
                    Need to Reschedule?
                </button>
                
                <div id="rescheduleForm" class="hidden mt-4 bg-gray-50 border rounded-lg p-6">
                    <h3 class="font-semibold mb-4">Reschedule Appointment</h3>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="action" value="reschedule">
                        
                        <div class="grid md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-sm font-medium mb-2">New Date</label>
                                <input type="date" name="appointment_date" value="<?= $appointment['appointment_date'] ?>" 
                                       class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-2">New Time</label>
                                <input type="time" name="appointment_time" value="<?= substr($appointment['appointment_time'], 0, 5) ?>" 
                                       class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-purple-500" required>
                            </div>
                        </div>
                        
                        <button type="submit" class="bg-yellow-500 text-white py-2 px-6 rounded-lg font-semibold hover:bg-yellow-600 transition">
                            Reschedule
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="p-6 text-center">
            <p class="text-gray-600">No consultation appointment scheduled yet.</p>
            <a href="<?= APP_URL ?>/provider/bookings.php" class="text-purple-600 hover:underline">Back to Bookings</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
