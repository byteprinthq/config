<?php

declare(strict_types=1);

namespace Config;

/** Makes a server icon of any picture: 64 by 64, PNG, cut from the middle. */
final class Icon
{
    private const int SIDE = 64;

    private const int LARGEST = 3000;

    public static function of(string $file): string
    {
        $size = @getimagesize($file);
        throw_if($size === false || ! in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true), Refused::class, 'picture');
        [$wide, $high] = $size;
        throw_if($wide < 1 || $high < 1 || $wide > self::LARGEST || $high > self::LARGEST, Refused::class, 'picture-size');
        $from = @imagecreatefromstring((string) file_get_contents($file));
        throw_if($from === false, Refused::class, 'picture');
        imagepalettetotruecolor($from);
        $side = min($wide, $high);
        $to = imagecreatetruecolor(self::SIDE, self::SIDE);
        imagealphablending($to, false);
        imagesavealpha($to, true);
        imagefill($to, 0, 0, (int) imagecolorallocatealpha($to, 0, 0, 0, 127));
        imagecopyresampled($to, $from, 0, 0, intdiv($wide - $side, 2), intdiv($high - $side, 2), self::SIDE, self::SIDE, $side, $side);
        ob_start();
        imagepng($to, null, 9);

        return (string) ob_get_clean();
    }
}
