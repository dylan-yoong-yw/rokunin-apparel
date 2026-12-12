<?php
/*
 * Package 5: Email notifications (PHPMailer over SMTP)  – IR-07, IR-08, NFR-23
 *
 * Settings come from config/config.php (see config.example.php):
 *   SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_SECURE, MAIL_FROM, MAIL_FROM_NAME, APP_PUBLIC_URL
 *
 * send_email() tries up to 3 times and writes every result into the email_log table,
 * so an order is never lost just because the email server is down.
 */
require_once __DIR__ . '/lib/PHPMailer/Exception.php';
require_once __DIR__ . '/lib/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/lib/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

// Full link for emails, e.g. https://rokunin.infinityfreeapp.com/pages/payment.php?order_id=5
function absolute_url(string $path): string
{
    $base = defined('APP_PUBLIC_URL') ? rtrim(APP_PUBLIC_URL, '/') : 'http://localhost' . BASE_URL;
    return $base . '/' . ltrim($path, '/');
}

function mail_configured(): bool
{
    return defined('SMTP_HOST') && SMTP_HOST !== '' && defined('SMTP_USER') && SMTP_USER !== '';
}

/**
 * Send one HTML email.
 * $attachments = [['name' => 'receipt.pdf', 'data' => $pdfBytes, 'type' => 'application/pdf']]
 * Returns true when sent.
 */
function send_email(string $to, string $toName, string $subject, string $html, array $attachments = []): bool
{
    $error = '';
    $attempts = 0;
    $sent = false;

    if (!mail_configured()) {
        $error = 'SMTP is not configured in config/config.php';
    } else {
        // IR-08: try up to 3 times
        while (!$sent && $attempts < 3) {
            $attempts++;
            try {
                $mail = new PHPMailer(true);
                $mail->isSMTP();
                $mail->Host       = SMTP_HOST;
                $mail->Port       = defined('SMTP_PORT') ? (int) SMTP_PORT : 587;
                $mail->SMTPAuth   = true;
                $mail->Username   = SMTP_USER;
                $mail->Password   = SMTP_PASS;
                $secure = defined('SMTP_SECURE') ? SMTP_SECURE : 'tls';
                if ($secure === 'ssl')      $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                elseif ($secure === 'tls')  $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                else { $mail->SMTPSecure = ''; $mail->SMTPAutoTLS = false; } // '' = local test mail server only
                $mail->Timeout    = 15;
                $mail->CharSet    = 'UTF-8';

                $mail->setFrom((defined('MAIL_FROM') && MAIL_FROM !== '') ? MAIL_FROM : SMTP_USER,
                               defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Rokunin Apparel');
                $mail->addAddress($to, $toName);
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body    = email_layout($subject, $html);
                $mail->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>', '</tr>'], "\n", $html))));

                foreach ($attachments as $file) {
                    $mail->addStringAttachment($file['data'], $file['name'], PHPMailer::ENCODING_BASE64, $file['type'] ?? 'application/octet-stream');
                }

                $mail->send();
                $sent = true;
            } catch (MailException $ex) {
                $error = $mail->ErrorInfo ?: $ex->getMessage();
                if ($attempts < 3) sleep(1); // short pause before retrying
            }
        }
    }

    // Log every email (sent or failed) – NFR-23
    try {
        $s = db()->prepare('INSERT INTO email_log (recipient, subject, status, attempts, last_error) VALUES (?,?,?,?,?)');
        $s->execute([$to, mb_substr($subject, 0, 200), $sent ? 'sent' : 'failed', $attempts, $sent ? null : mb_substr($error, 0, 500)]);
    } catch (Throwable $ex) {
        error_log('email_log insert failed: ' . $ex->getMessage());
    }
    if (!$sent) error_log("Email to $to failed: $error");

    return $sent;
}

// Wraps the message in a simple branded layout (navy + orange, UIR-01)
function email_layout(string $title, string $inner): string
{
    return '<!DOCTYPE html><html><body style="margin:0;background:#f4f6fa;font-family:Arial,sans-serif;color:#1d2433">'
        . '<div style="max-width:600px;margin:0 auto;background:#fff">'
        . '<div style="background:#1F3864;color:#fff;padding:18px 24px;font-weight:bold;letter-spacing:2px">ROKUNIN <span style="color:#f2a36b">APPAREL</span></div>'
        . '<div style="padding:24px;font-size:15px;line-height:1.5"><h2 style="color:#1F3864;margin-top:0">' . e($title) . '</h2>' . $inner . '</div>'
        . '<div style="background:#eef1f6;padding:14px 24px;font-size:12px;color:#555">Wear the Spirit of Japan. This is an automatic email from Rokunin Apparel.</div>'
        . '</div></body></html>';
}

// Orange call-to-action button for emails
function email_button(string $label, string $link): string
{
    return '<p><a href="' . e($link) . '" style="display:inline-block;background:#C55A11;color:#fff;padding:12px 20px;border-radius:4px;text-decoration:none;font-weight:bold">' . e($label) . '</a></p>';
}
