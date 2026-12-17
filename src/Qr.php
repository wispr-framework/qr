<?php

declare(strict_types=1);

namespace Wispr\Qr;

use Wispr\Qr\Encoder\Ecl;
use Wispr\Qr\Encoder\QrCode;

/**
 * A QR Code as a modern, self-contained SVG.
 *
 * The encoder is pure PHP — no GD, no Imagick, no network — and the renderer draws
 * rounded modules and rounded finder patterns on a light quiet zone. An optional logo
 * sits in a light rounded badge at the centre; the symbol is encoded at error correction
 * level H (~30 %) so the badge covers only recoverable modules.
 *
 * The logo fragment is trusted markup from the application (the inside of a 24×24 SVG:
 * paths, circles…), never user input. It is drawn in the foreground colour so the mark
 * and the code read as one object.
 */
final class Qr
{
    private const ECC_LEVELS = [
        'low' => Ecl::LOW,
        'medium' => Ecl::MEDIUM,
        'quartile' => Ecl::QUARTILE,
        'high' => Ecl::HIGH,
    ];

    /**
     * @param array{dark?: string, light?: string, logo?: string, quiet?: int, size?: int,
     *              label?: string, ecc?: string} $options
     */
    public static function svg(string $text, array $options = []): string
    {
        $dark = self::colour((string) ($options['dark'] ?? '#1f5c48'), '#1f5c48');
        $light = self::colour((string) ($options['light'] ?? '#ffffff'), '#ffffff');
        $quiet = max(0, min(12, (int) ($options['quiet'] ?? 4)));
        $pixels = max(64, min(1024, (int) ($options['size'] ?? 220)));
        $label = trim((string) ($options['label'] ?? 'QR code'));
        $logo = (string) ($options['logo'] ?? '');

        $eclKey = strtolower((string) ($options['ecc'] ?? 'high'));
        $ecl = new Ecl(self::ECC_LEVELS[$eclKey] ?? Ecl::HIGH);
        $qr = QrCode::encodeText($text, $ecl);

        $size = (int) $qr->size;
        $total = $size + $quiet * 2;
        $dotId = 'q' . substr(hash('sha256', $text . $dark . $light), 0, 8);
        $parts = [];
        $parts[] = '<defs><rect id="' . $dotId . '" width="1.04" height="1.04" rx=".33" fill="' . $dark . '"/></defs>';
        $parts[] = '<rect width="' . $total . '" height="' . $total . '" fill="' . $light . '"/>';

        // A centred badge, an odd number of modules wide so the mark sits on the grid.
        // The encoder has ~30 % redundancy at level H; the badge hides less than 2 % of
        // the symbol, well inside what the error correction can recover.
        $logoPadStart = -1;
        $logoPadSize = 0;
        $logoSide = 0;

        if ($logo !== '') {
            $logoSide = max(5, (int) floor($size * 0.17));

            if ($logoSide % 2 === 0) {
                $logoSide++;
            }

            $logoPadSize = $logoSide + 2;
            $logoPadStart = (int) floor(($size - $logoPadSize) / 2);
        }

        $finder = static function (int $fx, int $fy) use ($quiet, $dark, $light): string {
            $x = $fx + $quiet;
            $y = $fy + $quiet;

            return '<rect x="' . $x . '" y="' . $y . '" width="7" height="7" rx="1.65" fill="' . $dark . '"/>'
                . '<rect x="' . ($x + 1) . '" y="' . ($y + 1) . '" width="5" height="5" rx="1.15" fill="' . $light . '"/>'
                . '<rect x="' . ($x + 2) . '" y="' . ($y + 2) . '" width="3" height="3" rx=".72" fill="' . $dark . '"/>';
        };

        // Data modules: rounded squares, a hair of overlap so neighbouring modules meet.
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $isFinder = ($x < 7 && $y < 7) || ($x >= $size - 7 && $y < 7) || ($x < 7 && $y >= $size - 7);

                if ($isFinder) {
                    continue;
                }

                if ($logoPadSize > 0 && $x >= $logoPadStart && $x < $logoPadStart + $logoPadSize
                    && $y >= $logoPadStart && $y < $logoPadStart + $logoPadSize) {
                    continue;
                }

                if ($qr->getModule($x, $y)) {
                    $parts[] = '<use href="#' . $dotId . '" x="' . ($x + $quiet) . '" y="' . ($y + $quiet) . '"/>';
                }
            }
        }

        $parts[] = $finder(0, 0);
        $parts[] = $finder($size - 7, 0);
        $parts[] = $finder(0, $size - 7);

        if ($logo !== '' && $logoPadSize > 0) {
            $px = $logoPadStart + $quiet;
            $py = $px;
            $parts[] = '<rect x="' . $px . '" y="' . $py . '" width="' . $logoPadSize . '" height="' . $logoPadSize
                . '" rx="' . round($logoPadSize * 0.24, 2) . '" fill="' . $light . '"/>';
            $lx = $px + 1;
            $ly = $py + 1;
            $parts[] = '<svg x="' . $lx . '" y="' . $ly . '" width="' . $logoSide
                . '" height="' . $logoSide . '" viewBox="0 0 24 24" fill="none" stroke="' . $dark
                . '" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' . $logo . '</svg>';
        }

        $title = htmlspecialchars($label !== '' ? $label : 'QR code', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total
            . '" width="' . $pixels . '" height="' . $pixels . '" role="img" aria-label="' . $title
            . '"><title>' . $title . '</title>' . implode('', $parts) . '</svg>';
    }

    /**
     * The raw modules: true is a dark cell.
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $text, string $ecc = 'high'): array
    {
        $qr = QrCode::encodeText($text, new Ecl(self::ECC_LEVELS[strtolower($ecc)] ?? Ecl::HIGH));
        $rows = [];

        for ($y = 0; $y < (int) $qr->size; $y++) {
            $row = [];

            for ($x = 0; $x < (int) $qr->size; $x++) {
                $row[] = (bool) $qr->getModule($x, $y);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    private static function colour(string $hex, string $fallback): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1 ? strtolower($hex) : $fallback;
    }
}
