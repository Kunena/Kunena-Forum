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
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\CMS\Language\Text;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\File\KunenaFile;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\Image\KunenaImageHelper;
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
     * @since   Kunena 7.1.4
     */
    public const MAX_UNFINISHED = 10;

    /**
     * The number of uploads which all the guests together may have started and not finished.
     *
     * @var     integer
     * @since   Kunena 7.1.4
     */
    public const MAX_UNFINISHED_GUESTS = 40;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected $validExtensions = [];

    /**
     * The types of files which a server or a browser runs: never an upload type, whatever the configuration says.
     *
     * @var    string[]
     * @since  Kunena 7.1
     */
    protected const FORBIDDEN = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'inc', 'cgi', 'pl', 'py', 'sh', 'shtml', 'shtm', 'exe', 'bat', 'cmd', 'com', 'js', 'mjs', 'html', 'htm', 'xhtml', 'xht', 'svg', 'svgz', 'xml', 'xsl', 'htaccess', 'ini', 'asp', 'aspx', 'jsp', 'jspx', 'htc'];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected $filename;

    /**
     * @var     string|null
     * @since   Kunena 7.1
     */
    protected $temporaryFile;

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

            // A type of a script is never allowed, as any part of a type with several parts (tar.php, php.txt): a server which maps
            // .php by an extension anywhere in the name runs such a file.
            if (!$ext || array_intersect(explode('.', strtolower($ext)), self::FORBIDDEN)) {
                continue;
            }

            $ext                         = '.' . $ext;
            $this->validExtensions[$ext] = $ext;
        }

        return $this;
    }

    /**
     * Upload a file via AJAX, supports chunks and fallback to regular file upload.
     *
     * @param   array  $options  Upload options.
     *
     * @return  array Updated options.
     *
     * @throws  null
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
        $this->temporaryFile = null;

        // Look for the content type header
        if (isset($_SERVER['HTTP_CONTENT_TYPE'])) {
            $contentType = $_SERVER['HTTP_CONTENT_TYPE'];
        } elseif (isset($_SERVER['CONTENT_TYPE'])) {
            $contentType = $_SERVER['CONTENT_TYPE'];
        } else {
            $contentType = '';
        }

        try {
            // Set filename for future queries.
            $this->filename = $options['filename'];

            $folder = $this->getFolder();

            // Create target directory if it does not exist.
            if (!is_dir($folder) && !Folder::create($folder)) {
                throw new RuntimeException(Text::_('Failed to create upload directory.'), 500);
            }

            // Calculate temporary filename.
            $outFile = $this->getProtectedFile();

            // A new upload: not when the user has too many which were never finished. A request which sends less than the size it
            // names leaves its temporary file behind.
            if (!$options['chunkStart'] && !is_file($outFile)) {
                [$owner, $limit] = $this->temporaryOwner();

                if (self::unfinished($folder, $owner, time()) >= $limit) {
                    throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_UNFINISHED', $limit), 429);
                }
            }

            $this->temporaryFile = $outFile;

            if ($options['chunkEnd'] > $options['size'] || $options['chunkStart'] > $options['chunkEnd']) {
                throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_EXTRA_CHUNK'), 400);
            }

            if (strpos($contentType, 'multipart') !== false) {
                // Older WebKit browsers didn't support multi-part in HTML5.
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
                throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_STAT', $options['filename']), 500);
            }

            $size = $stat['size'];

            if ($options['chunkStart'] > $size) {
                throw new RuntimeException(Text::sprintf('Missing data chunk at location %d.', $size), 500);
            }

            fseek($out, $options['chunkStart']);

            while (!feof($in)) {
                // Set script execution time to 8 seconds in order to interrupt stalled file transfers (< 1kb/sec).
                // Not sure if it works, though, needs some testing. :)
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

        // Reset script execution time.
        @set_time_limit(25);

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
            $options['hash'] = md5_file($outFile);
        } else {
            if ($size) {
                $options['mime'] = KunenaFile::getMime($outFile);
            }
        }

        return $options;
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

        $user    = Factory::getApplication()->getIdentity();
        $session = Factory::getApplication()->getSession();
        $token   = Factory::getApplication()->get('secret') . $user->id . $session->getToken();
        list($name, $ext) = $this->splitFilename($filename);

        $parts = ['kunena-upload'];
        
        foreach ([(string) $name, (string) (int) $user->id, (string) $session->getToken(), (string) $ext] as $value) {
            $parts[] = \strlen($value) . ':' . $value;
        }
        
        // With the owner in front of it, so that the unfinished uploads of one user can be counted (see unfinished()).
        return $this->temporaryOwner()[0] . '-' . hash_hmac('sha256', implode('|', $parts), (string) Factory::getApplication()->get('secret'));
    }

    /**
     * The start of the names of the temporary files of the user who uploads, and how many unfinished uploads the user may have. A
     * user has their own (by the id, whatever the session); the guests share one, with a higher limit: a guest gets a new session
     * at any time, so a limit for each session would be no limit.
     *
     * @return  array{0: string, 1: int}
     *
     * @throws  Exception
     * @since   Kunena 7.1.4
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
     * @since   Kunena 7.1.4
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

        // Check if file extension matches any allowed extensions (case insensitive)
        foreach ($this->validExtensions as $ext) {
            $extension = StringHelper::substr($filename, -StringHelper::strlen($ext));

            if (StringHelper::strtolower($extension) == StringHelper::strtolower($ext)) {
                // File must contain one letter before extension
                $name      = StringHelper::substr($filename, 0, -StringHelper::strlen($ext));
                $extension = StringHelper::substr($extension, 1);

                if (!$name) {
                    break;
                }

                return [$name, $extension];
            }
        }

        $this->filename = null;

        throw new RuntimeException(
        	Text::sprintf('COM_KUNENA_UPLOAD_ERROR_EXTENSION_FILE', implode(', ', $this->validExtensions)),
        	400
        );
    }

    /**
     * Check for upload errors.
     *
     * @param   array  $file  Entry from $_FILES array.
     *
     * @return \RuntimeException|null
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
     * Check if filesize on avatar which on going to be uploaded doesn't exceed the limits set by Kunena configuration
     * and Php configuration
     *
     * @param   int  $fileSize  filesize
     *
     * @return boolean
     * @throws Exception
     * @since Kunena
     */
    protected function checkFileSizeAvatar(int $fileSize)
    {
        if ($fileSize > \intval(KunenaConfig::getInstance()->avatarSize * 1024)) {
            return false;
        }

        return (int) max(
        	0,
        	min(
            	$this->toBytes(\ini_get('upload_max_filesize')),
            	$this->toBytes(\ini_get('post_max_size')),
            	$this->toBytes(\ini_get('memory_limit'))
            )
        );
    }

    /**
     * Convert value into bytes.
     *
     * @param   string  $value  Value, for example: 1G, 10M, 120k...
     *
     * @return  integer  Value in bytes; PHP_INT_MAX when there is no limit (-1, 0) or the value is not understood, so that
     *                    min() of several limits ignores it.
     *
     * @since   Kunena 6.0
     */
    public static function toBytes(string $value)
    {
        // The old calculation gave 128 for "128M" and NAN for "-1".
        return KunenaImageHelper::parseBytes($value) ?? PHP_INT_MAX;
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

        return (int) max(
        	0,
        	min(
            	$this->toBytes(\ini_get('upload_max_filesize')),
            	$this->toBytes(\ini_get('post_max_size')),
            	$this->toBytes(\ini_get('memory_limit'))
            )
        );
    }

    /**
     * Check if filesize on image file which on going to be uploaded doesn't exceed the limits set by Kunena
     * configuration and PHP configuration
     *
     * @param   int  $filesize  The size of file in bytes
     *
     * @return boolean
     * @throws Exception
     * @since Kunena
     */
    protected function checkFileSizeImageAttachment($filesize)
    {
        $image = $filesize > \intval(KunenaConfig::getInstance()->imageSize * 1024);

        if ($image) {
            return false;
        }

        return (int) max(
        	0,
        	min(
            	$this->toBytes(\ini_get('upload_max_filesize')),
            	$this->toBytes(\ini_get('post_max_size')),
            	$this->toBytes(\ini_get('memory_limit'))
            )
        );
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
        if (!$this->temporaryFile || !is_file($this->temporaryFile)) {
            return;
        }

        @unlink($this->temporaryFile);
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
        $file       = new stdClass();
        $file->ext  = File::getExt($fileInput['name']);
        $file->ext  = strtolower($file->ext);
        $file->size = $fileInput['size'];
        $config     = KunenaFactory::getConfig();

        if ($type != 'attachment' && $config->attachmentUtf8) {
            $file->tmp_name = $fileInput['tmp_name'];
        } else {
            $pathInfo       = pathinfo($fileInput['tmp_name']);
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

        // Check if file extension matches any allowed extensions (case insensitive)
        foreach ($this->validExtensions as $ext) {
            $extension = StringHelper::substr($file->tmp_name, -StringHelper::strlen($ext));

            if (StringHelper::strtolower($extension) == StringHelper::strtolower($ext)) {
                // File must contain one letter before extension
                $name      = StringHelper::substr($file->tmp_name, 0, -StringHelper::strlen($ext));

                if (!$name) {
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

        // Turning a photo needs an image object (the method of the image is not static): calling it on the class was a fatal error.
        $this->correctOrientation($file->tmp_name);

        if (!File::copy($file->tmp_name, $file->destination)) {
            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_RIGHT_MEDIA_DIR'), 500);
        }

        unlink($file->tmp_name);

        KunenaPath::setPermissions($file->destination);

        $file->success = true;

        return $file;
    }

    /**
     * Turn a photo which is stored rotated (see KunenaImageHelper::needsOrientationFix()) the way it is meant to be seen.
     *
     * A photo which can not be turned is no reason to refuse the upload: the file stays as it was uploaded.
     *
     * @param   string  $file  The path of the uploaded file.
     *
     * @return  void
     *
     * @since   Kunena 7.1
     */
    protected function correctOrientation(string $file): void
    {
        if (!KunenaImageHelper::isSafeFile($file) || !KunenaImageHelper::needsOrientationFix($file)) {
            return;
        }

        try {
            $image = new KunenaImage($file);
            $image->correctImageOrientation();
            $image->toFile($file, IMAGETYPE_JPEG, ['quality' => 90]);
            unset($image);
        } catch (\Throwable $e) {
            // Keep the file as it is.
        }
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

        return (int) max(
        	0,
        	min(
            	$this->toBytes(\ini_get('upload_max_fileSize')),
            	$this->toBytes(\ini_get('post_max_size')),
            	$this->toBytes(\ini_get('memory_limit'))
            )
        );
    }

    /**
     * Convert into human readable format bytes to kB, MB, GB
     *
     * @param   integer  $bytes       size in bytes
     * @param   null     $force_unit  a definitive unit
     * @param   null     $format      the return string format
     * @param   boolean  $si          whether to use SI prefixes or IEC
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
            $power = ($bytes > 0) ? floor(log($bytes, $mod)) : 0;
        }

        return sprintf($format, $bytes / pow($mod, $power), $units[$power]);
    }
}
