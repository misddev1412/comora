<?php

namespace App\Media;

/** Tells a whole picture from one whose upload stopped halfway, without an image library. */
class ImageCompleteness
{
    public static function check(string $contents, string $mime): bool
    {
        return match ($mime) {
            'image/jpeg' => self::jpeg($contents),
            'image/png' => str_contains($contents, "IEND\xAE\x42\x60\x82"),
            'image/gif' => str_ends_with(rtrim($contents, "\0"), ';'),
            'image/webp' => strlen($contents) >= 12 && unpack('V', $contents, 4)[1] + 8 <= strlen($contents),
            'image/avif' => self::avif($contents),
            default => false,
        };
    }

    /** The end marker counts only after the picture data starts: an embedded thumbnail has one of its own. */
    private static function jpeg(string $contents): bool
    {
        $length = strlen($contents);
        for ($offset = 2; $offset + 4 <= $length && $contents[$offset] === "\xFF";) {
            if ($contents[$offset + 1] === "\xFF") {
                $offset++;

                continue;
            }
            if ($contents[$offset + 1] === "\xDA") {
                return strpos($contents, "\xFF\xD9", $offset) !== false;
            }
            $offset += 2 + unpack('n', $contents, $offset + 2)[1];
        }

        return false;
    }

    private static function avif(string $contents): bool
    {
        $length = strlen($contents);
        for ($offset = 0; $offset + 8 <= $length; $offset += $size) {
            $size = unpack('N', $contents, $offset)[1];
            if ($size === 0) {
                return true; // The last box runs to the end of the file.
            }
            if ($size === 1) {
                $size = $offset + 16 <= $length ? unpack('J', $contents, $offset + 8)[1] : 0;
            }
            if ($size < 8) {
                return false;
            }
        }

        return $offset === $length;
    }
}
