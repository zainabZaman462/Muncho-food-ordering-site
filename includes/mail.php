<?php

function muncho_mail_config()
{
    return [
        'host' => 'smtp.gmail.com',
        'username' => 'your-gmail-address@gmail.com',
        'password' => 'your-gmail-app-password',
        'port' => 587,
        'from_email' => 'noreply@muncho.test',
        'from_name' => APP_NAME,
    ];
}

function send_muncho_email($pdo, $email, $recipientType, $recipientId, $subject, $message)
{
    $status = 'queued';
    $error = 'SMTP placeholders configured for FYP simulation. Install PHPMailer and add Gmail credentials to enable real sending.';

    if (class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
        try {
            $config = muncho_mail_config();
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $config['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $config['username'];
            $mail->Password = $config['password'];
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $config['port'];
            $mail->setFrom($config['from_email'], $config['from_name']);
            $mail->addAddress($email);
            $mail->Subject = $subject;
            $mail->Body = $message;
            $mail->send();
            $status = 'sent';
            $error = null;
        } catch (Throwable $exception) {
            $status = 'failed';
            $error = $exception->getMessage();
        }
    }

    if (function_exists('simulated_email_log')) {
        simulated_email_log($pdo, $email, $recipientType, $recipientId, $subject, $message, $status, $error);
    }

    return $status === 'sent';
}
