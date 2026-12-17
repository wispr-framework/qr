<?php

declare(strict_types=1);

/**
 * QR: pure-PHP matrix and modern SVG render.
 */

require __DIR__ . '/bootstrap.php';

use Wispr\Qr\Qr;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;

    if ($ok) {
        $pass++;
        echo "  ok   $label\n";

        return;
    }

    $fail++;
    echo "  FAIL $label" . ($detail === '' ? '' : " — {$detail}") . "\n";
}

echo "the matrix is a real QR symbol\n";

$m = Qr::matrix('HELLO');
check('HELLO fits a version 1 symbol (21×21)', count($m) === 21 && count($m[0]) === 21);
check('the three finder patterns have dark corners', $m[0][0] && $m[0][6] && $m[6][0] && $m[0][20] && $m[20][0]);
check('the separator keeps a light ring around a finder', $m[7][7] === false && $m[7][0] === false && $m[0][7] === false);
check('the timing pattern alternates', $m[6][8] === true && $m[6][9] === false && $m[6][10] === true);

$uri = 'otpauth://totp/GiftKeepr:fred@example.com?secret=ABCDEFGHIJKLMNOPQRSTUVWXYZ234567&issuer=GiftKeepr';
$big = Qr::matrix($uri);
check('a TOTP URI still fits with room for a centre badge', count($big) >= 37 && count($big) <= 61, (string) count($big));

echo "\nthe SVG is modern, self-contained and carries a logo\n";

$svg = Qr::svg($uri, [
    'logo' => '<path d="M4 20h4L18.5 9.5a2.1 2.1 0 0 0-3-3L5 17v3z"/><path d="M13.5 6.5l4 4"/>',
    'label' => 'QR code double authentification',
]);
check('it is an inline SVG with a quiet zone', str_starts_with($svg, '<svg xmlns="http://www.w3.org/2000/svg"')
    && preg_match('/viewBox="0 0 (\d+) \1"/', $svg, $vb) === 1
    && (int) $vb[1] === count($big) + 8);
check('the modules are rounded squares', str_contains($svg, '<rect id="q') && str_contains($svg, 'rx=".33"')
    && str_contains($svg, '<use href="#q'));
check('the finders are rounded eyes, not square blocks', substr_count($svg, 'rx="1.65"') === 3
    && substr_count($svg, 'rx="1.15"') === 3 && substr_count($svg, 'rx=".72"') === 3);
check('the centre badge holds the logo on a light rounded pad',
    str_contains($svg, 'viewBox="0 0 24 24"') && str_contains($svg, 'M4 20h4L18.5 9.5')
    && str_contains($svg, 'stroke="#1f5c48"'));
check('the label is escaped and exposed to assistive tech',
    str_contains($svg, 'role="img"') && str_contains($svg, 'aria-label="QR code double authentification"'));
check('no script or external reference rides along', !str_contains($svg, '<script')
    && !str_contains($svg, 'href="http') && !preg_match('/<image|url\(/i', $svg));

$plain = Qr::svg('HELLO', ['dark' => 'not-a-colour', 'light' => '#fff', 'size' => 400, 'label' => '']);
check('invalid colours fall back and size is respected',
    str_contains($plain, 'fill="#1f5c48"') && str_contains($plain, 'fill="#ffffff"')
    && str_contains($plain, 'width="400" height="400"') && str_contains($plain, '<title>QR code</title>'));
check('without a logo there is no badge and no nested svg', !str_contains($plain, 'viewBox="0 0 24 24"')
    && substr_count($plain, '<svg') === 1);

echo "\nqr: $pass passed" . ($fail > 0 ? ", $fail failed" : '') . "\n";
exit($fail > 0 ? 1 : 0);
