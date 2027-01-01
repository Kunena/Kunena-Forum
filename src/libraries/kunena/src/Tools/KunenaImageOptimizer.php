<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Tools
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Tools;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Throwable;

/**
 * The uploaded images which take more room than needed (tool "Optimize images"): bigger than the image size of the
 * settings, or heavy. They are resized to that size and saved again, optionally as WebP; a new file replaces the old one
 * only when it is smaller. A GIF may be animated: it is left as it is.
 *
 * @since   Kunena 8.0
 */
class KunenaImageOptimizer
{
    /**
     * An image of this size or more (bytes) is a candidate, even when it is not too big.
     *
     * @since   Kunena 8.0
     */
    public const HEAVY = 300 * 1024;

    /**
     * The quality of a JPEG or a WebP which is saved again.
     *
     * @since   Kunena 8.0
     */
    public const QUALITY = 82;

    /**
     * At most this many images in one run (resizing takes time and memory).
     *
     * @since   Kunena 8.0
     */
    public const BATCH = 20;

    /**
     * At most this many images, the heaviest first, are looked at.
     *
     * @since   Kunena 8.0
     */
    public const SCAN_LIMIT = 500;

    /**
     * The types which are optimized: mime => [image type, extension].
     *
     * @since   Kunena 8.0
     */
    public const TYPES = [
        'image/jpeg'  => [IMAGETYPE_JPEG, 'jpg'],
        'image/pjpeg' => [IMAGETYPE_JPEG, 'jpg'],
        'image/png'   => [IMAGETYPE_PNG, 'png'],
        'image/webp'  => [IMAGETYPE_WEBP, 'webp'],
    ];

    /**
     * The size of an image which fits into the box (never bigger than it was).
     *
     * @param   int  $width      The width.
     * @param   int  $height     The height.
     * @param   int  $maxWidth   The width of the box, 0 for no limit.
     * @param   int  $maxHeight  The height of the box, 0 for no limit.
     *
     * @return  array{0: int, 1: int}
     *
     * @since   Kunena 8.0
     */
    public static function fit(int $width, int $height, int $maxWidth, int $maxHeight): array
    {
        if ($width <= 0 || $height <= 0) {
            return [max(0, $width), max(0, $height)];
        }

        $ratio = min(1, $maxWidth > 0 ? $maxWidth / $width : 1, $maxHeight > 0 ? $maxHeight / $height : 1);

        return [max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio))];
    }

    /**
     * The name of the file with another extension (a name without an extension, a private file, keeps its name).
     *
     * @param   string  $filename   The name.
     * @param   string  $extension  The new extension.
     *
     * @since   Kunena 8.0
     */
    public static function rename(string $filename, string $extension): string
    {
        $dot = strrpos($filename, '.');

        return $dot === false ? $filename : substr($filename, 0, $dot) . '.' . $extension;
    }

    /**
     * A name which no file of the folder has: the name, or the name with -1, -2... before its extension.
     *
     * @param   string  $folder    The folder.
     * @param   string  $filename  The name.
     *
     * @since   Kunena 8.0
     */
    private static function freeName(string $folder, string $filename): string
    {
        $dot  = strrpos($filename, '.');
        $base = substr($filename, 0, (int) $dot);
        $ext  = substr($filename, (int) $dot);
        $name = $filename;

        // The random name of a private file or of the file of an anonymous message: with "-1" behind it, it was shown instead of the real name.
        if ($dot === false) {
            return bin2hex(random_bytes(16));
        }

        for ($n = 1; is_file($folder . '/' . $name) || is_file($folder . '/' . $name . '.new'); $n++) {
            $name = $base . '-' . $n . $ext;
        }

        return $name;
    }

    /**
     * Can this site write WebP?
     *
     * @since   Kunena 8.0
     */
    public static function canWebp(): bool
    {
        return \function_exists('imagewebp');
    }

    /**
     * The texts which can have the address of an image: table and column.
     *
     * @var     array<int, array{string, string}>
     * @since   Kunena 8.0
     */
    private const array TEXTS = [
        ['#__kunena_messages_text', 'message'],
        ['#__kunena_messages_history', 'message'],
        ['#__kunena_private', 'body'],
        ['#__kunena_drafts', 'message'],
        ['#__kunena_users', 'signature'],
        ['#__kunena_announcement', 'sdescription'],
        ['#__kunena_announcement', 'description'],
        ['#__kunena_categories', 'description'],
        ['#__kunena_categories', 'headerdesc'],
    ];

    /**
     * The images of this site which can be optimized, the heaviest first; those which were tried before come last.
     *
     * @param   int[]  $tried  The images which an earlier run left as they are ("tried" of optimizeOnSite()).
     *
     * @return  array{maxWidth: int, maxHeight: int, items: array}
     *
     * @since   Kunena 8.0
     */
    public static function findOnSite(array $tried = []): array
    {
        $config    = KunenaConfig::getInstance();
        $maxWidth  = self::limit((int) $config->imageWidth);
        $maxHeight = self::limit((int) $config->imageHeight);
        $start     = 0;

        // The next part when none of this one can be optimized (animated, without their file): "no image to optimize" was said of the rest too.
        do {
            $rows   = self::rows($tried, $start);
            $items  = self::candidates($rows, $maxWidth, $maxHeight, $tried);
            $start += self::SCAN_LIMIT;
        } while (!$items && \count($rows) === self::SCAN_LIMIT && $start < 10 * self::SCAN_LIMIT);

        // Twenty heavy images which do not get smaller were the first ones of every run, and the images behind them were never reached.
        usort($items, static fn (array $a, array $b): int => $a['tried'] <=> $b['tried']);

        return ['maxWidth' => $maxWidth, 'maxHeight' => $maxHeight, 'items' => $items];
    }

    /**
     * The images of these attachments which can be optimized.
     *
     * @param   array  $rows       The attachments (rows()).
     * @param   int    $maxWidth   The largest width, 0 for no limit.
     * @param   int    $maxHeight  The largest height, 0 for no limit.
     * @param   int[]  $tried      The images which an earlier run left as they are.
     *
     * @since   Kunena 8.0
     */
    private static function candidates(array $rows, int $maxWidth, int $maxHeight, array $tried = []): array
    {
        $items = [];

        foreach ($rows as $row) {
            $path = JPATH_ROOT . '/' . trim((string) $row['folder'], '/') . '/' . $row['filename'];
            $info = is_file($path) ? @getimagesize($path) : false;

            // An animated image has only its first picture left when it is saved: it stays as it is, like a GIF.
            if (!$info || KunenaImage::isAnimated($path)) {
                continue;
            }

            [$width, $height] = $info;
            $size             = (int) filesize($path);
            [$newW, $newH]    = self::fit($width, $height, $maxWidth, $maxHeight);

            if ($newW < $width || $size >= self::HEAVY) {
                $items[] = $row + ['width' => $width, 'height' => $height, 'bytes' => $size, 'newWidth' => $newW, 'newHeight' => $newH, 'tried' => \in_array((int) $row['id'], $tried, true)];
            }
        }

        return $items;
    }

    /**
     * Optimizes the chosen images which are candidates now, at most BATCH of them.
     *
     * @param   int[]  $ids   The attachments.
     * @param   bool   $webp  Save them as WebP.
     *
     * @return  array{done: int, kept: int, failed: int, saved: int, tried: int[]}  tried: the images which stay as they are.
     *
     * @since   Kunena 8.0
     */
    public static function optimizeOnSite(array $ids, bool $webp): array
    {
        $ids    = \array_slice(array_values(array_unique(array_map(intval(...), $ids))), 0, self::BATCH);
        $config = KunenaConfig::getInstance();
        $found  = ['maxWidth' => self::limit((int) $config->imageWidth), 'maxHeight' => self::limit((int) $config->imageHeight)];
        $byId   = $ids !== [] ? array_column(self::candidates(self::rows(ids: $ids), $found['maxWidth'], $found['maxHeight']), null, 'id') : [];
        $result = ['done' => 0, 'kept' => 0, 'failed' => 0, 'saved' => 0, 'tried' => []];
        $webp   = $webp && self::canWebp();
        $db     = Factory::getContainer()->get('DatabaseDriver');

        foreach ($ids as $id) {
            $row = $byId[$id] ?? null;

            if ($row === null) {
                $result['failed']++;
                $result['tried'][] = $id;

                continue;
            }

            $folder = JPATH_ROOT . '/' . trim((string) $row['folder'], '/');
            $path   = $folder . '/' . $row['filename'];

            // More pixels than fit in the memory of PHP: a fatal error, which no catch stops, and the other images were not optimized.
            if (!KunenaImage::canDecode((int) $row['width'], (int) $row['height'], $path)) {
                $result['failed']++;
                $result['tried'][] = $id;

                continue;
            }

            [$type] = self::TYPES[strtolower((string) $row['filetype'])];
            $toType = $webp && !self::isNamedInText($row) ? IMAGETYPE_WEBP : $type;
            $temp   = $folder . '/.kd-optimize-' . bin2hex(random_bytes(6));

            try {
                $image = new KunenaImage($path);

                if ($type === IMAGETYPE_JPEG) {
                    @$image->correctImageOrientation();
                }

                // The size of the picture as it is now: a photo taken upright is stored lying, so the size of the list is the one of
                // the lying picture, and the upright one put into it was smaller than the limits.
                [$newWidth, $newHeight] = self::fit($image->getWidth(), $image->getHeight(), $found['maxWidth'], $found['maxHeight']);

                if ($newWidth < $image->getWidth()) {
                    $image->resize($newWidth, $newHeight, false, KunenaImage::SCALE_INSIDE);
                }

                $saved = $image->toFile($temp, $toType, ['quality' => $toType === IMAGETYPE_PNG ? 9 : self::QUALITY]);
                $image->destroy();
            } catch (Throwable) {
                $saved = false;
            }

            clearstatcache();

            // A file which is no picture never takes the place of one.
            if (!$saved || !is_file($temp) || !@getimagesize($temp)) {
                @unlink($temp);
                $result['failed']++;
                $result['tried'][] = $id;

                continue;
            }

            $newSize = (int) filesize($temp);

            // The new file only when it is really smaller, or has fewer pixels: a photo which was optimized before got a few hundred bytes smaller
            // each time. It lost quality in every run, and stayed before the images which had no turn yet.
            if ($newSize >= $row['bytes'] || ($row['newWidth'] >= $row['width'] && $newSize > $row['bytes'] * 0.95)) {
                @unlink($temp);
                $result['kept']++;
                $result['tried'][] = $id;

                continue;
            }

            $filename = $toType === $type ? (string) $row['filename'] : self::freeName($folder, self::rename((string) $row['filename'], 'webp'));
            $target   = $folder . '/' . $filename;

            // The file of another name is a free name: the WebP of "photo.jpg" replaced the file "photo.webp" of another attachment
            // (or of "photo.png" optimized in the same run). The old file goes once the new one is in place: when the last step
            // failed, the attachment was left without any file.
            if (!@rename($temp, $target . '.new') || !@rename($target . '.new', $target)) {
                @unlink($temp);
                @unlink($target . '.new');
                $result['failed']++;
                $result['tried'][] = $id;

                continue;
            }

            $filetype = $toType === $type ? (string) $row['filetype'] : 'image/webp';
            $real     = $toType === $type ? (string) $row['filename_real'] : self::rename((string) $row['filename_real'], 'webp');
            $hash     = (string) md5_file($target);
            $query    = $db->createQuery()
                ->update($db->quoteName('#__kunena_attachments'))
                ->set($db->quoteName('size') . ' = :size')
                ->set($db->quoteName('filename') . ' = :filename')
                ->set($db->quoteName('filename_real') . ' = :real')
                ->set($db->quoteName('filetype') . ' = :filetype')
                ->set($db->quoteName('hash') . ' = :hash')
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':size', $newSize, ParameterType::INTEGER)
                ->bind(':filename', $filename)
                ->bind(':real', $real)
                ->bind(':filetype', $filetype)
                ->bind(':hash', $hash)
                ->bind(':id', $id, ParameterType::INTEGER);

            // The row first, then the old file: an update which failed (a name longer than the column) ended the run after the old
            // file was deleted, and the row named a file which was gone.
            try {
                $db->setQuery($query)->execute();
            } catch (Throwable) {
                if ($target !== $path) {
                    @unlink($target);
                }

                $result['failed']++;
                $result['tried'][] = $id;

                continue;
            }

            // Not the file of another attachment too.
            if ($target !== $path && !KunenaAttachment::isFileShared((string) $row['folder'], (string) $row['filename'], $id)) {
                @unlink($path);

                // And the copies of the old file, which keep its name (KunenaAttachment::deleteFile() has the same folders): the
                // thumbnail of the new name was not found (the full image was shown instead), and the raw copy stayed at its address.
                // Without a thumbnail the new image is shown, which is the smaller one now.
                foreach (['thumb', 'raw'] as $copy) {
                    @unlink($folder . '/' . $copy . '/' . $row['filename']);
                }
            }

            $result['done']++;
            $result['saved'] += $row['bytes'] - $newSize;
        }

        return $result;
    }

    /**
     * Does its message show the image by its name (old posts: [attachment]photo.jpg[/attachment]), or does a text of the forum have its
     * address (a pasted link, also one of its thumbnail)? As WebP it gets another name: the message showed the name instead of the
     * image, and an image which was copied into another post, a signature or an announcement was gone for good.
     *
     * @param   array<string, mixed>  $row  The row of the attachment.
     *
     * @since   Kunena 8.0
     */
    private static function isNamedInText(array $row): bool
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $mesid = (int) $row['mesid'];
        $query = $db->createQuery()
            ->select($db->quoteName('message'))
            ->from($db->quoteName('#__kunena_messages_text'))
            ->where($db->quoteName('mesid') . ' = :mesid')
            ->bind(':mesid', $mesid, ParameterType::INTEGER);
        $text  = (string) $db->setQuery($query)->loadResult();

        foreach (array_filter([(string) $row['filename_real'], (string) $row['filename']]) as $name) {
            if (preg_match('~\[attachment\]\s*' . preg_quote($name, '~') . '\s*\[/attachment\]~i', $text)) {
                return true;
            }
        }

        // The address in any text, not in its own message only.
        $places = [];

        foreach (['', 'thumb/', 'raw/'] as $copy) {
            foreach (array_unique([(string) $row['filename'], rawurlencode((string) $row['filename'])]) as $name) {
                $places[] = $db->quote('%' . $db->escape(trim((string) $row['folder'], '/') . '/' . $copy . $name, true) . '%', false);
            }
        }

        foreach (self::TEXTS as [$table, $column]) {
            $query = $db->createQuery()
                ->select('1')
                ->from($db->quoteName($table))
                ->where($db->quoteName($column) . ' LIKE ' . implode(' OR ' . $db->quoteName($column) . ' LIKE ', $places));

            if ($db->setQuery($query, 0, 1)->loadResult()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The largest size of an image: 0 is no limit, as in the upload. It was 100 here, and every image of the forum was overwritten by one of 100
     * pixels.
     *
     * @param   int  $size  The size of the configuration.
     *
     * @since   Kunena 8.0
     */
    private static function limit(int $size): int
    {
        return $size > 0 ? max(100, $size) : 0;
    }

    /**
     * The attachments which are images of a type which is optimized, the heaviest first. Those which were tried come last: with 500 of them
     * the images behind them were never looked at.
     *
     * @param   int[]  $tried  The images which an earlier run left as they are.
     * @param   int    $start  The number of images to leave out.
     * @param   int[]  $ids    Only these attachments.
     *
     * @since   Kunena 8.0
     */
    private static function rows(array $tried = [], int $start = 0, array $ids = []): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['a.id', 'a.mesid', 'a.userid', 'a.folder', 'a.filename', 'a.filename_real', 'a.filetype', 'a.size', 'm.thread', 'm.catid']))
            ->from($db->quoteName('#__kunena_attachments', 'a'))
            ->leftJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('a.mesid'))
            ->whereIn('LOWER(' . $db->quoteName('a.filetype') . ')', array_keys(self::TYPES), ParameterType::STRING);

        if ($ids !== []) {
            $query->whereIn($db->quoteName('a.id'), $ids);
        }

        if ($tried !== []) {
            $query->order($db->quoteName('a.id') . ' IN (' . implode(',', array_map(intval(...), $tried)) . ') ASC');
        }

        $query->order([$db->quoteName('a.size') . ' DESC', $db->quoteName('a.id') . ' ASC']);

        return (array) $db->setQuery($query, $start, self::SCAN_LIMIT)->loadAssocList();
    }
}
