<?php
/**
 * Optional Gmail SMTP Mail Configuration for BookShelf
 *
 * By default (MAIL_ENABLED = false), BookShelf runs in Local XAMPP Verification Mode
 * so password recovery works immediately offline without an internet mail server.
 *
 * To send real emails through a Gmail account:
 *   1. Enable 2-Step Verification on your Gmail account and create an App Password.
 *   2. Set MAIL_ENABLED to true and enter your Gmail address & 16-char App Password below.
 */

declare(strict_types=1);

define('MAIL_ENABLED', false);
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', '');
define('SMTP_APP_PASSWORD', '');
define('MAIL_FROM_NAME', 'BookShelf Library');

/**
 * Send a plain-text recovery email via Gmail SMTP (STARTTLS) using native PHP sockets.
 *
 * @return array{sent: bool, mode: string, error?: string}
 */
function send_recovery_email(string $toEmail, string $recipientName, string $otpCode): array
{
    if (!MAIL_ENABLED || SMTP_USERNAME === '' || SMTP_APP_PASSWORD === '') {
        return ['sent' => false, 'mode' => 'local_verification'];
    }

    $subject = 'BookShelf Password Reset Verification Code';
    $body = "Hello {$recipientName},\r\n\r\n"
        . "We received a request to reset your BookShelf Library password.\r\n\r\n"
        . "Your 6-digit verification code is: {$otpCode}\r\n\r\n"
        . "This code expires in 15 minutes. If you did not request a password reset, you can ignore this email.\r\n\r\n"
        . "— " . MAIL_FROM_NAME . "\r\n";

    $result = send_via_gmail_smtp($toEmail, $recipientName, $subject, $body);
    if ($result === true) {
        return ['sent' => true, 'mode' => 'gmail_smtp'];
    }

    error_log('BookShelf Gmail SMTP error: ' . $result);
    return [
        'sent'  => false,
        'mode'  => 'local_verification',
        'error' => 'Could not deliver via Gmail SMTP; fell back to local verification.',
    ];
}

/**
 * Lightweight pure-PHP STARTTLS SMTP client for smtp.gmail.com:587 (no Composer needed).
 *
 * @return true|string True on success, error message string on failure.
 */
function send_via_gmail_smtp(string $toEmail, string $toName, string $subject, string $body): bool|string
{
    $socket = @stream_socket_client(
        'tcp://' . SMTP_HOST . ':' . SMTP_PORT,
        $errno,
        $errstr,
        12
    );
    if (!$socket) {
        return "Connection failed: {$errstr} ({$errno})";
    }
    stream_set_timeout($socket, 12);

    $read = static function () use ($socket): string {
        $data = '';
        while (($line = fgets($socket, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };

    $expect = static function (string $cmd, int $expectedCode) use ($socket, $read): bool {
        if ($cmd !== '') {
            fwrite($socket, $cmd . "\r\n");
        }
        $response = $read();
        return (int) substr($response, 0, 3) === $expectedCode;
    };

    if (!$expect('', 220)) {
        fclose($socket);
        return 'SMTP greeting failed.';
    }
    if (!$expect('EHLO localhost', 250)) {
        fclose($socket);
        return 'EHLO failed.';
    }
    if (!$expect('STARTTLS', 220)) {
        fclose($socket);
        return 'STARTTLS failed.';
    }
    if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        fclose($socket);
        return 'TLS handshake failed.';
    }
    if (!$expect('EHLO localhost', 250)) {
        fclose($socket);
        return 'Post-TLS EHLO failed.';
    }
    if (!$expect('AUTH LOGIN', 334)) {
        fclose($socket);
        return 'AUTH LOGIN failed.';
    }
    if (!$expect(base64_encode(SMTP_USERNAME), 334)) {
        fclose($socket);
        return 'SMTP username rejected.';
    }
    if (!$expect(base64_encode(SMTP_APP_PASSWORD), 235)) {
        fclose($socket);
        return 'SMTP app password rejected.';
    }

    $cleanFrom = str_replace(["\r", "\n"], '', SMTP_USERNAME);
    $cleanTo   = str_replace(["\r", "\n"], '', $toEmail);
    $cleanName = str_replace(["\r", "\n"], '', $toName);
    $cleanSubj = str_replace(["\r", "\n"], '', $subject);

    if (!$expect('MAIL FROM:<' . $cleanFrom . '>', 250)) {
        fclose($socket);
        return 'MAIL FROM rejected.';
    }
    if (!$expect('RCPT TO:<' . $cleanTo . '>', 250)) {
        fclose($socket);
        return 'RCPT TO rejected.';
    }
    if (!$expect('DATA', 354)) {
        fclose($socket);
        return 'DATA rejected.';
    }

    $headers = 'From: ' . MAIL_FROM_NAME . ' <' . $cleanFrom . ">\r\n"
        . 'To: ' . $cleanName . ' <' . $cleanTo . ">\r\n"
        . 'Subject: ' . $cleanSubj . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "\r\n";

    // Escape leading dots per RFC 5321
    $safeBody = preg_replace('/^\./m', '..', $body);
    fwrite($socket, $headers . $safeBody . "\r\n.\r\n");

    if (!$expect('', 250)) {
        fclose($socket);
        return 'Message body rejected.';
    }

    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return true;
}
