<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';

$form = (string)($_GET['form'] ?? 'login');
if (!in_array($form, ['login', 'register', 'admin'], true)) {
    $form = 'login';
}

$sameSite = ($form === 'admin') ? 'Strict' : 'Lax';
startSecureSession($sameSite, ($form === 'admin') ? 1800 : 3600);
$code = generateImageCaptchaCode($form);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$w = 156;
$h = 46;

// Prefer distorted PNG via PHP GD (enabled by default on Hostinger)
if (function_exists('imagecreatetruecolor') && function_exists('imagepng')) {
    $img = imagecreatetruecolor($w, $h);
    $bg  = imagecolorallocate($img, 253, 246, 238);
    imagefilledrectangle($img, 0, 0, $w, $h, $bg);

    // Background noise lines
    for ($i = 0; $i < 7; $i++) {
        $lc = imagecolorallocate($img, random_int(175, 220), random_int(135, 180), random_int(120, 165));
        imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $lc);
    }

    // Background noise dots
    for ($i = 0; $i < 160; $i++) {
        $dc = imagecolorallocate($img, random_int(150, 210), random_int(110, 165), random_int(100, 150));
        imagesetpixel($img, random_int(0, $w - 1), random_int(0, $h - 1), $dc);
    }

    // Draw each character on a small temp canvas, scale up & slightly offset vertically
    $charW = 24;
    $startX = 14;
    $len = strlen($code);
    for ($i = 0; $i < $len; $i++) {
        $ch = $code[$i];
        $tmp = imagecreatetruecolor(14, 18);
        $tbg = imagecolorallocate($tmp, 253, 246, 238);
        imagefilledrectangle($tmp, 0, 0, 14, 18, $tbg);
        imagecolortransparent($tmp, $tbg);

        // Alternate deep BHU maroon and dark bronze/ink
        if ($i % 2 === 0) {
            $tc = imagecolorallocate($tmp, random_int(95, 130), random_int(12, 26), random_int(18, 32));
        } else {
            $tc = imagecolorallocate($tmp, random_int(45, 85), random_int(35, 55), random_int(10, 25));
        }
        imagestring($tmp, 5, 2, 1, $ch, $tc);

        // Slight rotation if available
        $angle = random_int(-14, 14);
        if (function_exists('imagerotate')) {
            $rot = @imagerotate($tmp, $angle, $tbg);
            if ($rot) {
                imagecolortransparent($rot, $tbg);
                imagedestroy($tmp);
                $tmp = $rot;
            }
        }

        $sw = imagesx($tmp);
        $sh = imagesy($tmp);
        $dstX = $startX + ($i * $charW) + random_int(-2, 2);
        $dstY = random_int(5, 12);
        imagecopyresampled($img, $tmp, $dstX, $dstY, 0, 0, (int)($sw * 1.55), (int)($sh * 1.55), $sw, $sh);
        imagedestroy($tmp);
    }

    // Foreground thin strikethrough curve
    for ($i = 0; $i < 2; $i++) {
        $fc = imagecolorallocate($img, 184, 134, 11);
        imageline($img, 4, random_int(10, $h - 10), $w - 4, random_int(10, $h - 10), $fc);
    }

    header('Content-Type: image/png');
    imagepng($img);
    imagedestroy($img);
    exit;
}

// Fallback: Distorted SVG image (if GD is unavailable)
header('Content-Type: image/svg+xml; charset=UTF-8');
$lines = '';
for ($i = 0; $i < 6; $i++) {
    $x1 = random_int(0, $w); $y1 = random_int(0, $h);
    $x2 = random_int(0, $w); $y2 = random_int(0, $h);
    $lines .= "<line x1=\"$x1\" y1=\"$y1\" x2=\"$x2\" y2=\"$y2\" stroke=\"#d4a537\" stroke-opacity=\"0.45\" stroke-width=\"1.4\"/>";
}
$charsSvg = '';
for ($i = 0; $i < strlen($code); $i++) {
    $x = 18 + ($i * 26) + random_int(-2, 2);
    $y = 30 + random_int(-4, 4);
    $rot = random_int(-16, 16);
    $col = ($i % 2 === 0) ? '#7A1216' : '#3B2305';
    $ch = htmlspecialchars($code[$i], ENT_QUOTES, 'UTF-8');
    $charsSvg .= "<text x=\"$x\" y=\"$y\" fill=\"$col\" font-family=\"monospace\" font-size=\"22\" font-weight=\"800\" transform=\"rotate($rot $x $y)\">$ch</text>";
}
echo "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$w\" height=\"$h\" viewBox=\"0 0 $w $h\">"
   . "<rect width=\"100%\" height=\"100%\" fill=\"#fdf6ee\"/>"
   . $lines . $charsSvg . "</svg>";
