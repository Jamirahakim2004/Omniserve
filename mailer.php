<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

function sendWelcomeEmailPHPMailer($toEmail, $toName, $role = "client") {
    $mail = new PHPMailer(true);

    try {
        // Load .env if available
        try {
            $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
            $dotenv->load();
        } catch (\Dotenv\Exception\InvalidPathException $e) {
            error_log('mailer: .env file not found at ' . __DIR__ . '/../ — SMTP credentials may be missing');
        }

        $smtpUser = $_ENV['GMAIL_USER'] ?? '';
        $smtpPass = $_ENV['GMAIL_PASS'] ?? '';

        if (empty($smtpUser) || empty($smtpPass)) {
            error_log('mailer: SMTP credentials (GMAIL_USER / GMAIL_PASS) not configured — skipping email to ' . $toEmail);
            return false;
        }

        // SMTP Config
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Recipients
        $mail->setFrom($smtpUser, 'jamila');
        $mail->addAddress($toEmail, $toName);

        // Email content
        $mail->isHTML(true);
        $mail->Subject = 'Welcome! Registration Successful';
        $mail->Body    = "<h2>Welcome, " . htmlspecialchars($toName) . "!</h2>
                          <p>Your account has been created successfully.</p>";
        $mail->AltBody = "Welcome $toName! Your account has been created.";

        $mail->send();
        return true;

    } catch (Exception $e) {
        error_log("Email send failed for {$toEmail}: " . ($mail->ErrorInfo ?: $e->getMessage()));
        return false;
    }
}
