<?php
/**
 * Standalone test script for email sending
 * Run this from command line: php test-email.php
 * This tests the SMTP configuration independently of the registration flow
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

echo "=== Email Test Script ===\n\n";

// Load .env
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/');
try {
    $dotenv->load();
    echo "[OK] .env loaded from: " . __DIR__ . "/\n";
} catch (\Dotenv\Exception\InvalidPathException $e) {
    echo "[ERROR] .env not found at: " . __DIR__ . "/\n";
    exit(1);
}

// Display config (masked)
$user = $_ENV['GMAIL_USER'] ?? 'NOT SET';
$pass = $_ENV['GMAIL_PASS'] ?? 'NOT SET';
$passMasked = $pass === 'NOT SET' ? 'NOT SET' : (strlen($pass) > 0 ? '***' . substr($pass, -4) : 'EMPTY');

echo "\n--- SMTP Configuration ---\n";
echo "Host: smtp.gmail.com\n";
echo "Port: 587\n";
echo "Encryption: STARTTLS\n";
echo "Username: $user\n";
echo "Password: $passMasked\n";
echo "From: jamirahakim05@gmail.com\n";
echo "\n";

// Test email recipient - CHANGE THIS to your email for testing
$testEmail = 'jamirahakim05@gmail.com'; // Using the sender email for testing
$testName = 'Test User';

echo "--- Sending Test Email ---\n";
echo "To: $testEmail\n";
echo "Name: $testName\n\n";

$mail = new PHPMailer(true);

try {
    // SMTP Config
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $_ENV['GMAIL_USER'] ?? '';
    $mail->Password   = $_ENV['GMAIL_PASS'] ?? '';
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    // Enable verbose debugging
    $mail->SMTPDebug = 2;
    $mail->Debugoutput = function($str, $level) {
        echo "[SMTP] $str\n";
    };

    // Recipients
    $mail->setFrom('jamirahakim05@gmail.com', 'jamila');
    $mail->addAddress($testEmail, $testName);

    // Email content
    $mail->isHTML(true);
    $mail->Subject = 'Test Email from Jamila';
    $mail->Body    = "<h2>Test Email</h2>
                      <p>This is a test email from the Jamila application.</p>
                      <p>If you receive this, your SMTP configuration is working correctly.</p>
                      <p>Sent at: " . date('Y-m-d H:i:s') . "</p>";
    $mail->AltBody = "Test Email - This is a test email from the Jamila application.";

    echo "Attempting to send...\n";
    $mail->send();
    echo "\n[SUCCESS] Email sent successfully to: $testEmail\n";
    echo "Please check your inbox (and spam folder)\n";

} catch (Exception $e) {
    echo "\n[FAILED] Email could not be sent.\n";
    echo "Error: {$mail->ErrorInfo}\n";
    echo "Exception: " . $e->getMessage() . "\n";
    exit(1);
}
