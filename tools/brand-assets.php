<?php

/**
 * Draws the visual identity of the two fictional institutions the reference reports belong to.
 * Everything is geometry: no text and no third-party asset, so the provenance of every pixel is this
 * file, and every word on a cover is written once, by the report template. See docs/05-maintenance/02-brand-assets.md.
 */

declare(strict_types=1);

/**
 * Draws a mark: a disc, a cross or an open book, and a ring, in the institution colours.
 */
function logo(string $path, array $ink, array $accent, string $kind): void
{
    $size = 512;
    $image = imagecreatetruecolor($size, $size);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imageantialias($image, true);

    $main = imagecolorallocate($image, ...$ink);
    $mark = imagecolorallocate($image, ...$accent);

    imagefilledellipse($image, 256, 256, 460, 460, $main);
    imagefilledellipse($image, 256, 256, 392, 392, imagecolorallocate($image, 255, 255, 255));
    imagefilledellipse($image, 256, 256, 356, 356, $main);

    if ($kind === "cross") {
        imagefilledrectangle($image, 226, 120, 286, 392, $mark);
        imagefilledrectangle($image, 120, 226, 392, 286, $mark);
    } else {
        imagefilledrectangle($image, 120, 170, 250, 350, $mark);
        imagefilledrectangle($image, 262, 170, 392, 350, $mark);
        imagefilledrectangle($image, 250, 150, 262, 370, imagecolorallocate($image, 255, 255, 255));
    }

    imagepng($image, $path);
}

/**
 * Draws an A4 cover at 150 dpi. It is a background and nothing else: a band of the institution
 * colour with a ring motif, an accent rule and a foot band. It carries no
 * text and no mark, because every word and the mark itself are placed once by the report template,
 * which knows the institution, the period and the timestamp.
 */
function cover(string $path, array $ink, array $accent): void
{
    [$width, $height] = [1240, 1754];
    $image = imagecreatetruecolor($width, $height);
    imageantialias($image, true);
    imagefill($image, 0, 0, imagecolorallocate($image, 252, 252, 250));

    $main = imagecolorallocate($image, ...$ink);
    $accentColour = imagecolorallocate($image, ...$accent);
    $onBand = imagecolorallocatealpha($image, 255, 255, 255, 108);

    // The band the reader sees first, with a ring motif that runs off the right edge.
    imagefilledrectangle($image, 0, 0, $width, 640, $main);

    foreach ([760, 640, 520, 400] as $diameter) {
        imagefilledellipse($image, 1180, 300, $diameter, $diameter, $onBand);
        imagefilledellipse($image, 1180, 300, $diameter - 24, $diameter - 24, $main);
    }

    imagefilledrectangle($image, 0, 640, $width, 660, $accentColour);

    // The foot, so a printed sheet is framed top and bottom.
    imagefilledrectangle($image, 0, $height - 108, $width, $height - 92, $accentColour);
    imagefilledrectangle($image, 0, $height - 92, $width, $height, $main);

    imagepng($image, $path);
}

logo("tests/Fixtures/brand/hospital-logo.png", [16, 82, 140], [226, 58, 58], "cross");
logo("tests/Fixtures/brand/school-logo.png", [22, 101, 68], [232, 148, 42], "book");

cover("tests/Fixtures/brand/hospital-cover.png", [16, 82, 140], [226, 58, 58]);

cover("tests/Fixtures/brand/school-cover.png", [22, 101, 68], [232, 148, 42]);

foreach (glob("tests/Fixtures/brand/*.png") as $file) {
    [$w, $h] = getimagesize($file);
    printf("%-44s %4dx%-5d %7d bytes  sha256 %s\n", $file, $w, $h, filesize($file), substr(hash_file("sha256", $file), 0, 16));
}
