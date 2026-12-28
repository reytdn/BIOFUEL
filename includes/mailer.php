<?php
declare(strict_types=1);

/**
 * Sends plain-text email over SMTP (no Composer or mail server needed). Settings: config/mail.local.php.
 * While that file is missing and APP_DEBUG is true, messages are written to storage/mail-outbox.php instead,
 * so the system can be tried on a development computer.
 */

require_once __DIR__ . '/../config/config.php';

function mail_is_configured(): bool
{
    return defined('MAIL_SMTP_HOST') && MAIL_SMTP_HOST !== '';
}

/** Returns 'sent', 'logged' (development outbox) or 'failed'. Never throws. */
function send_mail(string $to, string $subject, string $body): string
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return 'failed';
    }
    try {
        if (mail_is_configured()) {
            smtp_send($to, $subject, $body);
            return 'sent';
        }
        if (APP_DEBUG) {
            $file = __DIR__ . '/../storage/mail-outbox.php';
            if (!is_file($file)) {
                // The first line stops the web server from ever showing the contents.
                file_put_contents($file, "<?php exit; ?>\n");
            }
            $entry = '---- ' . date('Y-m-d H:i:s') . "\nTo: {$to}\nSubject: {$subject}\n\n{$body}\n\n";
            return file_put_contents($file, $entry, FILE_APPEND | LOCK_EX) === false ? 'failed' : 'logged';
        }
        error_log('[BioLoop] Email is not set up (config/mail.local.php).');
    } catch (Throwable $e) {
        error_log('[BioLoop] Email failed: ' . $e->getMessage());
    }
    return 'failed';
}

function smtp_send(string $to, string $subject, string $body): void
{
    $port = (int) MAIL_SMTP_PORT;
    $url  = ($port === 465 ? 'ssl://' : 'tcp://') . MAIL_SMTP_HOST . ':' . $port;
    $conn = @stream_socket_client($url, $errno, $errstr, 10);
    if (!$conn) {
        throw new RuntimeException("Cannot connect to the mail server: {$errstr}");
    }
    stream_set_timeout($conn, 10);

    $read = function (int $expect) use ($conn): void {
        do {
            $line = fgets($conn, 1024);
            if ($line === false) {
                throw new RuntimeException('The mail server stopped answering.');
            }
        } while (isset($line[3]) && $line[3] === '-');   // multi-line reply
        if ((int) substr($line, 0, 3) !== $expect) {
            throw new RuntimeException('Mail server said: ' . trim($line));
        }
    };
    $cmd = function (string $line, int $expect) use ($conn, $read): void {
        fwrite($conn, $line . "\r\n");
        $read($expect);
    };

    try {
        $read(220);
        $cmd('EHLO bioloop', 250);
        if ($port !== 465) {
            $cmd('STARTTLS', 220);
            if (!stream_socket_enable_crypto($conn, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Could not start a secure connection.');
            }
            $cmd('EHLO bioloop', 250);
        }
        $cmd('AUTH LOGIN', 334);
        $cmd(base64_encode(MAIL_SMTP_USER), 334);
        $cmd(base64_encode(str_replace(' ', '', MAIL_SMTP_PASS)), 235);
        $cmd('MAIL FROM:<' . MAIL_FROM . '>', 250);
        $cmd('RCPT TO:<' . $to . '>', 250);
        $cmd('DATA', 354);

        $clean   = fn (string $s) => str_replace(["\r", "\n"], '', $s);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $clean(MAIL_FROM_NAME) . ' <' . MAIL_FROM . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($clean($subject)) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@bioloop>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        // base64 keeps lines short and never starts a line with "."
        $cmd(implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n") . '.', 250);
        fwrite($conn, "QUIT\r\n");
    } finally {
        fclose($conn);
    }
}

/** Tells a person their account is ready. The login code is sent later, at their first login. */
function send_account_ready_email(string $to, string $firstName, bool $selfRequested): string
{
    $how = $selfRequested
        ? 'Log in with this email and the password you chose when you signed up.'
        : 'Log in with this email and the temporary password the admin gives you.';
    return send_mail($to, 'Your BioLoop account is ready',
        "Hello {$firstName},\n\n" . ($selfRequested ? 'The admin approved your BioLoop account.' : 'An admin created a BioLoop account for you.')
        . "\n{$how}\n\nThe first time you log in, we will email you a 6-digit code to finish signing in.\n\nBioLoop");
}
