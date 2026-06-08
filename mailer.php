<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

function sendWelcomeEmailPHPMailer($toEmail, $toName, $role = "client") {
    $mail = new PHPMailer(true);

    try {
        // SMTP Config
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
        try {
            $dotenv->load();
        } catch (\Dotenv\Exception\InvalidPathException $e) {
            // .env not found — continue without loading environment file
        }

        $mail->Username = $_ENV['GMAIL_USER'] ?? '';
        $mail->Password = $_ENV['GMAIL_PASS'] ?? '';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Recipients
        $fromEmail = $_ENV['GMAIL_USER'] ?? SMTP_FROM_EMAIL;
        $mail->setFrom($fromEmail, APP_NAME);
        $mail->addAddress($toEmail, $toName);

        // Email content
        $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
        $mail->isHTML(true);
        $mail->Subject = 'Welcome! Registration Successful';
        $mail->Body    = "<h2>Welcome, {$safeName}!</h2>
                          <p>Your account has been created successfully.</p>";
        $mail->AltBody = "Welcome {$safeName}! Your account has been created.";

        $mail->send();
        return true;

    } catch (Exception $e) {
        error_log("Email failed: {$mail->ErrorInfo}");
        return false;
    }
}
