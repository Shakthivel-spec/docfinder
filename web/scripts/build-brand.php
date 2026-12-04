<?php

/**
 * Builds every logo / icon size from the supplied brand artwork: the full logo (a JPG on a white background, with the
 * tagline) and the mark on its own (a PNG that is already transparent).
 *
 *   php scripts/build-brand.php <logo.jpg> <mark.png> [--analyze]
 *
 * Needs PHP's GD extension. Outputs (overwritten every run):
 *   web/public/brand/*                     transparent logo, logo with tagline, mark, share image
 *   web/public/favicon.ico, favicon-*.png, apple-touch-icon.png, icon-192.png, icon-512.png
 *   mobile/app/android/app/src/main/res/*  launcher (legacy + adaptive foreground), splash logo
 *   mobile/app/ios/Runner/Assets.xcassets  every AppIcon size (opaque, as iOS requires)
 *   mobile/app/assets/images/logo_*.png    in-app logo widget
 */
ini_set('memory_limit', '2G');

if (! extension_loaded('gd')) {
    fwrite(STDERR, "PHP GD extension is required.\n");
    exit(1);
}
if ($argc < 3) {
    fwrite(STDERR, "Usage: php scripts/build-brand.php <logo.jpg> <mark.png> [--analyze]\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
$analyze = in_array('--analyze', $argv, true);

// ---------------------------------------------------------------- helpers

/** Turns the white-ish background of a JPG into real transparency (soft edges, colours un-mixed from the background). */
function keyImage(string $path)
{
    $im = imagecreatefromjpeg($path);
    $w = imagesx($im);
    $h = imagesy($im);
    $sum = [0, 0, 0];
    $n = 0;
    foreach ([[0, 0], [$w - 30, 0], [0, $h - 30], [$w - 30, $h - 30]] as [$x0, $y0]) {
        for ($y = $y0; $y < $y0 + 30; $y++) {
            for ($x = $x0; $x < $x0 + 30; $x++) {
                $c = imagecolorat($im, $x, $y);
                $sum[0] += ($c >> 16) & 255;
                $sum[1] += ($c >> 8) & 255;
                $sum[2] += $c & 255;
                $n++;
            }
        }
    }
    $bg = [$sum[0] / $n, $sum[1] / $n, $sum[2] / $n];

    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, 127 << 24);

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($im, $x, $y);
            $r = ($c >> 16) & 255;
            $g = ($c >> 8) & 255;
            $b = $c & 255;
            $d = max(abs($r - $bg[0]), abs($g - $bg[1]), abs($b - $bg[2]));
            if ($d <= 10) {
                continue; // background (and JPEG noise next to it)
            }
            $a = min(1.0, ($d - 10) / 50);
            if ($a < 1.0) {
                $r = (int) max(0, min(255, round(($r - (1 - $a) * $bg[0]) / $a)));
                $g = (int) max(0, min(255, round(($g - (1 - $a) * $bg[1]) / $a)));
                $b = (int) max(0, min(255, round(($b - (1 - $a) * $bg[2]) / $a)));
            }
            $ga = (int) round(127 * (1 - $a));
            imagesetpixel($out, $x, $y, ($ga << 24) | ($r << 16) | ($g << 8) | $b);
        }
    }
    imagedestroy($im);

    return $out;
}

function clearRect($im, int $x0, int $y0, int $x1, int $y1): void
{
    imagealphablending($im, false);
    imagefilledrectangle($im, $x0, $y0, $x1, $y1, 127 << 24);
}

/** Bounding box [x0, y0, x1, y1] of the clearly visible pixels. */
function bbox($im): array
{
    $w = imagesx($im);
    $h = imagesy($im);
    $x0 = $w;
    $y0 = $h;
    $x1 = 0;
    $y1 = 0;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            if (((imagecolorat($im, $x, $y) >> 24) & 127) < 40) { // alpha > ~68%
                $x0 = min($x0, $x);
                $x1 = max($x1, $x);
                $y0 = min($y0, $y);
                $y1 = max($y1, $y);
            }
        }
    }

    return [$x0, $y0, $x1, $y1];
}

function cropTo($im, array $box, int $pad = 0)
{
    [$x0, $y0, $x1, $y1] = $box;
    $w = $x1 - $x0 + 1 + 2 * $pad;
    $h = $y1 - $y0 + 1 + 2 * $pad;
    $out = blank($w, $h);
    imagecopy($out, $im, $pad, $pad, $x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1);

    return $out;
}

function blank(int $w, int $h, ?array $rgb = null)
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, $rgb ? (($rgb[0] << 16) | ($rgb[1] << 8) | $rgb[2]) : (127 << 24));

    return $im;
}

function scaled($im, int $w, int $h)
{
    $out = blank($w, $h);
    imagecopyresampled($out, $im, 0, 0, 0, 0, $w, $h, imagesx($im), imagesy($im));

    return $out;
}

function scaledToWidth($im, int $w)
{
    return scaled($im, $w, (int) round(imagesy($im) * $w / imagesx($im)));
}

/** A size x size canvas with the logo mark centred inside (fill = share of the canvas it may use). */
function tile($mark, int $size, float $fill, ?array $bg = null, float $radius = 0.0)
{
    $canvas = blank($size, $size);
    if ($bg) {
        $col = ($bg[0] << 16) | ($bg[1] << 8) | $bg[2];
        if ($radius > 0) {
            $r = (int) round($size * $radius);
            imagefilledrectangle($canvas, $r, 0, $size - 1 - $r, $size - 1, $col);
            imagefilledrectangle($canvas, 0, $r, $size - 1, $size - 1 - $r, $col);
            foreach ([[$r, $r], [$size - 1 - $r, $r], [$r, $size - 1 - $r], [$size - 1 - $r, $size - 1 - $r]] as [$cx, $cy]) {
                imagefilledellipse($canvas, $cx, $cy, 2 * $r, 2 * $r, $col);
            }
        } else {
            imagefilledrectangle($canvas, 0, 0, $size - 1, $size - 1, $col);
        }
    }
    $box = (int) round($size * $fill);
    $mw = imagesx($mark);
    $mh = imagesy($mark);
    $k = min($box / $mw, $box / $mh);
    $w = max(1, (int) round($mw * $k));
    $h = max(1, (int) round($mh * $k));
    $small = scaled($mark, $w, $h);
    imagealphablending($canvas, true);
    imagecopy($canvas, $small, (int) round(($size - $w) / 2), (int) round(($size - $h) / 2), 0, 0, $w, $h);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);

    return $canvas;
}

function save($im, string $path): void
{
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagepng($im, $path, 9);
    echo '  wrote '.str_replace($GLOBALS['root'].'/', '', $path).' ('.imagesx($im).'x'.imagesy($im).")\n";
}

function pngBytes($im): string
{
    ob_start();
    imagepng($im, null, 9);

    return (string) ob_get_clean();
}

/** A .ico holding PNG-compressed images of the given pixel sizes. */
function ico(array $images): string
{
    $head = pack('vvv', 0, 1, count($images));
    $dir = '';
    $data = '';
    $offset = 6 + 16 * count($images);
    foreach ($images as $im) {
        $png = pngBytes($im);
        $s = imagesx($im);
        $dir .= pack('CCCCvvVV', $s >= 256 ? 0 : $s, $s >= 256 ? 0 : $s, 0, 0, 1, 32, strlen($png), $offset);
        $data .= $png;
        $offset += strlen($png);
    }

    return $head.$dir.$data;
}

// ---------------------------------------------------------------- the logo (JPG) and the mark (PNG)

echo "Keying the logo...\n";
$a = keyImage($argv[1]);
$W = imagesx($a);

// The tagline sits under the wordmark, right of the cross (the cross ends near x=590, the wordmark's baseline near y=660).
$tagFrom = ['x' => 600, 'y' => 672];

$full = $a;                                                  // everything (icon + wordmark + tagline)
$noTag = imagecreatetruecolor($W, imagesy($a));
imagealphablending($noTag, false);
imagesavealpha($noTag, true);
imagecopy($noTag, $a, 0, 0, 0, 0, $W, imagesy($a));
clearRect($noTag, $tagFrom['x'], $tagFrom['y'], $W, imagesy($a));

$boxFull = bbox($full);
$boxNoTag = bbox($noTag);
if ($analyze) {
    echo 'full '.json_encode($boxFull).' noTagline '.json_encode($boxNoTag)."\n";
}

$logoFull = cropTo($full, $boxFull, 12);
$logo = cropTo($noTag, $boxNoTag, 12);

// The mark artwork is already a clean transparent PNG: only trim it.
$markSrc = imagecreatefrompng($argv[2]);
imagealphablending($markSrc, false);
imagesavealpha($markSrc, true);
$mark = cropTo($markSrc, bbox($markSrc), 6);
if ($analyze) {
    echo 'mark '.imagesx($mark).'x'.imagesy($mark)."\n";
}

$pub = $root.'/web/public';
echo "Web...\n";
save(scaledToWidth($logo, 520), $pub.'/brand/logo.png');
save(scaledToWidth($logoFull, 700), $pub.'/brand/logo-full.png');
save(tile($mark, 256, 0.96), $pub.'/brand/mark.png');

// Browser tab: the mark on a transparent square (it must stay legible at 16 px, so it fills the tile).
$fav = fn (int $s) => tile($mark, $s, 0.98);
save($fav(32), $pub.'/favicon-32.png');
save($fav(96), $pub.'/favicon-96.png');
file_put_contents($pub.'/favicon.ico', ico([$fav(16), $fav(32), $fav(48)]));
echo "  wrote web/public/favicon.ico (16, 32, 48)\n";
save(tile($mark, 180, 0.74, [255, 255, 255]), $pub.'/apple-touch-icon.png');
save(tile($mark, 192, 0.86), $pub.'/icon-192.png');
save(tile($mark, 512, 0.86), $pub.'/icon-512.png');
// Social-share / link preview card.
$og = blank(1200, 630, [255, 255, 255]);
$ogLogo = scaledToWidth($logoFull, 900);
imagealphablending($og, true);
imagecopy($og, $ogLogo, (int) ((1200 - imagesx($ogLogo)) / 2), (int) ((630 - imagesy($ogLogo)) / 2), 0, 0, imagesx($ogLogo), imagesy($ogLogo));
save($og, $pub.'/brand/og-image.png');

echo "Android...\n";
$res = $root.'/mobile/app/android/app/src/main/res';
foreach (glob($res.'/mipmap-*/ic_launcher.png') as $f) {
    $s = getimagesize($f)[0];
    save(tile($mark, $s, 0.74, [255, 255, 255], 0.2), $f);
}
foreach (glob($res.'/mipmap-*/ic_launcher_foreground.png') as $f) {
    $s = getimagesize($f)[0];
    save(tile($mark, $s, 0.5), $f); // adaptive icons keep only the middle 66% (a circle) after masking
}
save(tile($mark, 288, 1.0), $res.'/drawable-nodpi/splash_logo.png');

echo "iOS...\n";
$ios = $root.'/mobile/app/ios/Runner/Assets.xcassets/AppIcon.appiconset';
foreach (glob($ios.'/Icon-App-*.png') as $f) {
    if (preg_match('/Icon-App-([\d.]+)x[\d.]+@(\d)x\.png$/', $f, $m)) {
        $px = (int) round((float) $m[1] * (int) $m[2]);
        save(tile($mark, $px, 0.74, [255, 255, 255]), $f);      // iOS icons must be opaque
    }
}
// Launch image: shown centred on the white launch storyboard, in the three scales the project already has.
foreach (glob($root.'/mobile/app/ios/Runner/Assets.xcassets/LaunchImage.imageset/LaunchImage*.png') as $f) {
    $scale = preg_match('/@(\d)x\.png$/', $f, $m) ? (int) $m[1] : 1;
    [$lw, $lh] = [168 * $scale, 185 * $scale];                  // the size the launch storyboard declares for "LaunchImage"
    $canvas = blank($lw, $lh);
    $k = min(0.9 * $lw / imagesx($mark), 0.9 * $lh / imagesy($mark));
    $mw = (int) round(imagesx($mark) * $k);
    $mh = (int) round(imagesy($mark) * $k);
    imagealphablending($canvas, true);
    imagecopy($canvas, scaled($mark, $mw, $mh), (int) (($lw - $mw) / 2), (int) (($lh - $mh) / 2), 0, 0, $mw, $mh);
    save($canvas, $f);
}

echo "Flutter in-app...\n";
save(tile($mark, 512, 1.0), $root.'/mobile/app/assets/images/logo_mark.png');

// Optional: Google Play listing graphics (--play-dir=<folder>): 512x512 app icon and the 1024x500 feature graphic.
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--play-dir=')) {
        $play = substr($arg, strlen('--play-dir='));
        echo "Google Play graphics...\n";
        save(tile($mark, 512, 0.70, [255, 255, 255]), $play.'/app-icon-512.png');
        $fg = blank(1024, 500, [244, 248, 255]);
        $fgLogo = scaledToWidth($logoFull, 760);
        imagealphablending($fg, true);
        imagecopy($fg, $fgLogo, (int) ((1024 - imagesx($fgLogo)) / 2), (int) ((500 - imagesy($fgLogo)) / 2), 0, 0, imagesx($fgLogo), imagesy($fgLogo));
        save($fg, $play.'/feature-graphic-1024x500.png');
    }
}

// Files of an earlier artwork round that nothing uses any more.
foreach (['alt-logo.png', 'alt-mark.png'] as $old) {
    @unlink($pub.'/brand/'.$old);
}

echo "Done.\n";
