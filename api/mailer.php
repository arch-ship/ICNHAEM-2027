<?php
/**
 * ICNHAEM-2027 Mail Helper
 * Sends authenticated SSL SMTP emails via Hostinger (smtp.hostinger.com:465)
 * with modern HTML templates + dark digit-tile OTP card + Gmail native code detection.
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

/**
 * Builds the dark-card individual digit-tile OTP block (matching the requested screenshot)
 * paired with a blue pill action button and clean code text for Gmail's native Copy Code chip.
 */
function buildOtpCardHtml(string $code, string $label = 'Code requested', string $actionUrl = '', string $actionText = ''): string
{
    $digits = str_split(preg_replace('/[^0-9A-Za-z]/', '', $code));
    $tilesHtml = '';
    foreach ($digits as $d) {
        $safeD = htmlspecialchars($d, ENT_QUOTES, 'UTF-8');
        $tilesHtml .= '<td style="padding:0 6px 0 0;">'
                    . '<div style="width:38px;height:46px;line-height:46px;text-align:center;background-color:#0d1117;border:1px solid #30363d;border-radius:8px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:24px;font-weight:700;color:#ffffff;">'
                    . $safeD
                    . '</div></td>';
    }

    $btnHtml = '';
    if ($actionUrl !== '' && $actionText !== '') {
        $safeUrl  = htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8');
        $safeText = htmlspecialchars($actionText, ENT_QUOTES, 'UTF-8');
        $btnHtml  = '<div style="margin-top:18px;">'
                  . '<a href="' . $safeUrl . '" style="display:inline-block;background-color:#0b66a2;color:#ffffff;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Helvetica,Arial,sans-serif;font-size:14px;font-weight:700;text-decoration:none;padding:10px 24px;border-radius:999px;">'
                  . $safeText
                  . '</a></div>';
    }

    $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $safeCode  = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

    return '<div style="margin:20px 0;padding:22px 20px;background-color:#1c2128;border:1px solid #30363d;border-radius:12px;">'
         . '<div style="font-size:14px;font-weight:600;color:#e6edf3;margin:0 0 14px 0;">' . $safeLabel . '</div>'
         . '<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr>' . $tilesHtml . '</tr></table>'
         . $btnHtml
         . '<div style="margin-top:14px;font-size:12px;color:#9198a1;">Verification code: <strong style="color:#ffffff;letter-spacing:2px;">' . $safeCode . '</strong></div>'
         . '</div>';
}

/**
 * Wraps email content in a clean, GitHub-inspired HTML card with BHU maroon/gold header.
 */
function buildModernEmailHtml(string $heading, string $innerHtml, string $footerNote = ''): string
{
    $confName = defined('CONF_NAME') ? CONF_NAME : 'ICNHAEM-2027';
    $siteMail = defined('SITE_EMAIL') ? SITE_EMAIL : 'info@icnhaem2027.com';
    $footer   = $footerNote !== ''
        ? $footerNote
        : "You received this automated email from $confName (Department of Physics, Banaras Hindu University, Varanasi).";

    return '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background-color:#f6f8fa;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Helvetica,Arial,sans-serif;color:#24292f;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f6f8fa;padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:540px;background-color:#ffffff;border:1px solid #d0d7de;border-radius:8px;overflow:hidden;">
          <tr>
            <td style="background-color:#7A1216;padding:20px 28px;text-align:center;border-bottom:3px solid #D4A537;">
              <div style="font-size:18px;font-weight:800;letter-spacing:0.06em;color:#ffffff;">' . htmlspecialchars($confName, ENT_QUOTES, 'UTF-8') . '</div>
              <div style="font-size:12px;color:#FDE68A;margin-top:4px;">Banaras Hindu University &middot; Varanasi, India</div>
            </td>
          </tr>
          <tr>
            <td style="padding:28px;">
              <h1 style="margin:0 0 16px;font-size:20px;font-weight:700;color:#1f2328;line-height:1.3;">' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</h1>
              ' . $innerHtml . '
            </td>
          </tr>
        </table>
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:540px;margin-top:16px;">
          <tr>
            <td style="text-align:center;font-size:12px;color:#656d76;line-height:1.5;padding:0 12px;">
              ' . htmlspecialchars($footer, ENT_QUOTES, 'UTF-8') . '<br>
              Need help? Contact <a href="mailto:' . htmlspecialchars($siteMail, ENT_QUOTES, 'UTF-8') . '" style="color:#7A1216;text-decoration:none;">' . htmlspecialchars($siteMail, ENT_QUOTES, 'UTF-8') . '</a>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
}

function sendConferenceMail(string $to, string $subject, string $body, string $replyTo = '', bool $isHtml = false): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $safeSubject = preg_replace('/[\r\n]+/', ' ', $subject);
    $fromEmail   = defined('SMTP_USER') && SMTP_USER !== '' ? SMTP_USER : SITE_EMAIL;
    $fromName    = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : CONF_NAME;
    $replyEmail  = ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) ? $replyTo : SITE_EMAIL;
    $contentType = $isHtml ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8';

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
                $headers .= "Content-Type: $contentType\r\n";
                $headers .= "Content-Transfer-Encoding: base64\r\n\r\n";

                $encodedBody = chunk_split(base64_encode($body));
                fwrite($sock, $headers . rtrim($encodedBody) . "\r\n.\r\n");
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
    $headers .= "Content-Type: $contentType\r\n";
    return @mail($to, $safeSubject, $body, $headers);
}
