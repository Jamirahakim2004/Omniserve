<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

// Log SMTP config at startup
function logSmtpConfig() {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/');
    try {
        $dotenv->load();
    } catch (\Dotenv\Exception\InvalidPathException $e) {
        error_log("[SMTP CONFIG] .env file not found at: " . __DIR__ . '/');
        return;
    }

    $user = $_ENV['GMAIL_USER'] ?? 'NOT SET';
    $pass = $_ENV['GMAIL_PASS'] ?? 'NOT SET';
    $passMasked = $pass === 'NOT SET' ? 'NOT SET' : (strlen($pass) > 0 ? '***' . substr($pass, -4) : 'EMPTY');

    error_log("[SMTP CONFIG] Host: smtp.gmail.com");
    error_log("[SMTP CONFIG] Port: 587");
    error_log("[SMTP CONFIG] Encryption: STARTTLS");
    error_log("[SMTP CONFIG] Username: " . $user);
    error_log("[SMTP CONFIG] Password: " . $passMasked);
    error_log("[SMTP CONFIG] From: jamirahakim05@gmail.com");
}

// Call at startup
logSmtpConfig();

function sendWelcomeEmailPHPMailer($toEmail, $toName, $role = "client") {
    error_log("[EMAIL SEND] Starting email send to: $toEmail, name: $toName, role: $role");

    $mail = new PHPMailer(true);

    try {
        // SMTP Config
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;

        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/');
        try {
            $dotenv->load();
            error_log("[EMAIL SEND] .env loaded successfully");
        } catch (\Dotenv\Exception\InvalidPathException $e) {
            error_log("[EMAIL SEND] .env not found at: " . __DIR__ . '/');
        }

        $mail->Username = $_ENV['GMAIL_USER'] ?? '';
        $mail->Password = $_ENV['GMAIL_PASS'] ?? '';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Enable debugging (set to 0 for production, 1 for client messages, 2 for full SMTP conversation)
        $mail->SMTPDebug = 1; // 0 = off, 1 = client messages, 2 = client and server messages
        $mail->Debugoutput = function($str, $level) {
            error_log("[SMTP DEBUG] $str");
        };

        error_log("[EMAIL SEND] SMTP config set - Host: {$mail->Host}, Port: {$mail->Port}, User: {$mail->Username}");

        // Recipients
        $mail->setFrom('jamirahakim05@gmail.com', 'jamila');
        $mail->addAddress($toEmail, $toName);
        error_log("[EMAIL SEND] Recipients set - From: jamirahakim05@gmail.com, To: $toEmail");

        // Email content
        $mail->isHTML(true);
        $mail->Subject = 'Welcome! Registration Successful';
        $mail->Body    = "<h2>Welcome, $toName!</h2>
                          <p>Your account has been created successfully.</p>";
        $mail->AltBody = "Welcome $toName! Your account has been created.";
        error_log("[EMAIL SEND] Email content set - Subject: {$mail->Subject}");

        error_log("[EMAIL SEND] Attempting to send...");
        $mail->send();
        error_log("[EMAIL SEND] SUCCESS - Email sent successfully to: $toEmail");
        return true;

    } catch (Exception $e) {
        error_log("[EMAIL SEND] FAILED - Error: {$mail->ErrorInfo}");
        error_log("[EMAIL SEND] FAILED - Exception: " . $e->getMessage());
        return false;
    }
}
