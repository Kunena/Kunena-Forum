<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Forum.Category
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Category;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\File;
use RuntimeException;

/**
 * The image a category has as its own icon: the file media/kunena/category_images/icon_<category id>.<extension>.
 *
 * @since   Kunena 8.0
 */
abstract class KunenaCategoryIcon
{
    /**
     * The types of the images which can be uploaded and their extension.
     *
     * @since   Kunena 8.0
     */
    public const array TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

    /**
     * The biggest file which can be uploaded, in bytes.
     *
     * @since   Kunena 8.0
     */
    public const int MAX_SIZE = 1048576;

    /**
     * The icon files of all the categories, by category id (one look in the folder per request).
     *
     * @var     string[]|null
     * @since   Kunena 8.0
     */
    protected static mixed $files = null;

    /**
     * Remove the icon of the category.
     *
     * @param   int  $id  The category id.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function delete(int $id): void
    {
        foreach (self::TYPES as $extension) {
            $path = self::folder() . '/icon_' . $id . '.' . $extension;

            if (is_file($path)) {
                @unlink($path);
            }
        }

        self::$files = null;
    }

    /**
     * Give a category the image of another one ("Save as Copy"): the form of the copy showed the image, and the copy had none.
     *
     * @param   int  $from  The category which has the image.
     * @param   int  $to    The new category.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function copy(int $from, int $to): void
    {
        foreach (self::TYPES as $extension) {
            $path = static::folder() . '/icon_' . $from . '.' . $extension;

            if (is_file($path)) {
                @copy($path, static::folder() . '/icon_' . $to . '.' . $extension);
            }
        }

        self::$files = null;
    }

    /**
     * The folder of the icons.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected static function folder(): string
    {
        return JPATH_ROOT . '/media/kunena/category_images';
    }

    /**
     * The tag of the icon of the category.
     *
     * @param   int  $id    The category id.
     * @param   int  $size  The size (the biggest width and height) of the image in pixels.
     *
     * @return  string  The image, or an empty string when the category has no icon of its own.
     *
     * @since   Kunena 8.0
     */
    public static function getImage(int $id, int $size = 48): string
    {
        $url = self::getUrl($id);

        if ($url === null) {
            return '';
        }

        return '<img loading="lazy" class="kcategory-icon-image" style="max-width:' . $size . 'px;max-height:' . $size . 'px" src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" alt="" />';
    }

    /**
     * The address of the icon of the category.
     *
     * @param   int  $id  The category id.
     *
     * @return  string|null  The address, or null when the category has no icon of its own.
     *
     * @since   Kunena 8.0
     */
    public static function getUrl(int $id): ?string
    {
        if (self::$files === null) {
            self::$files = [];

            foreach (glob(self::folder() . '/icon_*.*') ?: [] as $file) {
                if (preg_match('/^icon_(\d+)\.(png|jpg|gif|webp)$/', basename($file), $match)) {
                    self::$files[(int) $match[1]] = basename($file);
                }
            }
        }

        if (!isset(self::$files[$id])) {
            return null;
        }

        // The time of the file is in the address: a new icon is shown at once, not the old one from the cache.
        return Uri::root(true) . '/media/kunena/category_images/' . self::$files[$id] . '?' . (int) filemtime(self::folder() . '/' . self::$files[$id]);
    }

    /**
     * Save the uploaded image as the icon of the category.
     *
     * @param   int    $id    The category id.
     * @param   array  $file  The entry of the uploaded file in $_FILES.
     *
     * @return  void
     *
     * @throws  RuntimeException  When the file is not an image which can be used.
     * @since   Kunena 8.0
     */
    public static function save(int $id, array $file): void
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error === UPLOAD_ERR_NO_FILE) {
            return;
        }

        if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException(Text::_('COM_KUNENA_CATEGORY_ICON_IMAGE_UPLOAD_FAILED'));
        }

        if ((int) $file['size'] > self::MAX_SIZE) {
            throw new RuntimeException(Text::sprintf('COM_KUNENA_CATEGORY_ICON_IMAGE_TOO_BIG', (int) (self::MAX_SIZE / 1024)));
        }

        /**
         * The temporary file of PHP (is_uploaded_file() above): PHP chooses its tmp_name, a request can not (for the taint analysis
         * of Psalm, which takes all of $_FILES as text of the user).
         * @psalm-taint-escape input
         */
        $tmpName = (string) $file['tmp_name'];

        // The type is read from the content of the file, never from its name.
        $info = @getimagesize($tmpName);

        if (!$info || !isset(self::TYPES[$info[2]])) {
            throw new RuntimeException(Text::_('COM_KUNENA_CATEGORY_ICON_IMAGE_WRONG_TYPE'));
        }

        // Two uploads at the same time may both find no folder: the second mkdir() fails, the first made it.
        if (!is_dir(self::folder()) && !@mkdir(self::folder(), 0755, true) && !is_dir(self::folder())) {
            throw new RuntimeException(Text::_('COM_KUNENA_CATEGORY_ICON_IMAGE_UPLOAD_FAILED'));
        }

        // One icon per category: the old one (it may have another extension) goes.
        self::delete($id);

        if (!File::upload($tmpName, self::folder() . '/icon_' . $id . '.' . self::TYPES[$info[2]])) {
            throw new RuntimeException(Text::_('COM_KUNENA_CATEGORY_ICON_IMAGE_UPLOAD_FAILED'));
        }

        self::$files = null;
    }
}
