<?php

/**
 * Plain-text e-mail through the server's own mail service (PHP mail(), works on cPanel without a password).
 * MAIL_DRIVER 'log' (the default outside production) writes the message to storage/mail.log instead of sending it.
 */
class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        // nothing typed by a user may add header lines
        $subject = trim((string) preg_replace('/[\r\n]+/', ' ', $subject));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (MAIL_DRIVER === 'log') {
            $entry = '--- ' . date('Y-m-d H:i:s') . "\nTo: $to\nSubject: $subject\n\n$body\n\n";
            return file_put_contents(STORAGE_PATH . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
        }

        $headers = [
            'From' => mb_encode_mimeheader(APP_NAME, 'UTF-8') . ' <' . MAIL_FROM . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
        ];
        $extra = filter_var(MAIL_FROM, FILTER_VALIDATE_EMAIL) ? '-f' . MAIL_FROM : '';
        $sent = @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), str_replace("\n", "\r\n", $body), $headers, $extra);
        if (!$sent) {
            error_log('Mailer: the server did not accept the message "' . $subject . '"');
        }
        return $sent;
    }
}
