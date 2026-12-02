<?php
/**
 * ICNHAEM-2027 Mail Helper
 * Sends authenticated SSL SMTP emails via Hostinger (smtp.hostinger.com:465)
 * with automatic fallback to PHP mail() if SMTP_PASS is not configured.
 */

function smtpRead($sock): string
{
    $out = '';
    while ($line = fgets($sock, 515)) {
        $out .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $out;
}

function smtpCmd($sock, string $cmd, array $okCodes = [250, 235, 334, 354, 221]): bool
{
    fwrite($sock, $cmd . "\r\n");
    $resp = smtpRead($sock);
    $code = (int)substr($resp, 0, 3);
    return in_array($code, $okCodes, true);
}

function sendConferenceMail(string $to, string $subject, string $bodyText, string $replyTo = ''): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $safeSubject = preg_replace('/[\r\n]+/', ' ', $subject);
    $fromEmail   = defined('SMTP_USER') && SMTP_USER !== '' ? SMTP_USER : SITE_EMAIL;
    $fromName    = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : CONF_NAME;
    $replyEmail  = ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) ? $replyTo : SITE_EMAIL;

    // Use Hostinger SSL SMTP when SMTP_PASS is configured
    if (defined('SMTP_HOST') && defined('SMTP_PASS') && SMTP_PASS !== '') {
        $port = defined('SMTP_PORT') ? (int)SMTP_PORT : 465;
        $ctx  = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $sock = @stream_socket_client('ssl://' . SMTP_HOST . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if ($sock) {
            stream_set_timeout($sock, 12);
            smtpRead($sock); // 220 banner
            $host = $_SERVER['SERVER_NAME'] ?? 'icnhaem2027.com';
            if (
                smtpCmd($sock, "EHLO $host", [250]) &&
                smtpCmd($sock, "AUTH LOGIN", [334]) &&
                smtpCmd($sock, base64_encode($fromEmail), [334]) &&
                smtpCmd($sock, base64_encode(SMTP_PASS), [235]) &&
                smtpCmd($sock, "MAIL FROM:<$fromEmail>", [250]) &&
                smtpCmd($sock, "RCPT TO:<$to>", [250, 251]) &&
                smtpCmd($sock, "DATA", [354])
            ) {
                $headers  = "Date: " . date('r') . "\r\n";
                $headers .= "From: $fromName <$fromEmail>\r\n";
                $headers .= "Reply-To: $replyEmail\r\n";
                $headers .= "To: <$to>\r\n";
                $headers .= "Subject: =?UTF-8?B?" . base64_encode($safeSubject) . "?=\r\n";
                $headers .= "MIME-Version: 1.0\r\n";
                $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
                $headers .= "Content-Transfer-Encoding: 8bit\r\n\r\n";

                $cleanBody = str_replace(["\r\n", "\r"], "\n", $bodyText);
                $cleanBody = str_replace("\n.", "\n..", $cleanBody);
                $cleanBody = str_replace("\n", "\r\n", $cleanBody);

                fwrite($sock, $headers . $cleanBody . "\r\n.\r\n");
                $sentResp = smtpRead($sock);
                smtpCmd($sock, "QUIT", [221]);
                fclose($sock);
                return strpos($sentResp, '250') === 0;
            }
            fclose($sock);
        }
    }

    // Fallback to PHP mail()
    $headers  = "From: $fromName <$fromEmail>\r\n";
    $headers .= "Reply-To: $replyEmail\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    return @mail($to, $safeSubject, $bodyText, $headers);
}
