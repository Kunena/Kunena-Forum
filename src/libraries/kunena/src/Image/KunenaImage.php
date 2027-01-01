<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Image
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Image;

\defined('_JEXEC') or die;

use Exception;
use GdImage;
use Joomla\CMS\Image\Image;
use LogicException;
use stdClass;

\define('MIME_GIF', 'image/gif');
\define('MIME_PNG', 'image/png');

/**
 * Helper class for image manipulation.
 *
 * @since   Kunena 6.0
 */
class KunenaImage extends Image
{
    /**
     * @var     GdImage|false
     * @since   Kunena 8.0
     */
    protected $handle;

    /**
     * Do the pixels of a picture fit in the memory which PHP has left, to decode and to resize it? A picture which is small on
     * disk can have very many pixels (30000 x 30000 is 107 KB as a PNG of one bit): decoded, it took more memory than PHP may
     * use, and the request ended in a fatal error. GD needs about 5 bytes for a pixel (with the copy of a resize).
     *
     * @param   integer  $width   The width in pixels.
     * @param   integer  $height  The height in pixels.
     *
     * @since   Kunena 8.0
     */
    public static function canDecode(int $width, int $height, ?string $file = null): bool
    {
        if ($width < 1 || $height < 1) {
            return false;
        }

        // A picture which is turned or mirrored after it is decoded (the orientation of its EXIF data) needs the memory of the
        // copies too: 12 bytes for a pixel, not 5. Such a picture passed the check, the turn went over the memory limit of PHP
        // (a fatal error), and every page which showed the avatar failed for every visitor, again on each visit.
        $perPixel = $file !== null && self::isTurned($file) ? 12.0 : 5.0;

        $limit = trim(\ini_get('memory_limit'));
        $bytes = (float) $limit;

        switch (strtolower(substr($limit, -1))) {
            case 'g':
                $bytes *= 1024;
                // No break
            case 'm':
                $bytes *= 1024;
                // No break
            case 'k':
                $bytes *= 1024;
        }

        // No limit of PHP: still not more than 100 million pixels.
        if ($bytes <= 0) {
            return (float) $width * $height <= 100000000;
        }

        return memory_get_usage() + $perPixel * $width * $height + 16 * 1024 * 1024 < $bytes;
    }

    /**
     * Does the file say (EXIF orientation of a JPEG) that it is to be turned or mirrored when it is shown?
     *
     * @param   string  $file  The path of the picture.
     *
     * @since   Kunena 8.0
     */
    public static function isTurned(string $file): bool
    {
        if (!\function_exists('exif_read_data') || !is_file($file) || @exif_imagetype($file) !== IMAGETYPE_JPEG) {
            return false;
        }

        $exif = @exif_read_data($file);

        return \is_array($exif) && isset($exif['Orientation']) && (int) $exif['Orientation'] >= 2 && (int) $exif['Orientation'] <= 8;
    }

    /**
     * Is a picture animated (GIF, PNG, WebP or AVIF): saved again it has its first picture only.
     *
     * @param   string  $path  The file.
     *
     * @since   Kunena 8.0
     */
    public static function isAnimated(string $path): bool
    {
        $file = @fopen($path, 'rb');

        if (!$file) {
            return false;
        }

        try {
            $head = (string) fread($file, 21);

            // The second of the flags of an extended WebP.
            if (str_starts_with($head, 'RIFF') && substr($head, 8, 8) === 'WEBPVP8X') {
                return (\ord($head[20] ?? "\0") & 2) !== 0;
            }

            if (str_starts_with($head, 'GIF8')) {
                return self::hasMorePictures($file, \ord($head[10] ?? "\0"));
            }

            // An AVIF names its kinds at the start: "avis" is a sequence of pictures.
            if (substr($head, 4, 4) === 'ftyp') {
                rewind($file);
                $kinds = (string) fread($file, min(256, max(8, unpack('N', $head)[1])));

                return \in_array('avis', str_split(substr($kinds, 8), 4), true);
            }

            if (!str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
                return false;
            }

            // The parts of a PNG: the one of the animation (acTL) is before the picture (IDAT).
            fseek($file, 8);

            while (\strlen($part = (string) fread($file, 8)) === 8) {
                $type = substr($part, 4);

                if ($type === 'acTL' || $type === 'IDAT') {
                    return $type === 'acTL';
                }

                if (fseek($file, unpack('N', $part)[1] + 4, SEEK_CUR) !== 0) {
                    return false;
                }
            }

            return false;
        } finally {
            fclose($file);
        }
    }

    /**
     * Has a GIF more than one picture.
     *
     * @param   resource  $file   The open file.
     * @param   integer   $flags  The flags of its header.
     *
     * @since   Kunena 8.0
     */
    private static function hasMorePictures($file, int $flags): bool
    {
        // A table of colours follows the header, and the description of a picture, when the first of the flags is set.
        $colours = static fn (int $flags): int => $flags & 0x80 ? 3 * 2 ** (($flags & 7) + 1) : 0;
        $found   = 0;
        fseek($file, 13 + $colours($flags));

        while (($block = fgetc($file)) === "\x21" || $block === "\x2C") {
            if ($block === "\x2C") {
                if (++$found > 1) {
                    return true;
                }

                $picture = (string) fread($file, 9);
                fseek($file, $colours(\ord($picture[8] ?? "\0")), SEEK_CUR);
            }

            // The label of an extension or the size of the codes of a picture, then parts with their length before them.
            fgetc($file);

            while (($length = \ord((string) fgetc($file))) > 0) {
                fseek($file, $length, SEEK_CUR);
            }
        }

        return false;
    }

    /**
     * @return  void
     *
     * @since   Kunena 5.0
     */
    public function correctImageOrientation()
    {
        // Make sure the resource handle is valid.
        if (!$this->isLoaded()) {
            throw new LogicException('No valid image was loaded.');
        }

        // Only a JPEG has the orientation of the camera, and only when PHP can read it: a PNG, a GIF or a WebP gave the warning "File
        // not supported" (shown, it broke the answer of the upload), and without the extension exif of PHP (Joomla does not need
        // it) every picture which the server had to resize was refused.
        if (!\function_exists('exif_read_data') || @exif_imagetype($this->getPath()) !== IMAGETYPE_JPEG) {
            return;
        }

        $angle  = 0;
        $flip   = 0;

        if (\function_exists('exif_read_data')) {
            $exif = exif_read_data($this->getPath());

            if ($exif && isset($exif['Orientation'])) {
                $orientation = $exif['Orientation'];

                // 1: the picture is upright, nothing to turn.
                if ($orientation != 1) {
                    switch ($orientation) {
                        case 2: // Horizontal flip
                            $angle  = 0;
                            $flip   = 1;
                            break;

                        case 3: // 180 rotate left
                            $angle  = 180;
                            $flip   = 0;
                            break;

                        case 4: // Vertical flip
                            $angle  = 0;
                            $flip   = 2;
                            break;

                        case 5: // Vertical flip + 90 rotate
                            $angle  = 90;
                            $flip   = 2;
                            break;

                        case 6: // 270 rotate left
                            $angle  = 270;
                            $flip   = 0;
                            break;

                        case 7: // Horizontal flip + 90 rotate
                            $angle  = 90;
                            $flip   = 1;
                            break;

                        case 8: // 90 rotate left
                            $angle  = 90;
                            $flip   = 0;
                            break;
                    }
                }
            }

            if ($angle > 0) {
                $this->rotate($angle, -1, false);
            }

            if ($flip !== 0) {
                if ($flip === 1) {
                    $this->flip(IMG_FLIP_HORIZONTAL, false);
                } else {
                    $this->flip(IMG_FLIP_VERTICAL, false);
                }
            }
        }
    }

    /**
     * Make the image smaller when it is larger than the limits, as it is now: a photo which was turned has other sizes than its file, and
     * resize() enlarges what is smaller (a small picture with many bytes, a turned photo which fits).
     *
     * @param   int  $maxWidth   The largest width, 0 for no limit.
     * @param   int  $maxHeight  The largest height, 0 for no limit.
     *
     * @since   Kunena 8.0
     */
    public function shrink(int $maxWidth, int $maxHeight): void
    {
        $width  = $this->getWidth();
        $height = $this->getHeight();

        $maxWidth  = $maxWidth > 0 ? $maxWidth : $width;
        $maxHeight = $maxHeight > 0 ? $maxHeight : $height;

        if ($width > $maxWidth || $height > $maxHeight) {
            $this->resize($maxWidth, $maxHeight, false);
        }
    }

    /**
     * Method to resize the current image. This is needed to handle GIF and PNG with transparent background because the method resize() in Joomla\CMS\Image doesn't work with that.
     *
     * @param   mixed    $width        The width of the resized image in pixels or a percentage.
     * @param   mixed    $height       The height of the resized image in pixels or a percentage.
     * @param   boolean  $createNew    If true the current image will be cloned, resized and returned; else
     *                                 the current image will be resized and returned.
     * @param   integer  $scaleMethod  Which method to use for scaling
     *
     * @return  Image
     *
     * @since   4.0.0
     * @throws  LogicException
     */
    public function resize($width, $height, $createNew = true, $scaleMethod = self::SCALE_INSIDE)
    {
        // Resampled, as the images of Joomla: each pixel of the new picture took one pixel of the old one, and the sizes of the
        // avatars and the resized photos were jagged. The pictures with a transparent colour of a palette are copied below.
        $resizemethod = 'imagecopyresampled';

        // Make sure the resource handle is valid.
        if (!$this->isLoaded()) {
            throw new LogicException('No valid image was loaded.');
        }

        // Sanitize width.
        $width = $this->sanitizeWidth($width, $height);

        // Sanitize height.
        $height = $this->sanitizeHeight($height, $width);

        // Prepare the dimensions for the resize operation.
        $dimensions = $this->prepareDimensions($width, $height, $scaleMethod);

        // The short side of a very wide or very tall picture is rounded to 0, which GD refuses with an error: one member with such an avatar
        // took the index and every list which showed it from all visitors.
        $dimensions->width  = max(1, (int) $dimensions->width);
        $dimensions->height = max(1, (int) $dimensions->height);

        // Instantiate offset.
        $offset    = new stdClass();
        $offset->x = 0;
        $offset->y = 0;

        // Get true color handle
        $handle = imagecreatetruecolor($dimensions->width, $dimensions->height);

        // Center image if needed and create the new true color image handle.
        if ($scaleMethod == self::SCALE_FIT) {
            // Get the offsets
            $offset->x = round(($width - $dimensions->width) / 2);
            $offset->y = round(($height - $dimensions->height) / 2);

            // Make image transparent, otherwise canvas outside initial image would default to black
            if (!$this->isTransparent()) {
                $transparency = imagecolorAllocateAlpha($this->handle, 0, 0, 0, 127);
                imagecolorTransparent($this->handle, $transparency);
            }
        }

        try {
            $imgProperties = self::getImageFileProperties($this->getPath());
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        if ($imgProperties->mime == MIME_GIF) {
            $trnprt_indx = imagecolortransparent($this->handle);

            if ($trnprt_indx >= 0 && $trnprt_indx < imagecolorstotal($this->handle)) {
                $trnprt_color = imagecolorsforindex($this->handle, $trnprt_indx);
                $trnprt_indx  = imagecolorallocate($handle, $trnprt_color['red'], $trnprt_color['green'], $trnprt_color['blue']);
                imagefill($handle, 0, 0, $trnprt_indx);
                imagecolortransparent($handle, $trnprt_indx);
            }
        } elseif (\in_array($imgProperties->mime, [MIME_PNG, 'image/webp', 'image/avif'], true)) {
            // The pictures with an alpha channel keep it (a WebP or an AVIF too: their transparent parts became black).
            imagealphablending($handle, false);
            imagesavealpha($handle, true);

            // No transparent rectangle on the original here: the new picture is filled with the transparent colour below. It was
            // drawn on the original (a PNG with a palette has no alpha blending), and the top-left part of the picture was erased.
        }

        if ($this->isTransparent()) {
            $trnprt_indx = imagecolortransparent($this->handle);

            if ($trnprt_indx >= 0 && $trnprt_indx < imagecolorstotal($this->handle)) {
                // Get the transparent color values for the current image.
                $rgba  = imageColorsForIndex($this->handle, imagecolortransparent($this->handle));
                $color = imageColorAllocateAlpha($handle, $rgba['red'], $rgba['green'], $rgba['blue'], $rgba['alpha']);
            } else {
                $color = imageColorAllocateAlpha($handle, 255, 255, 255, 127);
            }

            // Set the transparent color values for the new image.
            imagecolortransparent($handle, $color);
            imagefill($handle, 0, 0, $color);

            imagecopyresized(
                $handle,
                $this->handle,
                $offset->x,
                $offset->y,
                0,
                0,
                $dimensions->width,
                $dimensions->height,
                $this->getWidth(),
                $this->getHeight(),
            );
        } else {
            \call_user_func_array(
                $resizemethod,
                [&$handle, &$this->handle, $offset->x, $offset->y, 0, 0,
                $dimensions->width, $dimensions->height, $this->getWidth(), $this->getHeight(), ],
            );
        }

        // If we are resizing to a new image, create a new KunenaImage object.
        if ($createNew) {
            // @codeCoverageIgnoreStart
            $new = new self($handle);

            return $new;

            // @codeCoverageIgnoreEnd
        }
        // Swap out the current handle for the new image handle.

        // Free the memory from the current handle
        $this->destroy();

        $this->handle = $handle;

        return $this;
    }

    /**
     * Write the picture into a file.
     *
     * @param   mixed    $path     The path of the file.
     * @param   integer  $type     The type of the file (IMAGETYPE_...).
     * @param   array    $options  The options of the type, as the quality.
     *
     * @return  boolean
     *
     * @throws  LogicException
     * @since   Kunena 8.0
     */
    public function toFile($path, $type = IMAGETYPE_JPEG, array $options = [])
    {
        $handle = $this->getHandle();

        // GD writes no WebP or AVIF of a picture with a palette (a PNG of 256 colours): it wrote an empty file and said that it went well, and
        // "Save as WebP" of the tool "Optimize images" put that file in the place of the picture.
        if (\in_array($type, [IMAGETYPE_WEBP, IMAGETYPE_AVIF], true) && !imageistruecolor($handle)) {
            imagepalettetotruecolor($handle);
        }

        // The transparent parts of a picture which was not made smaller became black: only resize() asked to keep them. (A PNG can have one colour
        // which is transparent instead: GD writes that colour only as long as it writes no alpha channel, and WebP and AVIF do not know it.)
        if (\in_array($type, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_AVIF], true) && imageistruecolor($handle)) {
            $clear = imagecolortransparent($handle);

            if ($clear < 0) {
                imagesavealpha($handle, true);
            } elseif ($type !== IMAGETYPE_PNG) {
                self::clearColour($handle, $clear);
                imagesavealpha($handle, true);
            }
        }

        return parent::toFile($path, $type, $options);
    }

    /**
     * Make the pixels of one colour transparent.
     *
     * @param   GdImage  $handle  The picture, in true colour.
     * @param   int      $colour  The colour.
     *
     * @since   Kunena 8.0
     */
    private static function clearColour(GdImage $handle, int $colour): void
    {
        imagealphablending($handle, false);

        $clear  = 127 << 24 | $colour & 0xFFFFFF;
        $width  = imagesx($handle);
        $height = imagesy($handle);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (imagecolorat($handle, $x, $y) === $colour) {
                    imagesetpixel($handle, $x, $y, $clear);
                }
            }
        }
    }
}
