<?php
declare(strict_types=1);

/** The 6-digit code emailed at an account's first login. Settings are in config/config.php. */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';

/** The live code row, with ages worked out by the database clock. */
function login_code_row(int $credentialId, bool $lock = false): ?array
{
    $s = db()->prepare(
        'SELECT code_hash, attempts,
                GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS seconds_left,
                TIMESTAMPDIFF(SECOND, sent_at, NOW()) AS age
           FROM login_codes WHERE credential_id = ?' . ($lock ? ' FOR UPDATE' : '')
    );
    $s->execute([$credentialId]);
    return $s->fetch() ?: null;
}

/**
 * Emails a new code (any older one stops working).
 * Returns 'sent', 'logged' (development outbox), 'wait' (one was sent moments ago) or 'failed'.
 */
function issue_login_code(int $credentialId, string $email): string
{
    $row = login_code_row($credentialId);
    if ($row && (int) $row['age'] < LOGIN_CODE_RESEND_SECONDS) {
        return 'wait';
    }

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare(
        'REPLACE INTO login_codes (credential_id, code_hash, sent_at, expires_at, attempts)
         VALUES (?, ?, NOW(), NOW() + INTERVAL ? SECOND, 0)'
    )->execute([$credentialId, password_hash($code, PASSWORD_DEFAULT), LOGIN_CODE_TTL_SECONDS]);

    $minutes = (int) (LOGIN_CODE_TTL_SECONDS / 60);
    $result  = send_mail($email, 'Your BioLoop login code',
        "Your BioLoop login code is: {$code}\n\nIt works for {$minutes} minutes. If you did not try to log in, tell your BioLoop admin.");

    if ($result === 'failed') {
        db()->prepare('DELETE FROM login_codes WHERE credential_id = ?')->execute([$credentialId]);
    }
    return $result;
}

/** Returns null when the code is right (and uses it up), otherwise what to tell the person. */
function check_login_code(int $credentialId, string $code): ?string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $row = login_code_row($credentialId, true);
        if (!$row || (int) $row['seconds_left'] <= 0) {
            $error = 'That code has expired. Request a new one.';
        } elseif ((int) $row['attempts'] >= LOGIN_CODE_MAX_ATTEMPTS) {
            $error = 'Too many wrong codes. Request a new one.';
        } elseif (!password_verify($code, $row['code_hash'])) {
            $pdo->prepare('UPDATE login_codes SET attempts = attempts + 1 WHERE credential_id = ?')->execute([$credentialId]);
            $error = 'That code is not correct.';
        } else {
            $pdo->prepare('DELETE FROM login_codes WHERE credential_id = ?')->execute([$credentialId]);
            $pdo->prepare('UPDATE user_credentials SET needs_code = 0 WHERE credential_id = ?')->execute([$credentialId]);
            $error = null;
        }
        $pdo->commit();
        return $error;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** 'juandelacruz@gmail.com' -> 'ju***@gmail.com' */
function mask_email(string $email): string
{
    [$name, $domain] = explode('@', $email, 2) + [1 => ''];
    return mb_substr($name, 0, min(2, mb_strlen($name))) . '***@' . $domain;
}
