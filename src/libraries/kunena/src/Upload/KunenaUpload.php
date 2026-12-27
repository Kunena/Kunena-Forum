<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Upload
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Upload;

\defined('_JEXEC') or die;

use Exception;
use finfo;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\File;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\File\KunenaFile;
use Kunena\Forum\Libraries\Folder\KunenaFolder;
use Kunena\Forum\Libraries\Path\KunenaPath;
use RuntimeException;
use StdClass;

/**
 * Class to handle file uploads.
 *
 * @since   Kunena 4.0
 */
class KunenaUpload
{
    /**
     * The number of uploads which a user may have started and not finished.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public const int MAX_UNFINISHED = 10;

    /**
     * The number of uploads which all the guests together may have started and not finished.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public const int MAX_UNFINISHED_GUESTS = 40;

    /**
     * The types which are never stored, whatever the configuration says: scripts and pages which a server or a browser runs (the
     * .htaccess of the media folders protects only on Apache). The same list as the files of the inbox, with shtml.
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected const array FORBIDDEN = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'inc', 'cgi', 'pl', 'py', 'sh', 'shtml', 'exe', 'bat', 'cmd', 'com', 'js', 'html', 'htm', 'xhtml', 'svg', 'htaccess', 'ini', 'xht', 'xml', 'xsl', 'svgz', 'shtm', 'asp', 'aspx', 'jsp', 'jspx', 'mjs', 'htc'];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $validExtensions = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $filename = null;

    /**
     * What tells this upload from another one of the same name at the same moment (sent by the uploader of the page), empty without it.
     *
     * @var     string
     * @since   Kunena 8.0
     */
    protected string $uploadId = '';

    /**
     * Add file extensions to allowed list.
     *
     * @param   array  $extensions  List of file extensions, supported values are like: zip, .zip, tar.gz, .tar.gz.
     *
     * @return  $this
     *
     * @since   Kunena 6.0
     */
    public function addExtensions(array $extensions): KunenaUpload
    {
        foreach ($extensions as $ext) {
            $ext = trim((string) $ext, ". \t\n\r\0\x0B");

            if (!$ext) {
                continue;
            }

            // A type of a script is never allowed, as any part of a type with several parts (tar.php, and php.txt too: the file
            // is stored as name.php.txt, which a server that maps .php by an extension anywhere in the name runs).
            $parts = explode('.', strtolower($ext));

            if (array_intersect($parts, self::FORBIDDEN)) {
                continue;
            }

            $ext                         = '.' . $ext;
            $this->validExtensions[$ext] = $ext;
        }

        return $this;
    }

    /**
     * Allow SVG for this upload: only for an avatar, whose file is cleaned before it is stored (see KunenaSvgSanitizer).
     * addExtensions() keeps refusing svg for every other upload.
     *
     * @return  $this
     *
     * @since   Kunena 8.0
     */
    public function allowSvgAvatar(): KunenaUpload
    {
        $this->validExtensions['.svg'] = '.svg';

        return $this;
    }

    /**
     * Upload a file via AJAX, supports chunks and fallback to regular file upload.
     *
     * @param   array  $options  Upload options.
     *
     * @return  array Updated options.
     *
     * @since   Kunena 6.0
     */
    public function ajaxUpload(array $options): array
    {
        static $defaults = [
            'completed'  => false,
            'filename'   => null,
            'size'       => 0,
            'mime'       => null,
            'hash'       => null,
            'chunkStart' => 0,
            'chunkEnd'   => 0,
            'image_type' => null,
        ];

        $options += $defaults;

        $exception = null;
        $in        = null;
        $out       = null;
        $size      = 0;
        $outFile   = null;
        $type      = $options['mime'];

        // Look for the content type header
        if (isset($_SERVER['HTTP_CONTENT_TYPE'])) {
            $contentType = $_SERVER['HTTP_CONTENT_TYPE'];
        } elseif (isset($_SERVER['CONTENT_TYPE'])) {
            $contentType = $_SERVER['CONTENT_TYPE'];
        } else {
            $contentType = '';
        }

        // The time limit of the server, given back after the chunk is read.
        $timeLimit = (int) \ini_get('max_execution_time');

        try {
            // Set filename for future queries.
            $this->filename = $options['filename'];
            $this->uploadId = (string) ($options['upload'] ?? '');

            $folder = $this->getFolder();

            // Create target directory if it does not exist.
            if (!KunenaFolder::create($folder)) {
                throw new RuntimeException(Text::_('Failed to create upload directory.'), 500);
            }

            // Calculate temporary filename.
            $outFile = $this->getProtectedFile();

            // A new upload: not when the user has too many which were never finished. A request which sends less than the size
            // it names leaves its temporary file behind, and no limit counted those files (the limit of the pending uploads
            // counts the finished ones): one request for each new file name filled the disk.
            if (!$options['chunkStart'] && !is_file($outFile)) {
                [$owner, $limit] = $this->temporaryOwner();

                if (self::unfinished($folder, $owner, time()) >= $limit) {
                    throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_PENDING', $limit), 429);
                }
            }

            if ($options['chunkEnd'] > $options['size'] || $options['chunkStart'] > $options['chunkEnd']) {
                throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_EXTRA_CHUNK'), 400);
            }

            if (strpos($contentType, 'multipart') !== false) {
                // Older WebKit browsers didn't support multipart in HTML5.
                $exception = $this->checkUpload($_FILES['file']);

                if ($exception) {
                    throw $exception;
                }

                $in = fopen($_FILES['file']['tmp_name'], 'rb');
            } else {
                // Multi-part upload.
                $in = fopen('php://input', 'rb');
            }

            if (!$in) {
                throw new RuntimeException(Text::_('Failed to open upload input stream.'), 500);
            }

            // Open temporary file.
            $out = fopen($outFile, !$options['chunkStart'] ? 'wb' : 'r+b');

            if (!$out) {
                throw new RuntimeException(Text::_('Failed to open upload output stream.'), 500);
            }

            // Get current size for the file.
            $stat = fstat($out);

            if (!$stat) {
                throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_STAT', $options['filename']), 500);
            }

            $size = $stat['size'];

            if ($options['chunkStart'] > $size) {
                throw new RuntimeException(Text::sprintf('Missing data chunk at location %d.', $size), 500);
            }

            fseek($out, $options['chunkStart']);

            while (!feof($in)) {
                // 8 seconds for every 8 kB, to end a transfer which stalls (< 1kb/sec). That works where PHP counts the real
                // time (Windows); elsewhere the wait for the data is not counted and the timeout of the web server ends it.
                @set_time_limit(8);

                $buff = fread($in, 8192);

                if ($buff === false) {
                    throw new RuntimeException(Text::_('Failed to read from upload input stream.'), 500);
                }

                $bytes = fwrite($out, $buff);

                if ($bytes === false) {
                    throw new RuntimeException(Text::_('Failed to write into upload output stream.'), 500);
                }

                $size += $bytes;

                if ($options['image_type'] == 'avatar') {
                    if (!$this->checkFileSizeAvatar($size)) {
                        throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_AVATAR_EXCEED_LIMIT_IN_CONFIGURATION'), 500);
                    }
                } else {
                    if (stripos($type, 'image/') === false && stripos($type, 'image/') <= 0) {
                        if (!$this->checkFileSizeFileAttachment($size)) {
                            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_EXCEED_LIMIT_IN_CONFIGURATION'), 500);
                        }
                    }

                    if (stripos($type, 'image/') !== false && stripos($type, 'image/') >= 0) {
                        if (!$this->checkFileSizeImageAttachment($size)) {
                            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_IMAGE_EXCEED_LIMIT_IN_CONFIGURATION'), 500);
                        }
                    }
                }
            }
        } catch (Exception $exception) {
        }

        // The time limit of the server again, counted from here. It was 25 seconds: the rest of the request (the check of the
        // file, a picture made smaller, the save of the attachment) stopped after that on a server which allows more.
        @set_time_limit($timeLimit);

        if ($in) {
            fclose($in);
        }

        if ($out) {
            fclose($out);
        }

        if ($exception instanceof Exception) {
            $this->cleanup();

            throw $exception;
        }

        // Generate response.
        if ((\is_null($options['size']) && $size) || $size === $options['size']) {
            $options['size']      = (int) $size;
            $options['completed'] = true;
        }

        $options['chunkStart'] = (int) $size;

        if ($options['completed']) {
            $options['mime'] = KunenaFile::getMime($outFile);

            // While the chunks came in, the limit (the one of images or the one of files) was chosen by the type which the
            // browser named: a client named the type with the larger limit. The whole file is here now: the limit of what the
            // file really is decides.
            if ($options['image_type'] != 'avatar') {
                $config = KunenaConfig::getInstance();
                $over   = self::overLimit((string) $options['mime'], (int) $size, (int) $config->imageSize, (int) $config->fileSize);

                if ($over !== null) {
                    $this->cleanup();

                    throw new RuntimeException(
                        Text::_($over === 'image' ? 'COM_KUNENA_UPLOAD_ERROR_IMAGE_EXCEED_LIMIT_IN_CONFIGURATION' : 'COM_KUNENA_UPLOAD_ERROR_FILE_EXCEED_LIMIT_IN_CONFIGURATION'),
                        500
                    );
                }

                // The options "Check MIME Types" and "Legal MIME Types": an image whose real type is not in the list is refused.
                // Nothing read the two options (the text of the refusal was there, and the security audit of the tools said that
                // the types were checked): a file with the name of a picture and another content was accepted.
                if (self::mimeRefused((string) $options['filename'], (string) $options['mime'], (bool) $config->checkMimeTypes, (string) $config->imageMimeTypes, (string) $config->imageTypes)) {
                    $this->cleanup();

                    throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_MIME', (string) $options['mime'], (string) $config->imageMimeTypes), 400);
                }
            }

            $options['hash'] = md5_file($outFile);
        } else {
            if ($size) {
                $options['mime'] = KunenaFile::getMime($outFile);
            }
        }

        return $options;
    }

    /**
     * Is an uploaded attachment larger than the limit of its kind? The kind is the type which was read from the file (an image
     * or another file), not the one the browser named.
     *
     * @param   string   $mime         The type read from the file.
     * @param   integer  $size         The size of the file in bytes.
     * @param   integer  $imageSizeKb  The option "Max. image file size" (KB).
     * @param   integer  $fileSizeKb   The option "Max. file size" (KB).
     *
     * @return  string|null  'image' or 'file' when the limit of that kind is exceeded, null when the size is allowed.
     *
     * @since   Kunena 8.0
     */
    public static function overLimit(string $mime, int $size, int $imageSizeKb, int $fileSizeKb): ?string
    {
        $kind = stripos(trim($mime), 'image/') === 0 ? 'image' : 'file';

        return $size > ($kind === 'image' ? $imageSizeKb : $fileSizeKb) * 1024 ? $kind : null;
    }

    /**
     * Is an uploaded image refused by its type? An image is a file with the extension of an image or whose content is one; its
     * type is the one which was read from the file.
     *
     * @param   string   $filename    The name of the file.
     * @param   string   $mime        The type read from the file (empty when it could not be read: nothing is refused then).
     * @param   boolean  $check       The option "Check MIME Types".
     * @param   string   $allowed     The option "Legal MIME Types" (comma separated; empty: every type).
     * @param   string   $extensions  The option "Allowed image types", the extensions of the images (comma separated).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function mimeRefused(string $filename, string $mime, bool $check, string $allowed, string $extensions): bool
    {
        $list = static fn (string $text): array => array_values(array_filter(array_map('trim', explode(',', strtolower($text))), 'strlen'));
        $mime = strtolower(trim(explode(';', $mime)[0]));

        if (!$check || $mime === '' || !$list($allowed)) {
            return false;
        }

        $image = \in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), $list($extensions), true) || str_starts_with($mime, 'image/');

        return $image && !\in_array($mime, $list($allowed), true);
    }

    /**
     * Convert into human-readable format bytes to kB, MB, GB
     *
     * @param   integer      $bytes       size in bytes
     * @param   string|null  $force_unit  a definitive unit
     * @param   string|null  $format      the return string format
     * @param   boolean      $si          whether to use SI prefixes or IEC
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function bytes(int $bytes, $force_unit = null, $format = null, $si = true): string
    {
        // Format string
        $format = ($format === null) ? '%01.2f %s' : (string) $format;

        $units = [Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_WEIGHT_BYTES'),
            Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_WEIGHT_KB'),
            Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_WEIGHT_MB'),
            Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_WEIGHT_GB'),
        ];
        $mod   = 1024;

        // Determine unit to use
        if (($power = array_search((string) $force_unit, $units)) === false) {
            $power = ($bytes > 0) ? min((int) floor(log($bytes, $mod)), \count($units) - 1) : 0;
        }

        return \sprintf($format, $bytes / pow($mod, $power), $units[$power]);
    }

    /**
     * Check if filesize on avatar which on going to be uploaded doesn't exceed the limits set by Kunena configuration
     * and Php configuration
     *
     * @param   int  $fileSize  filesize
     *
     * @return boolean
     * @throws Exception
     * @since Kunena 6.0
     */
    protected function checkFileSizeAvatar(int $fileSize)
    {
        if ($fileSize > \intval(KunenaConfig::getInstance()->avatarSize * 1024)) {
            return false;
        }

        return $this->getPhpUploadLimit();
    }

    /**
     * Check if fileSize on file which on going to be uploaded doesn't exceed the limits set by Kunena configuration
     * and PHP configuration
     *
     * @param   int  $fileSize  The size of file in bytes
     *
     * @return  integer
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function checkFileSizeFileAttachment(int $fileSize)
    {
        $file = $fileSize > KunenaConfig::getInstance()->fileSize * 1024;

        if ($file) {
            return false;
        }

        return $this->getPhpUploadLimit();
    }

    /**
     * Check if fileSize on image file which on going to be uploaded doesn't exceed the limits set by Kunena
     * configuration and PHP configuration
     *
     * @param   int     $fileSize    The size of file in bytes
     * @param   string  $image_type  The type of image : avatar or attachment image
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function checkFileSizeImage(int $fileSize, string $image_type)
    {
        if ($image_type == 'avatar') {
            $config_size = KunenaConfig::getInstance()->avatarSize;
        } else {
            $config_size = KunenaConfig::getInstance()->imageSize;
        }

        $image = $fileSize > \intval($config_size * 1024);

        if ($image) {
            return false;
        }

        return $this->getPhpUploadLimit();
    }

    /**
     * Check if filesize on image file which on going to be uploaded doesn't exceed the limits set by Kunena
     * configuration and PHP configuration
     *
     * @param   int  $filesize  The size of file in bytes
     *
     * @return boolean
     * @throws Exception
     * @since Kunena 6.0
     */
    protected function checkFileSizeImageAttachment($filesize)
    {
        $image = $filesize > \intval(KunenaConfig::getInstance()->imageSize * 1024);

        if ($image) {
            return false;
        }

        return $this->getPhpUploadLimit();
    }

    /**
     * Check for upload errors.
     *
     * @param   array  $file  Entry from $_FILES array.
     *
     * @return RuntimeException|null
     *
     * @since   Kunena 6.0
     */
    protected function checkUpload(array $file): ?RuntimeException
    {
        $exception = null;

        switch ($file['error']) {
            case UPLOAD_ERR_OK:
                break;

            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_SIZE'), 400);
                break;

            case UPLOAD_ERR_PARTIAL:
                $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_PARTIAL'), 400);
                break;

            case UPLOAD_ERR_NO_FILE:
                $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_NO_FILE'), 400);
                break;

            case UPLOAD_ERR_NO_TMP_DIR:
                $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_NO_TMP_DIR'), 500);
                break;

            case UPLOAD_ERR_CANT_WRITE:
                $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_CANT_WRITE'), 500);
                break;

            case UPLOAD_ERR_EXTENSION:
                $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_PHP_EXTENSION'), 500);
                break;

            default:
                $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_UNKNOWN'), 500);
        }

        if (!$exception && (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name']))) {
            $exception = new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED'), 400);
        }

        return $exception;
    }

    /**
     * Clean up temporary file if it exists.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function cleanup(): void
    {
        if (!$this->filename) {
            return;
        }

        // The temporary file of the upload, in the upload folder. The name of the upload comes from the request: removing the file
        // of that name removed any file of the site which a failing upload named (a path from the root of the site), and left
        // the temporary file behind.
        $file = $this->getProtectedFile();

        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * Get upload folder.
     *
     * @return  string  Absolute path.
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getFolder(): string
    {
        $dir = KunenaPath::tmpdir();

        return "{$dir}/uploads";
    }

    /**
     * Removes the parts of the uploads which were never finished (the size of the request was never reached) once they are older
     * than the grace of the pending uploads: they stayed in the temporary folder for good, outside the limit of the pending uploads
     * (which counts the rows of the attachments, and they have none).
     *
     * @param   string  $folder  The temporary folder of the uploads (getFolder()).
     * @param   int     $now     The current time.
     *
     * @return  integer  The files removed.
     *
     * @since   Kunena 8.0
     */
    public static function removeStaleTemp(string $folder, int $now): int
    {
        $removed = 0;

        foreach (is_dir($folder) ? (scandir($folder) ?: []) : [] as $name) {
            $path = $folder . '/' . $name;

            // Not the files which protect the folder, nor a folder or a link.
            if ($name[0] === '.' || $name === 'index.html' || !is_file($path) || is_link($path)) {
                continue;
            }

            if (KunenaPendingAttachment::mayRemove((int) filemtime($path), $now) && @unlink($path)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Get new instance of upload class.
     *
     * @param   array  $extensions  List of allowed file extensions.
     *
     * @return  KunenaUpload
     *
     * @since   Kunena 6.0
     */
    public static function getInstance(array $extensions = []): KunenaUpload
    {
        $instance = new self();

        if ($extensions) {
            $instance->addExtensions($extensions);
        }

        return $instance;
    }

    /**
     * Get the largest file which PHP accepts: the smallest of the upload, post and memory limits.
     * PHP treats 0 (post_max_size) and -1 (memory_limit) as "no limit".
     *
     * @return  integer  Size in bytes, at least 1.
     *
     * @since   Kunena 8.0
     */
    protected function getPhpUploadLimit(): int
    {
        $limits = [];

        foreach (['upload_max_filesize', 'post_max_size', 'memory_limit'] as $name) {
            $bytes = self::toBytes((string) \ini_get($name));

            if ($bytes > 0) {
                $limits[] = $bytes;
            }
        }

        return $limits ? (int) min($limits) : PHP_INT_MAX;
    }

    /**
     * @param   string  $filename  Original filename.
     *
     * @return  string  Path pointing to the protected file.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getProtectedFile($filename = null): string
    {
        $filename = $filename ? $filename : $this->filename;

        return $this->getFolder() . '/' . $this->getProtectedFilename($filename);
    }

    /**
     * HMAC-SHA256 keyed with the site secret, stable for one file, user and session so the chunks of one upload meet in one
     * file. Each input has its length in front, so two different sets of inputs never give the same message.
     *
     * @param   string  $filename  Original filename.
     *
     * @return  string  Protected filename.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getProtectedFilename($filename = null): string
    {
        $filename = $filename ? $filename : $this->filename;

        $user             = Factory::getApplication()->getIdentity();
        $session          = Factory::getApplication()->getSession();
        list($name, $ext) = $this->splitFilename($filename);

        $parts = ['kunena-upload'];

        foreach ([(string) $name, (string) (int) $user->id, (string) $session->getToken(), (string) $ext] as $value) {
            $parts[] = \strlen($value) . ':' . $value;
        }

        // Two pictures from the clipboard are both image.png: sent at once they were written into one file, and one of them was lost or both
        // were the same picture.
        if ($this->uploadId !== '') {
            $parts[] = \strlen($this->uploadId) . ':' . $this->uploadId;
        }

        // With the owner in front of it, so that the unfinished uploads of one user can be counted (see unfinished()).
        return $this->temporaryOwner()[0] . '-' . hash_hmac('sha256', implode('|', $parts), (string) Factory::getApplication()->get('secret'));
    }

    /**
     * The start of the names of the temporary files of the user who uploads, and how many unfinished uploads he may have. A user
     * has his own (by his id, whatever his session); the guests share one, with a higher limit: a guest gets a new session
     * whenever he wants one, so a limit for each session would be no limit.
     *
     * @return  array{0: string, 1: int}
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function temporaryOwner(): array
    {
        $userid = (int) Factory::getApplication()->getIdentity()->id;

        if ($userid <= 0) {
            return ['guest', self::MAX_UNFINISHED_GUESTS];
        }

        return ['u' . substr(hash_hmac('sha256', 'kunena-upload-owner|' . $userid, (string) Factory::getApplication()->get('secret')), 0, 16), self::MAX_UNFINISHED];
    }

    /**
     * The number of unfinished uploads of an owner in the folder of the temporary files. Those which were not written to for an
     * hour are removed first (an upload which goes on writes its file with every chunk).
     *
     * @param   string   $folder  The folder of the temporary files.
     * @param   string   $owner   The start of the names of the files of the owner (see temporaryOwner()).
     * @param   integer  $now     The time (a UNIX time stamp).
     *
     * @return  integer
     *
     * @since   Kunena 8.0
     */
    public static function unfinished(string $folder, string $owner, int $now): int
    {
        $count = 0;

        foreach (is_dir($folder) ? (scandir($folder) ?: []) : [] as $name) {
            $path = $folder . '/' . $name;

            if (!str_starts_with($name, $owner . '-') || !is_file($path) || is_link($path)) {
                continue;
            }

            if ($now - (int) filemtime($path) > 3600 && @unlink($path)) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    /**
     * Split filename by valid extension.
     *
     * @param   string  $filename  Name of the file.
     *
     * @return  array  File parts: list($name, $extension).
     *
     * @throws  RuntimeException
     * @since   Kunena 6.0
     */
    public function splitFilename($filename = null): array
    {
        $filename = $filename ? $filename : $this->filename;

        if (!$filename) {
            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_NO_FILE'), 400);
        }

        // Check if file extension matches any allowed extensions (case-insensitive)
        foreach ($this->validExtensions as $ext) {
            $extension = StringHelper::substr($filename, -StringHelper::strlen($ext));

            if (StringHelper::strtolower($extension) == StringHelper::strtolower($ext)) {
                // File must contain one letter before extension
                $name      = StringHelper::substr($filename, 0, -StringHelper::strlen($ext));
                $extension = StringHelper::substr($extension, 1);

                // Not !$name: a picture may have the name 0.
                if ($name === '') {
                    break;
                }

                return [$name, $extension];
            }
        }

        // Need to set the filename to null else it will delete a file at Joomla! root if it has the same name as the one uploaded
        $this->filename = null;

        throw new RuntimeException(
            Text::sprintf('COM_KUNENA_UPLOAD_ERROR_EXTENSION_FILE', implode(', ', $this->validExtensions)),
            400
        );
    }

    /**
     * Convert value into bytes.
     *
     * @param   string  $value  Value, for example: 1G, 10M, 120k...
     *
     * @return  float|integer  Value in bytes. A negative value (like memory_limit = -1) means unlimited.
     *
     * @since   Kunena 6.0
     */
    public static function toBytes(string $value)
    {
        $value = trim($value);
        $bytes = (float) $value;
        $unit  = strtolower(substr($value, -1));

        if ($bytes < 0) {
            return PHP_INT_MAX;
        }

        // The shorthand units are cumulative: g falls through m and k.
        switch ($unit) {
            case 'g':
                $bytes *= 1024;
                // No break
            case 'm':
                $bytes *= 1024;
                // No break
            case 'k':
                $bytes *= 1024;
        }

        return $bytes;
    }

    /**
     * Upload file by passing it by HTML input
     *
     * @param   array   $fileInput    The file object returned by Joomla\Input\Input
     * @param   string  $destination  The path of destination of file uploaded
     * @param   string  $type         The type of file uploaded: attachment or avatar
     *
     * @return  object
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function upload(array $fileInput, string $destination, $type = 'attachment')
    {
        $file       = new StdClass();
        $file->ext  = File::getExt($fileInput['name']);
        $file->ext  = strtolower($file->ext);
        $file->size = $fileInput['size'];
        $config     = KunenaFactory::getConfig();

        /**
         * The temporary file which PHP made for the upload ($_FILES): PHP chooses its tmp_name, a request can not (it gives the
         * name, which is checked apart). For the taint analysis of Psalm, which takes all of $_FILES as text of the user.
         * @psalm-taint-escape input
         */
        $tmpName = (string) $fileInput['tmp_name'];

        if ($type != 'attachment' && $config->attachmentUtf8) {
            $file->tmp_name = $tmpName;
        } else {
            $pathInfo       = pathinfo($tmpName);
            $file->tmp_name = $pathInfo['dirname'] . '/' . File::makeSafe($pathInfo['basename']);
        }

        $file->error       = $fileInput['error'];
        $file->destination = $destination . '.' . $file->ext;
        $file->success     = false;
        $file->isAvatar    = false;

        if ($type == 'avatar') {
            $file->isAvatar = true;
        }

        if ($file->isAvatar) {
            if (!$this->checkFileSizeImage($file->size, 'avatar')) {
                throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_AVATAR_EXCEED_LIMIT_IN_CONFIGURATION'), 500);
            }

            $avatarTypes = strtolower(KunenaConfig::getInstance()->avatarTypes);
            $a           = explode(', ', $avatarTypes);

            if (!\in_array($file->ext, $a, true)) {
                throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_EXTENSION_FILE', implode(', ', $a)), 500);
            }
        }

        if (!is_uploaded_file($file->tmp_name)) {
            $exception = $this->checkUpload($fileInput);

            if ($exception) {
                throw $exception;
            }
        } elseif ($file->error != 0) {
            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED'), 500);
        }

        // Check if file extension matches any allowed extensions (case-insensitive)
        foreach ($this->validExtensions as $ext) {
            $extension = StringHelper::substr($file->tmp_name, -StringHelper::strlen($ext));

            if (StringHelper::strtolower($extension) == StringHelper::strtolower($ext)) {
                // File must contain one letter before extension
                $name      = StringHelper::substr($file->tmp_name, 0, -StringHelper::strlen($ext));

                // Not !$name: a picture may have the name 0.
                if ($name === '') {
                    throw new RuntimeException(
                        Text::sprintf('COM_KUNENA_UPLOAD_ERROR_EXTENSION_FILE', implode(', ', $this->validExtensions)),
                        400
                    );
                }
            }

            if (\extension_loaded('fileinfo')) {
                $finfo = new finfo(FILEINFO_MIME);
                $type  = $finfo->file($file->tmp_name);
            } else {
                throw new RuntimeException("Fileinfo extension not loaded.");
            }

            if (!$file->isAvatar && stripos($type, 'image/') !== false) {
                if (!$this->checkFileSizeImageAttachment($file->size)) {
                    throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_IMAGE_EXCEED_LIMIT_IN_CONFIGURATION'), 500);
                }
            }

            if (!$file->isAvatar && stripos($type, 'image/') === false) {
                if (!$this->checkFileSizeFileAttachment($file->size)) {
                    throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_EXCEED_LIMIT_IN_CONFIGURATION'), 500);
                }
            }
        }

        if (!File::copy($file->tmp_name, $file->destination)) {
            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_RIGHT_MEDIA_DIR'), 500);
        }

        unlink($file->tmp_name);

        KunenaPath::setPermissions($file->destination);

        $file->success = true;

        return $file;
    }
}
