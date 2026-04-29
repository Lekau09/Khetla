<?php
/**
 * Generates PNG icons for PWA manifest.
 * Run once: http://localhost/khetla/assets/icons/generate_icons.php
 */
$sizes = [192, 512];
foreach ($sizes as $size) {
    $img = imagecreatetruecolor($size, $size);
    $bg  = imagecolorallocate($img, 37, 99, 235);   // #2563EB primary blue
    $fg  = imagecolorallocate($img, 255, 255, 255);  // white
    imagefill($img, 0, 0, $bg);
    // Draw rounded feel: just fill with bg color, then draw K letter
    $font = 5; // built-in GD font
    $text = 'K';
    $cx = ($size - imagefontwidth($font) * strlen($text)) / 2;
    $cy = ($size - imagefontheight($font)) / 2;
    // Scale font visually by drawing large text
    // Use imagestring for simplicity
    imagestring($img, $font, (int)($size*0.36), (int)($size*0.35), 'K', $fg);
    imagepng($img, __DIR__ . "/icon-{$size}.png");
    imagedestroy($img);
    echo "Created icon-{$size}.png\n";
}
echo "Done. Icons ready for PWA.";
