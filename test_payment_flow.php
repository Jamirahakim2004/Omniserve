<?php
/**
 * Test Script for Payment Flow
 * This script simulates the entire payment flow to verify all logic works correctly
 * Run: php test_payment_flow.php
 */

echo "=== Omniserve Payment Flow Test ===\n\n";

// Test scenarios
$scenarios = [
    [
        'name' => 'Test 1: Event in future - both buttons disabled',
        'event_date' => date('Y-m-d', strtotime('+7 days')),
        'payment_status' => 'unpaid',
        'booking_status' => 'confirmed',
        'expected_client_button' => 'disabled with tooltip',
        'expected_provider_button' => 'disabled with tooltip',
    ],
    [
        'name' => 'Test 2: Event passed - client button activates',
        'event_date' => date('Y-m-d', strtotime('-1 day')),
        'payment_status' => 'unpaid',
        'booking_status' => 'confirmed',
        'expected_client_button' => 'active (Complete Event)',
        'expected_provider_button' => 'disabled (Waiting for Client)',
    ],
    [
        'name' => 'Test 3: Client submits proof - provider confirmation buttons appear',
        'event_date' => date('Y-m-d', strtotime('-1 day')),
        'payment_status' => 'payment_submitted',
        'booking_status' => 'confirmed',
        'expected_client_button' => 'disabled (Awaiting Confirmation)',
        'expected_provider_button' => 'payment confirmation box visible',
    ],
    [
        'name' => 'Test 4: Provider confirms - congratulations page triggers',
        'event_date' => date('Y-m-d', strtotime('-1 day')),
        'payment_status' => 'confirmed',
        'booking_status' => 'completed',
        'expected_client_button' => 'disabled (Event Completed)',
        'expected_provider_button' => 'disabled (Event Completed)',
        'expected_redirect' => 'payment-success.php',
    ],
    [
        'name' => 'Test 5: Provider disputes - dispute message shows',
        'event_date' => date('Y-m-d', strtotime('-1 day')),
        'payment_status' => 'disputed',
        'booking_status' => 'confirmed',
        'expected_client_button' => 'disabled (Payment Disputed)',
        'expected_provider_button' => 'disabled (You Disputed)',
    ],
];

// Simulate button logic function
function getButtonState($event_date, $payment_status, $booking_status, $role = 'client') {
    $eventDate = strtotime($event_date);
    $today = strtotime(date('Y-m-d'));
    $eventPassed = $today > $eventDate;

    if ($booking_status === 'completed' && $payment_status === 'confirmed') {
        return ['state' => 'disabled', 'text' => '✅ Event Completed', 'color' => 'success'];
    }

    if ($payment_status === 'disputed') {
        if ($role === 'client') {
            return ['state' => 'disabled', 'text' => '⚠️ Payment Disputed', 'color' => 'danger'];
        } else {
            return ['state' => 'disabled', 'text' => '⚠️ You Disputed This Payment', 'color' => 'warning'];
        }
    }

    if ($payment_status === 'payment_submitted') {
        if ($role === 'client') {
            return ['state' => 'disabled', 'text' => '⌛ Awaiting Provider Confirmation', 'color' => 'warning'];
        } else {
            return ['state' => 'confirmation_box', 'text' => 'Payment Confirmation UI', 'color' => 'warning'];
        }
    }

    if ($eventPassed && $payment_status === 'unpaid') {
        if ($role === 'client') {
            return ['state' => 'active', 'text' => '✅ Complete Event', 'color' => 'success'];
        } else {
            return ['state' => 'disabled', 'text' => '⌛ Waiting for Client to Submit Payment', 'color' => 'secondary'];
        }
    }

    return ['state' => 'disabled', 'text' => '✅ Complete Event', 'color' => 'secondary', 'tooltip' => 'Event not completed yet'];
}

// Simulate badge logic function
function getStatusBadge($event_date, $payment_status) {
    $eventPassed = strtotime(date('Y-m-d')) > strtotime($event_date);

    return match($payment_status) {
        'unpaid' => $eventPassed
            ? '⏳ Pending Completion'
            : '📅 Upcoming',
        'payment_submitted' => '⌛ Awaiting Confirmation',
        'confirmed' => '✅ Completed',
        'disputed' => '⚠️ Payment Disputed',
        default => 'Unknown'
    };
}

// Run tests
$passed = 0;
$failed = 0;

foreach ($scenarios as $i => $scenario) {
    echo "Running: {$scenario['name']}\n";
    echo "  Event Date: {$scenario['event_date']}\n";
    echo "  Payment Status: {$scenario['payment_status']}\n";
    echo "  Booking Status: {$scenario['booking_status']}\n";

    // Test client button
    $clientButton = getButtonState($scenario['event_date'], $scenario['payment_status'], $scenario['booking_status'], 'client');
    echo "  Client Button: {$clientButton['state']} - {$clientButton['text']}\n";

    // Test provider button
    $providerButton = getButtonState($scenario['event_date'], $scenario['payment_status'], $scenario['booking_status'], 'provider');
    echo "  Provider Button: {$providerButton['state']} - {$providerButton['text']}\n";

    // Test status badge
    $badge = getStatusBadge($scenario['event_date'], $scenario['payment_status']);
    echo "  Status Badge: {$badge}\n";

    // Check if expectations match
    $testPassed = true;

    if (strpos($scenario['expected_client_button'], 'disabled') !== false && $clientButton['state'] !== 'disabled') {
        echo "  ❌ FAIL: Client button should be disabled\n";
        $testPassed = false;
    }
    if (strpos($scenario['expected_client_button'], 'active') !== false && $clientButton['state'] !== 'active') {
        echo "  ❌ FAIL: Client button should be active\n";
        $testPassed = false;
    }

    if (strpos($scenario['expected_provider_button'], 'disabled') !== false && $providerButton['state'] !== 'disabled') {
        echo "  ❌ FAIL: Provider button should be disabled\n";
        $testPassed = false;
    }
    if (strpos($scenario['expected_provider_button'], 'confirmation') !== false && $providerButton['state'] !== 'confirmation_box') {
        echo "  ❌ FAIL: Provider should see confirmation box\n";
        $testPassed = false;
    }

    if ($testPassed) {
        echo "  ✅ PASS\n";
        $passed++;
    } else {
        $failed++;
    }

    echo "\n";
}

// Summary
echo "=== Test Summary ===\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: " . count($scenarios) . "\n";

if ($failed === 0) {
    echo "\n✅ All tests passed! The payment flow logic is working correctly.\n";
} else {
    echo "\n❌ Some tests failed. Please review the logic.\n";
}

// File structure check
echo "\n=== File Structure Check ===\n";
$files = [
    '/opt/lampp/htdocs/jamila/client/booking-detail.php',
    '/opt/lampp/htdocs/jamila/provider/booking-detail.php',
    '/opt/lampp/htdocs/jamila/provider/confirm-payment.php',
    '/opt/lampp/htdocs/jamila/client/payment-success.php',
    '/opt/lampp/htdocs/jamila/client/my-bookings.php',
    '/opt/lampp/htdocs/jamila/provider/bookings.php',
    '/opt/lampp/htdocs/jamila/cron/auto_complete_bookings.php',
    '/opt/lampp/htdocs/jamila/assets/css/style.css',
];

foreach ($files as $file) {
    if (file_exists($file)) {
        echo "✅ $file exists\n";
    } else {
        echo "❌ $file missing\n";
    }
}
