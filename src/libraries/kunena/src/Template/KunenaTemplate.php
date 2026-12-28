<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Template
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Template;

\defined('_JEXEC') or die();

use Exception;
use FilesystemIterator;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Captcha\Captcha;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\Folder;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Folder\KunenaFolder;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaTopicIcons;
use KunenaScssPhp\ScssPhp\Compiler;
use KunenaScssPhp\ScssPhp\Exception\SassException;
use KunenaScssPhp\ScssPhp\OutputStyle;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SimpleXMLElement;
use StdClass;

/**
 * Kunena Template Class
 * Provides access to Kunena templates method handling
 *
 * @since   Kunena 6.0
 */
class KunenaTemplate
{
    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @var     null|string
     * @since   Kunena 6.0
     */
    public mixed $name = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $params = [];

    /**
     * @var     boolean|integer
     * @since   Kunena 6.0
     */
    public mixed $paramstime = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $topicIcons = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $categoryIcons = [];

    /**
     * @var     KunenaConfig
     * @since   Kunena 6.0
     */
    public mixed $config = null;

    /**
     * @var     SiteApplication
     * @since   Kunena 7.0
     */
    public mixed $app = null;

    /**
     * @var     Input
     * @since   Kunena 7.0
     */
    public mixed $input = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $pathTypes = [
        'emoticons'     => 'media/emoticons',
        'ranks'         => 'media/ranks',
        'icons'         => 'media/icons',
        'categoryIcons' => 'media/category_icons',
        'images'        => 'media/images',
        'js'            => 'media/js',
        'css'           => 'media/css',
    ];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $pathTypeDefaults = [
        'avatars'       => 'media/avatars',
        'emoticons'     => 'media/emoticons',
        'ranks'         => 'media/ranks',
        'icons'         => 'media/icons',
        'topicIcons'    => 'media/topic_icons',
        'categoryIcons' => 'media/category_icons',
        'images'        => 'media/images',
        'js'            => 'media/js',
        'css'           => 'media/css',
    ];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $pathTypeOld = [
        'avatars'    => 'images/avatars',
        'emoticons'  => 'images/emoticons',
        'ranks'      => 'images/ranks',
        'icons'      => 'images/icons',
        'topicIcons' => 'images/topicIcons',
        'images'     => 'images',
        'js'         => 'js',
        'css'        => 'css',
    ];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $default = ['aurelia'];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $paths = [];

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected bool $css_compile = true;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $filecache = [];

    /**
     * Cached XML documents keyed by file path and mtime.
     *
     * @var     array
     * @since   Kunena 7.1
     */
    protected static array $xmlFileCache = [];

    /**
     * Cache controller instance for persistent template cache.
     *
     * @var     mixed
     * @since   Kunena 7.1
     */
    protected static mixed $persistentTemplateCache = null;

    /**
     * Cached filesystem metadata keyed by original path.
     *
     * @var     array
     * @since   Kunena 7.1
     */
    protected static array $pathStatCache = [];

    /**
     * Cached file existence checks keyed by absolute file path.
     *
     * @var     array
     * @since   Kunena 7.1
     */
    protected static array $fileExistsCache = [];

    /**
     * Cached maximum SCSS mtime per source directory.
     *
     * @var     array
     * @since   Kunena 7.1
     */
    protected static array $scssDirectoryMtimeCache = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $smileyPath = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $rankPath = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $userClasses = [
        'kwho-',
        'admin'     => 'kwho-admin',
        'globalmod' => 'kwho-globalmoderator',
        'moderator' => 'kwho-moderator',
        'user'      => 'kwho-user',
        'guest'     => 'kwho-guest',
        'banned'    => 'kwho-banned',
        'blocked'   => 'kwho-blocked',
    ];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $stylesheets = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $style_variables = [];

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected mixed $compiled_style_variables = null;

    /**
     * @var     string  The error of the last SCSS source which did not compile.
     * @since   Kunena 8.0
     */
    protected string $scssError = '';

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $scripts = [];

    /**
     * @var     null|SimpleXMLElement
     * @since   Kunena 6.0
     */
    protected mixed $xml = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $map = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $hmvc = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $categoryIconset = '';

    /**
     * Constructor
     *
     * @access    protected
     *
     * @param   string|null  $name  name
     *
     * @throws  Exception
     * @since     Kunena 6.0
     */
    public function __construct($name = null)
    {
        $this->config = KunenaFactory::getConfig();
        $this->app    = KunenaFactory::getApplication();
        $this->input  = $this->app->getInput();

        if (!$name) {
            $name = $this->config->template;
        }

        $name = KunenaPath::clean($name);

        // Create template inheritance
        if (!\is_array($this->default)) {
            $this->default = (array) $this->default;
        }

        array_unshift($this->default, $name);
        $this->default[] = 'system';

        $this->default = array_unique($this->default);

        // Find configuration file.
        $xml_path = KPATH_SITE . "/template/{$name}/config/config.xml";

        if (!is_file($xml_path)) {
            // Configuration file was not found - legacy template support.
            $xml_path = KPATH_SITE . "/template/{$name}/config/template.xml";
        }

        $ini     = KPATH_SITE . "/template/{$name}/config/params.ini";
        $content = '';
        $format  = 'INI';

        if (is_readable($ini)) {
            $this->paramstime = filemtime($ini);
            $content          = file_get_contents($ini);

            // Workaround a bug in previous versions (file may contain JSON).

            if ($content && $content[0] == '{') {
                $format = 'JSON';
            }
        }

        $this->name = $name;

        $this->params = new Registry();
        $this->params->loadString($content, $format);

        // Load default values from configuration definition file.
        $this->xml = simplexml_load_string((string) file_get_contents($xml_path));

        if ($this->xml) {
            foreach ($this->xml->xpath('//field') as $node) {
                if (isset($node['name'], $node['default'])) {
                    $this->params->def($node['name'], (string) $node['default']);
                }
            }

            // Generate CSS variables for scss compiler.
            foreach ($this->params->toArray() as $key => $value) {
                if (substr($key, 0, 5) == 'style' && $value) {
                    $this->style_variables[$key] = $value;
                }
            }
        }

        // Set lookup paths.
        $this->pathTypes += $this->isHmvc() ? $this->pathTypeDefaults : $this->pathTypeOld;

        $view = $this->input->get('option');

        if ($view == 'com_kunena' && $this->app->isClient('site')) {
            // Set active class on menu item alias.
            if ($this->config->activeMenuItem) {
                // The selector as a JavaScript text (JSON, with the quotes and the tags as codes): it stood between single
                // quotes with only the double quote encoded, so a single quote in the setting ended the text and the rest ran
                // as script on every page of the forum.
                $id = json_encode((string) $this->config->activeMenuItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
                $this->addScriptDeclaration(
                    "
					document.addEventListener('DOMContentLoaded', () => {
						let activeMenuItem = null;
						try { activeMenuItem = document.querySelector(" . $id . "); } catch (e) { activeMenuItem = null; }
						if (activeMenuItem) {
							activeMenuItem.classList.add('active');
						}
					});
				"
                );
            } else {
                $Itemid = KunenaRoute::fixMissingItemID();
                $items  = KunenaFactory::getApplication()->getMenu('site')->getItems('link', 'index.php?Itemid=' . $Itemid);

                if ($items) {
                    $id = htmlspecialchars('.item-' . $items[0]->id, ENT_COMPAT, 'UTF-8');
                    $this->addScriptDeclaration(
                        "
						document.addEventListener('DOMContentLoaded', () => {
							let activeMenuItem = document.querySelector('" . $id . "');
							if (activeMenuItem) {
								activeMenuItem.classList.add('active');
							}
						});
					"
                    );
                }
            }
        }
    }

    /**
     * Get the name of the Joomla site template; console applications (cron tasks) have no getTemplate(), and the administrator gives its own
     * template (the test run of the task which sends the e-mails did not find the overrides of their layouts).
     *
     * @return  string
     *
     * @since   Kunena 7.1
     */
    protected function getSiteTemplateName(): string
    {
        if (method_exists($this->app, 'getTemplate') && $this->app->isClient('site')) {
            $template = $this->app->getTemplate();

            return \is_object($template) ? (string) $template->template : (string) $template;
        }

        try {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
            ->select($db->quoteName('template'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('home') . ' = ' . $db->quote('1'));

            return (string) $db->setQuery($query, 0, 1)->loadResult();
        } catch (Exception) {
            return '';
        }
    }

    /**
     * @param   string  $filename   filename
     * @param   string  $condition  condition
     *
     * @return  void
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function addIEStyleSheet(string $filename, $condition = 'IE'): void
    {
        $filename  = preg_replace('|^css/|u', '', $filename);
        $url       = $this->getFile($filename, true, $this->pathTypes['css'], 'media/kunena/css');
        $stylelink = "<!--[if {$condition}]>\n";
        $stylelink .= '<link rel="stylesheet" href="' . $url . '" />' . "\n";
        $stylelink .= "<![endif]-->\n";
        Factory::getApplication()->getDocument()->addCustomTag($stylelink);
    }

    /**
     * @param   string  $path  path
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function addPath(string $path): void
    {
        $this->paths[] = KunenaPath::clean("/$path");
    }

    /**
     * Wrapper to addScript
     *
     * @param   string  $filename  filename
     * @param   array   $options   options
     * @param   array   $attribs   attribs
     *
     * @return  mixed  false when the page is not HTML, else the result of HTMLHelper::_('script')
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function addScript(string $filename, $options = [], $attribs = [])
    {
        $format = $this->input->getCmd('format');

        if (!empty($format) && $format != 'html') {
            return false;
        }

        if (!preg_match('|https?://|', $filename)) {
            if (preg_match('/assets/', $filename)) {
                $filename = preg_replace('|^css/|u', '', $filename);
                $filename = preg_replace('/^assets\//', '', $filename);
                $filename = $this->getFile($filename, false, $this->pathTypes['js'], 'components/com_kunena/template/' . $this->name . '/assets');
            } else {
                $filename = $this->getFile($filename, false, $this->pathTypes['js'], $this->pathTypes['js']);
            }

            $filemin       = $filename;
            $filemin_path  = preg_replace('/\.js$/u', '-min.js', $filename);
            $minPathStat   = $this->getPathStatCached(JPATH_ROOT . "/$filemin_path");

            if (!JDEBUG && !$this->config->debug && !KunenaForum::isDev() && $minPathStat['exists']) {
                $filemin = preg_replace('/\.js$/u', '-min.js', $filename);
            }

            if ($this->getPathStatCached(JPATH_ROOT . "/$filemin")['exists']) {
                $filename = $filemin;
            }

            $filename = Uri::root(false) . $filename . $this->fileVersion($filename);
        }

        return HTMLHelper::_('script', $filename, $options, self::scriptAttributes((array) $attribs));
    }

    /**
     * The attributes of a script of the forum: deferred, unless it is async or a module (deferred already) or the caller chose. A
     * script in the head without them stops the rendering of the page until it is loaded and run; a deferred script runs when the
     * page is parsed, before DOMContentLoaded, in the order of the page: the scripts of the forum wait for DOMContentLoaded, and the
     * inline scripts of the page only set variables or wait for it too.
     *
     * @param   array  $attribs  The attributes which the caller gave.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public static function scriptAttributes(array $attribs): array
    {
        if (!\array_key_exists('defer', $attribs) && empty($attribs['async']) && ($attribs['type'] ?? '') !== 'module') {
            $attribs['defer'] = true;
        }

        return $attribs;
    }

    /**
     * Wrapper to addScript
     *
     * @param   string  $content  content
     * @param   string  $type     type
     *
     * @return Document|boolean
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function addScriptDeclaration(string $content, $type = 'text/javascript')
    {
        $format = $this->input->getCmd('format');

        if (!empty($format) && $format != 'html') {
            return false;
        }

        return Factory::getApplication()->getDocument()->addScriptDeclaration($content, $type);
    }

    /**
     * Add option for script
     *
     * @param   string  $key      Name in Storage
     * @param   mixed   $options  Scrip options as array or string
     * @param   bool    $merge    Whether merge with existing (true) or replace (false)
     *
     * @return Document|boolean
     *
     * @throws Exception
     * @since   Kunena 3.5
     */
    public function addScriptOptions(string $key, $options, $merge = true)
    {
        $format = $this->input->getCmd('format');

        if (!empty($format) && $format != 'html') {
            return false;
        }

        return Factory::getApplication()->getDocument()->addScriptOptions($key, $options, $merge);
    }

    /**
     * Set the Scss file into the document head
     *
     * @param   string  $filename  filename
     *
     * @return  mixed|void
     *
     * @throws Exception
     * @since   Kunena 5.1.3
     */
    public function addScssSheet(string $filename)
    {
        $format = $this->input->getCmd('format');

        if (!empty($format) && $format != 'html') {
            return;
        }

        $filename = $this->getFile($filename, false, '', "media/kunena/cache/{$this->name}/css");

        return HTMLHelper::_('stylesheet', $filename);
    }

    /**
     * @param   string  $style  style
     *
     * @return  string|void
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function addStyleDeclaration(string $style)
    {
        $format = $this->input->getCmd('format');

        if (!empty($format) && $format != 'html') {
            return false;
        }

        return Factory::getApplication()->getDocument()->addStyleDeclaration($style);
    }

    /**
     * @param   string  $filename  filename
     * @param   string  $group     group
     *
     * @return  mixed|void
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function addStyleSheet(string $filename, $group = 'forum')
    {
        $format = $this->input->getCmd('format');

        if (!empty($format) && $format != 'html') {
            return;
        }

        if (!preg_match('|https?://|', $filename) && !preg_match('|media/jui|', $filename)) {
            if (preg_match('/assets/', $filename)) {
                $filename = preg_replace('|^css/|u', '', $filename);
                $filename = preg_replace('/^assets\//', '', $filename);
                $filename = $this->getFile($filename, false, $this->pathTypes['css'], 'components/com_kunena/template/' . $this->name . '/assets');
            } elseif (preg_match('/kunena.css/', $filename) || preg_match('/kunena-custom.css/', $filename)) {
                $filename = preg_replace('|^css/|u', '', $filename);
                $filename = preg_replace('/^assets\//', '', $filename);
                $filename = $this->getFile($filename, false, $this->pathTypes['css'], 'media/kunena/cache/' . $this->name . '/css');
            } else {
                $filename = $this->getFile($filename, false, $this->pathTypes['css'], $this->pathTypes['css']);
            }

            $filemin      = $filename;
            $filemin_path = preg_replace('/\.css$/u', '-min.css', $filename);
            $fileminAbs   = JPATH_ROOT . "/$filemin_path";

            if (!JDEBUG && !$this->config->debug && !KunenaForum::isDev() && $this->isFileCached($fileminAbs)) {
                $filemin = preg_replace('/\.css$/u', '-min.css', $filename);
            }

            if ($this->isFileCached(JPATH_ROOT . "/$filemin")) {
                $filename = $filemin;
            }

            $filename = Uri::root(false) . $filename . $this->fileVersion($filename);
        }

        return HTMLHelper::_('stylesheet', $filename);
    }

    /**
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function borderless(): string
    {
        $borderless = $this->params->get('borderless');

        if ($borderless) {
            return '';
        }

        return ' table-bordered';
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function clearCache(): void
    {
        $path = JPATH_ROOT . "/media/kunena/cache/{$this->name}";

        if (is_dir($path)) {
            Folder::delete($path);
        }
    }

    /**
     * @param   string  $inputFile   input
     * @param   string  $outputFile  output
     *
     * @return  void
     *
     * @since   Kunena 6.0
     * @throws SassException
     * @throws Exception
     */
    public function compileScss(string $inputFile, string $outputFile): void
    {
        // Load the cache.
        $cacheDir = JPATH_SITE . '/cache/kunena';

        KunenaFolder::create($cacheDir);

        if (!is_file($inputFile)) {
            $inputFile = KPATH_SITE . '/template/' . $this->name . '/' . $inputFile;
        }

        $outputDir = KPATH_MEDIA . "/cache/{$this->name}/css";

        KunenaFolder::create($outputDir);

        $outputPath = $outputDir . "/" . $outputFile;

        if (!$this->shouldCompileScss($inputFile, $outputPath)) {
            return;
        }

        $scss = new Compiler();
        $scss->addImportPath(\dirname($inputFile));
        $scss->setOutputStyle(OutputStyle::COMPRESSED);
        $scssContent = file_get_contents($inputFile);

        // A source which does not compile (an error typed in the editor of the backend) keeps the style sheet compiled before, made
        // newer than the sources so that it is not compiled again at every page until the next change: the error went up to the
        // page, and every page of the forum was an error. The backend tells the error (getScssError()).
        try {
            $style = $scss->compileString($scssContent, $inputFile);
        } catch (SassException $e) {
            $this->scssError = $e->getMessage();

            if (is_file($outputPath)) {
                touch($outputPath);
                clearstatcache(true, $outputPath);
            }

            return;
        }

        file_put_contents($outputPath, $style->getCss());
    }

    /**
     * The error of the last SCSS source which did not compile, else an empty string.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public function getScssError(): string
    {
        return $this->scssError;
    }

    /**
     * Compile SCSS in case of the cache directory is not created or it's deleted
     *
     * @return  void
     *
     * @since   Kunena 6.1
     */
    public function createCacheDir()
    {
        // Compile CSS from SCSS files.
        $ktemplate = KunenaFactory::getTemplate();
        $ktemplate->compileScss("assets/scss/{$this->name}.scss", 'kunena.css');

        $filenamescss = JPATH_SITE . "/components/com_kunena/template/{$this->name}/assets/scss/custom.scss";

        if (file_exists($filenamescss) && 0 != fileSize($filenamescss)) {
            $this->compileScss('assets/scss/custom.scss', 'kunena-custom.css');
            $this->addStyleSheet('kunena-custom.css');
        }
    }

    /**
     * @param   mixed  $matches  matches
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function findUrl($matches): string
    {
        $file = trim($matches[1], ' \'"');

        if (preg_match('#^../#', $file)) {
            $file = $this->getFile(substr($file, 3), true, '', 'media/kunena');
        }

        return "url('{$file}')";
    }

    /**
     * The version of a file of the forum in its address (the time it was changed): a browser may keep the file as long as the server
     * lets it, and an update of Kunena or a new compiled style sheet has a new address. The addresses had no version, so a site
     * could not let the browsers keep them long (they would keep the files of the version before an update).
     *
     * @param   string  $filename  The file, from the root of the site.
     *
     * @return  string  "?" and the time, or nothing when the file is not there.
     *
     * @since   Kunena 8.0
     */
    protected function fileVersion(string $filename): string
    {
        $stat = $this->getPathStatCached(JPATH_ROOT . '/' . $filename);

        return $stat['exists'] && $stat['mtime'] ? '?' . $stat['mtime'] : '';
    }

    /**
     * Return the icon attributes from the XML file given
     *
     * @param   mixed   $src    src
     * @param   int     $id     Icon id
     * @param   string  $style  Icon style, e.g. src
     *
     * @return  StdClass
     *
     * @since   Kunena 6.0
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- public, called by the layouts of the templates and their overrides
    public function get_xml_icon($src, $id = 0, $style = 'src')
    {
        if (isset($src->icons)) {
            $icon = $src->xpath('/kunena-topicicons/icons/icon[@id=' . $id . ']');

            if (!$icon) {
                $icon = $src->xpath('/kunena-topicicons/icons/icon[@id=0]');
            }

            if ($icon) {
                return $this->getIconsAttributes($icon);
            }
        }

        // No icon file or no icon with this id: an empty icon.
        return $this->getEmptyIcon();
    }

    /**
     * @param   mixed   $src    src
     * @param   int     $id     id
     * @param   string  $style  style
     *
     * @return StdClass
     *
     * @since   Kunena 6.0
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- public, called by the layouts of the templates and their overrides
    public function get_xml_label($src, $id = 0, $style = 'src'): StdClass
    {
        if (isset($src->labels)) {
            $label = $src->xpath('/kunena-topiclabels/labels/label[@id=' . $id . ']');

            if (!$label) {
                $label = $src->xpath('/kunena-topiclabels/labels/label[@id=0]');
            }

            $attributes       = $label[0]->attributes();
            $label            = new StdClass();
            $label->id        = (int) $attributes->id;
            $label->svg       = (string) $attributes->svg;
            $label->fa        = (string) $attributes->fa;
            $label->src       = (string) $attributes->src;
            $label->name      = (string) $attributes->name;
            $label->new       = (string) $attributes->new;
            $label->labeltype = (string) $attributes->labeltype;

            return $label;
        }

        // The labels file is missing or broken (false): an empty label. Without the return, PHP stopped with "Return value must be
        // of type StdClass, none returned".
        return $this->getEmptyLabel();
    }

    /**
     * @param   mixed   $src    src
     * @param   int     $id     id
     * @param   string  $style  style
     *
     * @return StdClass
     *
     * @since      Kunena 5.0.0-Beta4
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- public, called by the layouts of the templates and their overrides
    public function get_xml_systemicon($src, $id = 0, $style = 'src'): StdClass
    {
        if (isset($src->icons)) {
            $icon = $src->xpath('/kunena-systemicons/icons/icon[@id=' . $id . ']');

            if (!$icon) {
                $icon = $src->xpath('/kunena-systemicons/icons/icon[@id=0]');
            }

            if ($icon) {
                return $this->getIconsAttributesSystem($icon);
            }
        }

        // No icon file or no icon with this id: an empty icon.
        return $this->getEmptyIcon();
    }

    /**
     * @param   string  $filename  filename
     * @param   bool    $url       url
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getAvatarPath($filename = '', $url = false): string
    {
        return $this->getFile($filename, $url, $this->pathTypes['avatars'], 'media/kunena/avatars');
    }

    /**
     * @param   string       $link   link
     * @param   string       $name   name
     * @param   string       $scope  scope
     * @param   string       $type   type
     * @param   string|null  $id     id
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getButton(string $link, string $name, string $scope, string $type, $id = null): string
    {
        $types = ['communication' => 'comm', 'user' => 'user', 'moderation' => 'mod'];
        $names = [
            'unsubscribe' => 'subscribe',
            'unfavorite'  => 'favorite',
            'unsticky'    => 'sticky',
            'unlock'      => 'lock',
            'create'      => 'newtopic',
            'quickReply'  => 'reply',
            'quote'       => 'kquote',
            'edit'        => 'kedit',
        ];

        $text  = Text::_("COM_KUNENA_BUTTON_{$scope}_{$name}");
        $title = Text::_("COM_KUNENA_BUTTON_{$scope}_{$name}_LONG");

        if ($title == "COM_KUNENA_BUTTON_{$scope}_{$name}_LONG") {
            $title = '';
        }

        if ($id) {
            $id = 'id="' . $id . '"';
        }

        if (isset($types[$type])) {
            $type = $types[$type];
        }

        if ($name == 'quickReply') {
            $type .= ' kqreply';
        }

        if (isset($names[$name])) {
            $name = $names[$name];
        }

        return <<<HTML
					<a {$id} class="kicon-button kbutton{$type} btn-left" href="{$link}" rel="nofollow" data-bs-toggle="tooltip" title="{$title}">
						<span class="{$name}"><span>{$text}</span></span>
					</a>
HTML;
    }

    /**
     * @param   string  $filename  filename
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCachePath($filename = ''): string
    {
        if ($filename) {
            $filename = '/' . $filename;
        }

        if (JDEBUG || $this->config->debug) {
            $filename = "media/kunena/cache/{$this->name}/debug{$filename}";
        } else {
            $filename = "media/kunena/cache/{$this->name}{$filename}";
        }

        return $filename;
    }

    /**
     * Function to get the Global Configured Captcha
     *
     * @return string
     *
     * @throws Exception
     * @since   Kunena 6.3
     */
    public function getCaptcha(): string
    {
        $app    = Factory::getApplication();
        $plugin = $app->get('captcha', '0');
        $result = '';

        if ($plugin === 0 || $plugin === '0' || $plugin === '' || $plugin === null || !PluginHelper::isEnabled('captcha', $plugin)) {
            return $result;
        }

        try {
            // Get an instance of the captcha class that we are using
            $id      = 'kunena_captcha';
            $captcha = Captcha::getInstance((string) $plugin, ['namespace' => $id]);

            // display() initialises the captcha itself (Captcha::initialise() is deprecated, without replacement).
            $result = (string) $captcha->display('captcha', $id, 'required');
        } catch (RuntimeException $e) {
            $result = '';
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');
        }

        return $result;
    }

    /**
     * @param   KunenaCategory  $category  category
     *
     * @return  string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getCategoryIcon(KunenaCategory $category): string
    {
        if ($this->config->categoryIcons) {
            $icon    = $category->icon_id;
            $iconurl = $this->getCategoryIconIndexPath($icon, true);
        } else {
            $icon    = 'folder';
            $iconurl = $this->getCategoryIconPath("system/{$icon}.png", true);
        }

        return '<img loading=lazy src="' . $iconurl . '" alt="emo" />';
    }

    /**
     * @param   mixed  $index  index
     * @param   bool   $url    url
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCategoryIconIndexPath($index, $url = false): string
    {
        if (empty($this->categoryIcons)) {
            $this->getCategoryIcons();
        }

        if (empty($this->categoryIcons[$index]->published)) {
            $index = 0;
        }

        $icon = $this->categoryIcons[$index];

        return $this->getCategoryIconPath($icon->filename, $url);
    }

    /**
     * @param   string  $filename         filename
     * @param   bool    $url              url
     * @param   mixed   $categoryIconset  category
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCategoryIconPath($filename = '', $url = true, $categoryIconset = 'default'): string
    {
        $set = '';

        if (!$this->isHmvc()) {
            $categoryIconset = 'default';
        }

        return $this->getFile($filename, $url, $this->pathTypes['categoryIcons'] . $set, 'media/kunena/category_icons/' . $categoryIconset);
    }

    /**
     * @param   bool  $all      all
     * @param   int   $checked  checked
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCategoryIcons($all = false, $checked = 0)
    {
        if (empty($this->categoryIcons)) {
            $xmlfile = $this->getCategoryIconPath('categoryIcons.xml', false);

            if (is_file($xmlfile)) {
                $cacheId = $this->getTemplateCacheId('categoryicons', $xmlfile);
                $cached  = $this->getPersistentTemplateCache()->get($cacheId);

                if (
                    \is_array($cached)
                    && isset($cached[0])
                ) {
                    $this->categoryIcons = $cached;
                } else {
                    $xml = $this->loadXmlFileCached($xmlfile);

                    if ($xml && isset($xml->icons)) {
                        foreach ($xml->icons as $icons) {
                            $type   = (string) $icons->attributes()->type;
                            $width  = (int) $icons->attributes()->width;
                            $height = (int) $icons->attributes()->height;

                            foreach ($icons->icon as $icon) {
                                $attributes = $icon->attributes();
                                $icon       = new StdClass();
                                $icon->id   = (int) $attributes->id;
                                $icon->type = (string) $attributes->type ? (string) $attributes->type : $type;
                                $icon->name = (string) $attributes->name;

                                if ($icon->type != 'user') {
                                    $icon->id = $icon->type . '_' . $icon->name;
                                }

                                $icon->published                = (int) $attributes->published;
                                $icon->title                    = (string) $attributes->title;
                                $icon->filename                 = (string) $attributes->src;
                                $icon->width                    = (int) $attributes->width ? (int) $attributes->width : $width;
                                $icon->height                   = (int) $attributes->height ? (int) $attributes->height : $height;
                                $this->categoryIcons[$icon->id] = $icon;
                            }
                        }
                    }
                }
            }

            // Make sure that default icon exists (use user/default.png in current template)
            if (!isset($this->categoryIcons[0])) {
                $icon                   = new StdClass();
                $icon->id               = 0;
                $icon->type             = 'user';
                $icon->name             = 'default';
                $icon->published        = 0;
                $icon->title            = 'Default';
                $icon->filename         = 'default.png';
                $icon->width            = 48;
                $icon->height           = 48;
                $icon->relpath          = $this->getCategoryIconPath("user/{$icon->filename}", false);
                $this->categoryIcons[0] = $icon;
            }

            if (isset($cacheId) && !empty($this->categoryIcons)) {
                $this->getPersistentTemplateCache()->store($this->categoryIcons, $cacheId);
            }
        }

        if ($all) {
            $icons = $this->categoryIcons;
        } else {
            $icons = [];

            foreach ($this->categoryIcons as $icon) {
                if ($icon->published && is_numeric($icon->id)) {
                    $icons[$icon->id]          = clone $icon;
                    $icons[$icon->id]->checked = ($checked == $icon->id);
                }
            }
        }

        return $icons;
    }

    /**
     * @param   string  $class      class
     * @param   string  $class_sfx  class_sfx
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getClass(string $class, $class_sfx = ''): string
    {
        return $class . ($class_sfx ? " {$class}.{$class_sfx}" : '');
    }

    /**
     * getconfigxml
     *
     * @return  array|false|string|string[]|null
     *
     * @since   Kunena 6.0
     */
    public function getConfigXml()
    {
        // Find configuration file.
        $xml_path = KPATH_SITE . "/template/{$this->name}/config/config.xml";

        if (!is_file($xml_path)) {
            return false;
        }

        $xml = file_get_contents($xml_path);

        if (!strstr($xml, '<config>')) {
            // Update old template files to new format.
            $xml = preg_replace(
                ['|<params|', '|</params>|', '|<param\s+|', '|</param>|'],
                ['<config', '</config>', '<field ', '</field>'],
                $xml
            );
        }

        return $xml;
    }

    /**
     * A label without any data, returned when the labels cannot be read or are off
     *
     * @return StdClass
     * @since Kunena 8.0
     */
    private function getEmptyLabel(): StdClass
    {
        $label            = $this->getEmptyIcon();
        $label->labeltype = '';

        return $label;
    }

    /**
     * An icon without any data, returned when the icon definition cannot be found
     *
     * @return StdClass
     * @since Kunena 8.0
     */
    private function getEmptyIcon()
    {
        $icon       = new StdClass();
        $icon->id   = 0;
        $icon->name = '';
        $icon->svg  = '';
        $icon->fa   = '';
        $icon->src  = '';
        $icon->new  = '';

        return $icon;
    }

    /**
     * @param   string       $file      file
     * @param   bool         $url       url
     * @param   string       $basepath  basepath
     * @param   string|null  $default   default
     * @param   string|null  $ignore    ignore
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getFile(string $file, $url = false, $basepath = '', $default = null, $ignore = null): string
    {
        if ($basepath) {
            $basepath = '/' . $basepath;
        }

        $filepath = "{$basepath}/{$file}";

        if (!isset($this->filecache[$filepath])) {
            $this->filecache[$filepath] = $default ? "{$default}/{$file}" : KPATH_COMPONENT_RELATIVE . "/template/{$this->name}/{$file}";

            foreach ($this->default as $template) {
                if ($template == $ignore) {
                    continue;
                }

                $path = "template/{$template}{$basepath}";

                if ($this->getPathStatCached(KPATH_SITE . "/{$path}/{$file}")['exists']) {
                    $this->filecache[$filepath] = KPATH_COMPONENT_RELATIVE . "/{$path}/{$file}";
                    break;
                }
            }
        }

        return ($url ? Uri::root(true) . '/' : '') . $this->filecache[$filepath];
    }

    /**
     * @param   string  $name   name
     * @param   string  $title  title
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getIcon(string $name, $title = ''): string
    {
        return '<span class="kicon ' . $name . '" data-bs-toggle="tooltip" title="' . $title . '"></span>';
    }

    /**
     * Retrieve icons attributes
     *
     * @param   SimpleXMLElement[]  $icon  The icon elements of the XML file.
     *
     * @return  StdClass
     *
     * @since   Kunena 5.2
     */
    private function getIconsAttributes($icon)
    {
        $attributes = $icon[0]->attributes();
        $icon       = new StdClass();
        $icon->id   = (int) $attributes->id;
        $icon->name = (string) $attributes->name;
        $icon->svg  = (string) $attributes->svg;
        $icon->fa   = (string) $attributes->fa;
        $icon->src  = (string) $attributes->src;
        $icon->new  = (string) $attributes->new;

        return $icon;
    }

    /**
     * Retrieve icons attributes
     *
     * @param   SimpleXMLElement[]  $icon  The icon elements of the XML file.
     *
     * @return  StdClass
     *
     * @since   Kunena 6.0
     */
    private function getIconsAttributesSystem($icon)
    {
        $attributes = $icon[0]->attributes();
        $icon       = new StdClass();
        $icon->id   = (int) $attributes->id;
        $icon->name = (string) $attributes->name;
        $icon->svg  = (string) $attributes->svg;
        $icon->fa   = (string) $attributes->fa;
        $icon->src  = (string) $attributes->src;
        $icon->new  = (string) $attributes->new;

        return $icon;
    }

    /**
     * @param   string  $image  image
     * @param   string  $alt    alt
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getImage(string $image, $alt = ''): string
    {
        return '<img loading=lazy src="' . $this->getImagePath($image) . '" alt="' . $alt . '" />';
    }

    /**
     * @param   string  $filename  filename
     * @param   bool    $url       url
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getImagePath($filename = '', $url = true): string
    {
        return $this->getFile($filename, $url, $this->pathTypes['images'], 'media/kunena/images');
    }

    /**
     * The heading of a page which has no heading of its own (the index of the forum, in a heading h1): the page heading of the active menu
     * item, else the title of that menu item, else the name of the board.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function pageHeading(): string
    {
        $menuItem = Factory::getApplication()->getMenu()->getActive();

        return self::headingFrom(
            $menuItem ? (string) $menuItem->getParams()->get('page_heading', '') : '',
            $menuItem ? (string) $menuItem->title : '',
            (string) KunenaFactory::getConfig()->boardTitle
        );
    }

    /**
     * The first text which is not empty: the page heading of the menu item, its title, the name of the board.
     *
     * @param   string  $pageHeading  The page heading of the menu item.
     * @param   string  $menuTitle    The title of the menu item.
     * @param   string  $boardTitle   The name of the board.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function headingFrom(string $pageHeading, string $menuTitle, string $boardTitle): string
    {
        foreach ([$pageHeading, $menuTitle, $boardTitle] as $text) {
            if (trim($text) !== '') {
                return trim($text);
            }
        }

        return '';
    }

    /**
     * Returns the global KunenaTemplate object, only creating it if it doesn't already exist.
     *
     * @access  public
     *
     * @param   int  $name  Template name or null for default/selected template in your configuration
     *
     * @return  KunenaTemplate    The template object.
     *
     * @throws  Exception
     * @since   Kunena 1.6
     */
    public static function getInstance($name = null)
    {
        $app   = Factory::getApplication();
        $input = $app->getInput();

        if (!$name) {
            $name = $input->cookie->getString('kunena_template', KunenaFactory::getConfig()->template);
        }

        // The name of a folder of the templates, never a path (../ leads out of the folder, and its template.php is loaded).
        if (!\is_string($name) || preg_match('/^[\w\-]+$/', $name) !== 1) {
            $name = KunenaFactory::getConfig()->template;
        }

        $name = KunenaPath::clean($name);

        if (empty(self::$_instances[$name])) {
            // Find overridden template class (use $templatename to avoid creating new objects if the template doesn't exist)
            $templatename = $name;
            $classname    = "KunenaTemplate{$templatename}";

            if (
                !is_file(KPATH_SITE . "/template/{$templatename}/config/template.xml")
                && !is_file(KPATH_SITE . "/template/{$templatename}/config/config.xml")
            ) {
                // If template xml doesn't exist, raise warning and use agora instead
                $templatename = 'agora';
                $classname    = "KunenaTemplate{$templatename}";

                if (is_dir(KPATH_SITE . "/template/{$templatename}")) {
                    KunenaError::warning(Text::sprintf('COM_KUNENA_LIB_TEMPLATE_NOTICE_INCOMPATIBLE', $name, $templatename));
                }
            }

            if ((!class_exists($classname) && $app->isClient('site')) || $app->isClient('cli')) {
                $file = KPATH_SITE . "/template/{$templatename}/template.php";

                if (!is_file($file)) {
                    $classname = "KunenaTemplateAurelia";
                    $file      = KPATH_SITE . "/template/aurelia/template.php";
                }

                if (is_file($file)) {
                    require_once $file;
                }
            }

            if (class_exists($classname)) {
                self::$_instances[$name] = new $classname($templatename);
            } else {
                self::$_instances[$name] = new KunenaTemplate($templatename);
            }
        }

        return self::$_instances[$name];
    }

    /**
     * Compute and cache latest SCSS source mtime for a directory.
     *
     * @param   string  $inputDir  SCSS source directory.
     *
     * @return  int
     *
     * @since   Kunena 7.1
     */
    protected function getMaxScssMtimeCached(string $inputDir): int
    {
        if (isset(self::$scssDirectoryMtimeCache[$inputDir])) {
            return self::$scssDirectoryMtimeCache[$inputDir];
        }

        $maxMtime = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($inputDir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isFile() && strtolower($fileInfo->getExtension()) === 'scss') {
                $maxMtime = max($maxMtime, $fileInfo->getMTime());
            }
        }

        self::$scssDirectoryMtimeCache[$inputDir] = $maxMtime;

        return $maxMtime;
    }

    /**
     * @param   object  $item  item
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getPaginationItemActive(object $item): string
    {
        return '<a data-bs-toggle="tooltip" title="' . $item->text . '" href="' . $item->link . '" class="pagenav">' . $item->text . '</a>';
    }

    /**
     * @param   object  $item  item
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getPaginationItemInactive(object $item): string
    {
        return '<span class="pagenav">' . $item->text . '</span>';
    }

    /**
     * @param   mixed  $list  list
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getPaginationListFooter($list): string
    {
        $html = '<div class="list-footer">';
        $html .= '<div class="limit">' . Text::_('COM_KUNENA_LIB_HTML_DISPLAY_NUM') . ' ' . $list['limitfield'] . '</div>';
        $html .= $list['pageslinks'];
        $html .= '<div class="counter">' . $list['pagescounter'] . '</div>';
        $html .= '<input type="hidden" name="' . $list['prefix'] . 'limitstart" value="' . $list['limitstart'] . '" />';
        $html .= '</div>';

        return $html;
    }

    /**
     * @param   mixed  $list  list
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getPaginationListRender($list): string
    {
        $html = '<ul class="kpagination">';
        $html .= '<li class="page">' . Text::_('COM_KUNENA_PAGE') . '</li>';
        $last = 0;

        foreach ($list['pages'] as $i => $page) {
            if ($last + 1 != $i) {
                $html .= '<li>...</li>';
            }

            $html .= '<li>' . $page['data'] . '</li>';
            $last = $i;
        }

        $html .= '</ul>';

        return $html;
    }

    /**
     * Return cached path metadata to avoid repeated realpath/filemtime calls.
     *
     * @param   string  $path  File path.
     *
     * @return  array{exists: bool, cacheKey: string, mtime: int}
     *
     * @since   Kunena 7.1
     */
    protected function getPathStatCached(string $path): array
    {
        if (isset(self::$pathStatCache[$path])) {
            return self::$pathStatCache[$path];
        }

        $resolved = realpath($path);
        $cacheKey = $resolved ?: $path;
        $exists   = $resolved !== false || is_file($path);
        $mtime    = 0;

        if ($exists) {
            $mtime = (int) filemtime($cacheKey);
        }

        self::$pathStatCache[$path] = [
            'exists'   => $exists,
            'cacheKey' => $cacheKey,
            'mtime'    => $mtime,
        ];

        return self::$pathStatCache[$path];
    }

    /**
     * Return a persistent cache controller for template metadata.
     *
     * @return  mixed
     *
     * @since   Kunena 7.1
     */
    protected function getPersistentTemplateCache()
    {
        if (self::$persistentTemplateCache) {
            return self::$persistentTemplateCache;
        }

        $options = [
            'defaultgroup' => 'com_kunena_template',
            'caching'      => true,
            'lifetime'     => 86400,
        ];

        self::$persistentTemplateCache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', $options);

        return self::$persistentTemplateCache;
    }

    /**
     * @param   string  $filename  filename
     * @param   bool    $url       url
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getRankPath($filename = '', $url = false): string
    {
        return $this->getFile($filename, $url, $this->pathTypes['ranks'], 'media/kunena/ranks');
    }

    /**
     * @param   string  $filename  filename
     * @param   bool    $url       url
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getSmileyPath($filename = '', $url = false): string
    {
        return $this->getFile($filename, $url, $this->pathTypes['emoticons'], 'media/kunena/emoticons');
    }

    /**
     * @param   string  $name     name
     * @param   string  $default  default
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getStyleVariable(string $name, $default = ''): string
    {
        return isset($this->style_variables[$name]) ? $this->style_variables[$name] : $default;
    }

    /**
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getStyleVariables(): array
    {
        return $this->style_variables;
    }

    /**
     * Build a cache key that is automatically invalidated when XML files change.
     *
     * @param   string  $prefix   Cache domain prefix.
     * @param   string  $xmlfile  XML source file.
     *
     * @return  string
     *
     * @since   Kunena 7.1
     */
    protected function getTemplateCacheId(string $prefix, string $xmlfile): string
    {
        $stat     = $this->getPathStatCached($xmlfile);
        $cacheKey = $stat['cacheKey'];
        $mtime    = $stat['mtime'];

        return $prefix . '.' . md5($cacheKey . '|' . $mtime . '|v2');
    }

    /**
     * @return  SimpleXMLElement
     *
     * @since   Kunena 6.0
     */
    public function getTemplateDetails(): SimpleXMLElement
    {
        return simplexml_load_string((string) file_get_contents(KPATH_SITE . "/template/{$this->name}/config/template.xml"));
    }

    /**
     * @param   string  $path      path
     * @param   bool    $fullpath  fullpath
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTemplatePaths($path = '', $fullpath = false): array
    {
        if ($path) {
            $path = KunenaPath::clean("/$path");
        }

        // From the weakest to the strongest (the callers put the last one first). Each Kunena template of the chain (system, ...,
        // the template of the forum), then its override in the Joomla template (html/com_kunena/<Kunena template>/...: an override
        // for one Kunena template, which the templates built on it get too), and last the override for all the Kunena templates
        // (html/com_kunena/...), which stays the strongest as before.
        $array     = [];
        $overrides = ($fullpath ? JPATH_ROOT : JPATH_SITE) . "/templates/{$this->getSiteTemplateName()}/html/com_kunena";

        foreach (array_reverse($this->default) as $template) {
            $array[] = ($fullpath ? KPATH_SITE : KPATH_COMPONENT_RELATIVE) . "/template/" . $template . $path;
            $array[] = $overrides . '/' . $template . $path;
        }

        $array[] = $overrides . $path;

        foreach (array_reverse($this->paths) as $template) {
            $array[] = ($fullpath ? JPATH_SITE : '') . $template . $path;
        }

        return $array;
    }

    /**
     * @param   KunenaTopic  $topic  topic
     *
     * @return  string
     *
     * @throws Exception
     * @since    Kunena 6.0
     *
     * @internal param string $categoryIconset
     */
    public function getTopicIcon(KunenaTopic $topic): string
    {
        $topicicontype   = $this->params->get('topicicontype');
        // The name of one folder of the sets ("/default" of the old versions is "default"): a part of paths and of addresses.
        $categoryIconset = KunenaTopicIcons::setName((string) $topic->getCategory()->iconset);

        if ($this->config->topicIcons) {
            $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons/' . $categoryIconset . '/topicicons.xml';

            if (!$this->getPathStatCached($xmlfile)['exists']) {
                // The images too: they were still searched in the folder of the set, which is deleted.
                $categoryIconset = 'default';
                $xmlfile         = JPATH_ROOT . '/media/kunena/topic_icons/default/topicicons.xml';
            }

            $xml  = $this->loadXmlFileCached($xmlfile);
            $icon = $this->get_xml_icon($xml, $this->getUserTopicIconId($topic), $topicicontype);

            if ($topicicontype == 'svg') {
                if ($categoryIconset != 'default') {
                    return KunenaSvgIcons::loadsvg($icon->svg, 'usertopicIcons', $categoryIconset);
                }

                return KunenaSvgIcons::loadsvg($icon->svg, 'usertopicIcons');
            } elseif ($topicicontype == 'fa') {
                return '<i class="fa fa-' . $icon->fa . ' fa-2x"></i>';
            } elseif ($topicicontype == 'image') {
                return '<img loading=lazy src="' . htmlspecialchars(Uri::root() . 'media/kunena/topic_icons/' . $categoryIconset . '/' . $icon->src, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars((string) $icon->fa, ENT_QUOTES, 'UTF-8') . '" />';
            }
            $iconurl = $this->getTopicIconPath("{$categoryIconset}/{$icon->src}", true);

            return '<img loading=lazy src="' . htmlspecialchars((string) $iconurl, ENT_QUOTES, 'UTF-8') . '" alt="Topic-icon" />';
        }
        $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons/' . $categoryIconset . '/systemicons.xml';

        if (!$this->getPathStatCached($xmlfile)['exists']) {
            $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons/default/systemicons.xml';
        }

        $iconid = $this->getSystemTopicIconId($topic);

        $xml  = $this->loadXmlFileCached($xmlfile);
        $icon = $this->get_xml_systemicon($xml, $iconid, $topicicontype);

        if ($topicicontype == 'svg') {
            return KunenaSvgIcons::loadsvg($icon->svg, 'systemtopicIcons', $categoryIconset);
        } elseif ($topicicontype == 'fa') {
            return '<i class="fa fa-' . $icon->fa . ' fa-2x"></i>';
        }
        $file = JPATH_ROOT . '/media/kunena/topic_icons/' . $categoryIconset . '/system/normal.png';

        if (!$this->getPathStatCached($file)['exists']) {
            $categoryIconset = 'default';
        }

        if (!empty($topic->unread)) {
            $icon->src = $icon->new;
        }

        if (empty($icon->name)) {
            $icon->name = "";
        }

        $iconurl = $this->getTopicIconPath("{$categoryIconset}/system/{$icon->src}", true);

        return '<img loading=lazy src="' . $iconurl . '" alt="' . $icon->name . '" />';
    }

    /**
     * Get the id of the icon of a topic with selectable topic icons (topicicons.xml): moved over deleted over sticky and
     * locked, locked, sticky and the icon chosen for the topic. The topic itself is not changed.
     *
     * @param   KunenaTopic  $topic  topic
     *
     * @return  int
     *
     * @since   Kunena 8.0
     */
    protected function getUserTopicIconId(KunenaTopic $topic): int
    {
        if ($topic->moved_id > 0) {
            return 500;
        }

        if ($topic->hold == 2 || $topic->hold == 3) {
            return 501;
        }

        if ($topic->ordering && $topic->locked) {
            return 503;
        }

        if ($topic->locked) {
            return 505;
        }

        if ($topic->ordering) {
            return 504;
        }

        return (int) $topic->icon_id;
    }

    /**
     * Get the id of the system icon of a topic (systemicons.xml): deleted over moved (a shadow topic) over unapproved over
     * sticky and locked, locked, sticky, unanswered and normal.
     *
     * @param   KunenaTopic  $topic  topic
     *
     * @return  int
     *
     * @since   Kunena 8.0
     */
    protected function getSystemTopicIconId(KunenaTopic $topic): int
    {
        if ($topic->hold == 2 || $topic->hold == 3) {
            return 2;
        }

        if ($topic->moved_id) {
            return 5;
        }

        if ($topic->hold == 1) {
            return 1;
        }

        if ($topic->ordering && $topic->locked) {
            return 7;
        }

        if ($topic->locked) {
            return 4;
        }

        if ($topic->ordering) {
            return 3;
        }

        if ($topic->posts < 2) {
            return 6;
        }

        return 0;
    }

    /**
     * @param   mixed  $index  index
     * @param   bool   $url    url
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTopicIconIndexPath($index, $url = false): string
    {
        if (empty($this->topicIcons)) {
            $this->getTopicIcons(false, 0);
        }

        if (empty($this->topicIcons[$index]->published)) {
            $index = 0;
        }

        $icon = $this->topicIcons[$index];

        return $this->getTopicIconPath($icon->filename, $url);
    }

    /**
     * @param   string  $filename  filename
     * @param   bool    $url       url
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTopicIconPath($filename = '', $url = true): string
    {
        $categoryIconset       = 'images/topic_icons';
        $defaultIconPathExists = $this->getPathStatCached($categoryIconset)['exists'];

        if ($this->config->topicIcons) {
            if (!$defaultIconPathExists) {
                $categoryIconset = 'media/kunena/topic_icons' . $this->categoryIconset;
            }
        } else {
            if (!$defaultIconPathExists) {
                $categoryIconset = 'media/kunena/topic_icons';
            }
        }

        return $this->getFile($filename, $url, $this->pathTypes['topicIcons'], $categoryIconset);
    }

    /**
     * The image of an icon in its set. Not getTopicIconPath(): without the option "Topic icons" that leaves out the folder of the set, and the
     * list of the icons is kept for weeks, also after the option is on again.
     *
     * @param   string  $filename  The image, in the folder of the set.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    protected function getTopicIconOfSetPath(string $filename): string
    {
        $folder = $this->getPathStatCached('images/topic_icons')['exists'] ? 'images/topic_icons' : 'media/kunena/topic_icons' . $this->categoryIconset;

        return $this->getFile($filename, false, $this->pathTypes['topicIcons'], $folder);
    }

    /**
     * @param   bool  $all      all
     * @param   int   $checked  checked
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTopicIcons($all = false, $checked = 0)
    {
        $categoryIconset = $this->categoryIconset;

        if (empty($this->topicIcons)) {
            $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons' . $categoryIconset . '/topicicons.xml';

            if (is_file($xmlfile)) {
                $cacheId = $this->getTemplateCacheId('topicicons.paths', $xmlfile);
                $cached  = $this->getPersistentTemplateCache()->get($cacheId);

                if (
                    \is_array($cached)
                    && isset($cached[0])
                ) {
                    $this->topicIcons = $cached;
                } else {
                    $xml = $this->loadXmlFileCached($xmlfile);

                    if ($xml && isset($xml->icons)) {
                        foreach ($xml->icons as $icons) {
                            $type   = (string) $icons->attributes()->type;
                            $width  = (int) $icons->attributes()->width;
                            $height = (int) $icons->attributes()->height;

                            foreach ($icons->icon as $icon) {
                                $attributes = $icon->attributes();
                                $icon       = new StdClass();
                                $icon->id   = (int) $attributes->id;
                                $icon->type = (string) $attributes->type ? (string) $attributes->type : $type;
                                $icon->name = (string) $attributes->name;

                                if ($icon->type != 'user') {
                                    $icon->id = $icon->type . '_' . $icon->name;
                                }

                                $icon->published             = (int) $attributes->published;
                                $icon->title                 = (string) $attributes->title;
                                $icon->svg                   = (string) $attributes->svg;
                                $icon->fa                    = (string) $attributes->fa;
                                $icon->filename              = (string) $attributes->src;
                                $icon->width                 = (int) $attributes->width ? (int) $attributes->width : $width;
                                $icon->height                = (int) $attributes->height ? (int) $attributes->height : $height;
                                $icon->relpath               = $this->getTopicIconOfSetPath($icon->filename);
                                $this->topicIcons[$icon->id] = $icon;
                            }
                        }
                    }
                }
            }

            // Make sure that default icon exists (use user/default.png in current template)
            if (!isset($this->topicIcons[0])) {
                $icon                = new StdClass();
                $icon->id            = 0;
                $icon->type          = 'user';
                $icon->name          = 'default';
                $icon->published     = 0;
                $icon->title         = 'Default';
                $icon->filename      = 'default.png';
                $icon->width         = 48;
                $icon->height        = 48;
                $icon->relpath       = $this->getTopicIconOfSetPath("user/{$icon->filename}");
                $this->topicIcons[0] = $icon;
            }

            if (isset($cacheId) && !empty($this->topicIcons)) {
                $this->getPersistentTemplateCache()->store($this->topicIcons, $cacheId);
            }
        }

        if ($all) {
            $icons = $this->topicIcons;
        } else {
            $icons = [];

            foreach ($this->topicIcons as $icon) {
                if ($icon->published && is_numeric($icon->id)) {
                    $icons[$icon->id]          = clone $icon;
                    $icons[$icon->id]->checked = ($checked == $icon->id);
                }
            }
        }

        return $icons;
    }

    /**
     * @param   mixed  $topic  topic
     *
     * @return StdClass
     *
     * @since   Kunena 6.0
     */
    public function getTopicLabel($topic): StdClass
    {
        $topicicontype = $this->params->get('topicicontype');
        $topiclabels   = $this->params->get('labels');

        if ($topiclabels != 0) {
            $xmlfile = JPATH_ROOT . '/components/com_kunena/template/' . $this->name . '/config/labels.xml';

            if (!file_exists($xmlfile)) {
                $xmlfile = JPATH_ROOT . '/media/kunena/labels/labels.xml';
            }

            $id = $this->getTopicLabelId($topic, $topiclabels);

            $cacheId = $this->getTemplateCacheId('labels', $xmlfile);
            $labels  = $this->getPersistentTemplateCache()->get($cacheId);

            if (!\is_array($labels) || empty($labels)) {
                $labels = [];
                $xml    = $this->loadXmlFileCached($xmlfile);

                if ($xml && isset($xml->labels)) {
                    foreach ($xml->labels->label as $labelNode) {
                        $attributes         = $labelNode->attributes();
                        $label              = new StdClass();
                        $label->id          = (int) $attributes->id;
                        $label->svg         = (string) $attributes->svg;
                        $label->fa          = (string) $attributes->fa;
                        $label->src         = (string) $attributes->src;
                        $label->name        = (string) $attributes->name;
                        $label->new         = (string) $attributes->new;
                        $label->labeltype   = (string) $attributes->labeltype;
                        $labels[$label->id] = $label;
                    }
                }

                if (!empty($labels)) {
                    $this->getPersistentTemplateCache()->store($labels, $cacheId);
                }
            }

            if (!isset($labels[$id])) {
                $id = 0;
            }

            if (isset($labels[$id])) {
                return $labels[$id];
            }

            $xml = $this->loadXmlFileCached($xmlfile);

            return $this->get_xml_label($xml, $id, $topicicontype);
        }

        // The labels are off (the layouts do not ask then): an empty label.
        return $this->getEmptyLabel();
    }

    /**
     * Get the id of the label of a topic (labels.xml): the icon (labels = 1) or the label (labels = 2) chosen for the topic,
     * or the sticky label when a sticky topic has none.
     *
     * @param   mixed  $topic        topic
     * @param   mixed  $topiclabels  the labels param of the template
     *
     * @return  int
     *
     * @since   Kunena 8.0
     */
    protected function getTopicLabelId($topic, $topiclabels): int
    {
        $id = $topiclabels == 1 ? (int) $topic->icon_id : (int) $topic->label_id;

        if ($topic->ordering && $id === 0) {
            return 11;
        }

        return $id;
    }

    /**
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getUserClasses(): array
    {
        return $this->userClasses;
    }

    /**
     * The published topic icons (the statuses of a topic) of the icon set which is in use, also when no category has chosen
     * the icon set yet (the default one).
     *
     * @return  array  The icons, by id.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getUserTopicIcons(): array
    {
        if ($this->categoryIconset === '') {
            $this->categoryIconset = '/default';
            $this->topicIcons      = [];
        }

        return $this->getTopicIcons(false);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function initialize(): void
    {
        $this->loadLanguage();

        // What the buttons and links of the layouts do, by their attributes (data-kunena-confirm, data-kunena-back...): here, so that
        // a template of its own which uses the layouts of Aurelia has it too.
        $this->addScript('actions.js');

        if ($this->config->sef) {
            $sef = '/forum';
        } else {
            $sef = '/index.php?option=com_kunena';
        }

        if (strpos($_SERVER['REQUEST_URI'], $sef) !== false) {
            $isForumActive = true;
        } else {
            $isForumActive = false;
        }

        if ($isForumActive) {
            $this->addScriptDeclaration(
                '
				document.addEventListener("DOMContentLoaded", () => {
					let currentMenuItem = document.querySelector(".current");
					let parentMenuItem = document.querySelector(".alias-parent-active");

					if (currentMenuItem) {
						currentMenuItem.classList.add("active");
						currentMenuItem.classList.add("alias-parent-active");
					}
					if (parentMenuItem) {
						parentMenuItem.classList.add("active");
						parentMenuItem.classList.add("alias-parent-active");
					}
				});
			'
            );
        }
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function initializeBackend(): void
    {
        $this->loadLanguage();
    }

    /**
     * Cached wrapper for is_file() to reduce repeated filesystem checks.
     *
     * @param   string  $path  Absolute file path.
     *
     * @return  bool
     *
     * @since   Kunena 7.1
     */
    protected function isFileCached(string $path): bool
    {
        if (!\array_key_exists($path, self::$fileExistsCache)) {
            self::$fileExistsCache[$path] = is_file($path);
        }

        return self::$fileExistsCache[$path];
    }

    /**
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function isHmvc()
    {
        if (\is_null($this->hmvc)) {
            if (is_dir(JPATH_THEMES . "/{$this->getSiteTemplateName()}/com_kunena/pages")) {
                $this->hmvc = is_dir(JPATH_THEMES . "/{$this->getSiteTemplateName()}/com_kunena/pages");
            } else {
                // A template which only overrides some files takes its pages from its parent templates.
                $this->hmvc = false;

                foreach ($this->default as $template) {
                    if (is_dir(KPATH_SITE . "/template/{$template}/pages")) {
                        $this->hmvc = true;
                        break;
                    }
                }
            }
        }

        return $this->hmvc;
    }

    /**
     * Load fontawesome 6.x library which includes by itself for most icons the compatibility with v5 and v4
     *
     * @return  void
     *
     * @since Kunena 5.2
     */
    public function loadFontawesome()
    {
        $fontawesome          = $this->params->get('fontawesome');

        if ($fontawesome) {
            $this->addScript('https://use.fontawesome.com/releases/v6.7.2/js/all.js', [], ['defer' => true]);
        }
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function loadLanguage(): void
    {
        // Loading language strings for the template
        $lang = Factory::getApplication()->getLanguage();
        KunenaFactory::loadLanguage('com_kunena.templates', 'site');

        // The file of Kunena first, then the one of a language pack over it: the pack was read alone when it was there, so the
        // pack of an older Kunena hid every new text of the template.
        foreach (array_reverse($this->default) as $template) {
            $lang->load('kunena_tmpl_' . $template, KPATH_SITE)
                || $lang->load('kunena_tmpl_' . $template, KPATH_SITE . '/template/' . $template);
            $lang->load('kunena_tmpl_' . $template, JPATH_SITE, null, true);
        }
    }

    /**
     * Load XML files once per request and invalidate when file mtime changes.
     *
     * @param   string  $xmlfile  XML file path.
     *
     * @return  null|SimpleXMLElement
     *
     * @since   Kunena 7.1
     */
    protected function loadXmlFileCached(string $xmlfile): ?SimpleXMLElement
    {
        $stat = $this->getPathStatCached($xmlfile);

        if (!$stat['exists']) {
            return null;
        }

        $cacheKey = $stat['cacheKey'];
        $mtime    = $stat['mtime'];

        if (
            isset(self::$xmlFileCache[$cacheKey])
            && self::$xmlFileCache[$cacheKey]['mtime'] === $mtime
            && self::$xmlFileCache[$cacheKey]['xml'] instanceof SimpleXMLElement
        ) {
            return self::$xmlFileCache[$cacheKey]['xml'];
        }

        $xml = simplexml_load_string((string) file_get_contents($xmlfile));

        if ($xml instanceof SimpleXMLElement) {
            self::$xmlFileCache[$cacheKey] = [
                'mtime' => $mtime,
                'xml'   => $xml,
            ];

            return $xml;
        }

        return null;
    }

    /**
     * Set the category iconset value
     *
     * @param   string  $iconset  iconset
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function setCategoryIconset($iconset = '/default'): void
    {
        $this->categoryIconset = '/' . KunenaTopicIcons::setName((string) $iconset);
    }

    /**
     * @param   string   $name   name
     * @param   integer  $value  value
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    public function setStyleVariable(string $name, int $value): int
    {
        $this->compiled_style_variables = null;

        return $this->style_variables[$name] = $value;
    }

    /**
     * Rebuild SCSS only when source files are newer than generated CSS.
     *
     * @param   string  $inputFile   SCSS entry file.
     * @param   string  $outputPath  Compiled CSS output path.
     *
     * @return  bool
     *
     * @since   Kunena 7.1
     */
    protected function shouldCompileScss(string $inputFile, string $outputPath): bool
    {
        if (!$this->isFileCached($outputPath)) {
            return true;
        }

        $outputMtime = $this->getPathStatCached($outputPath)['mtime'];

        if ($this->getPathStatCached($inputFile)['mtime'] > $outputMtime) {
            return true;
        }

        $inputDir = \dirname($inputFile);

        if (!is_dir($inputDir)) {
            return true;
        }

        return $this->getMaxScssMtimeCached($inputDir) > $outputMtime;
    }

    /**
     * @param   bool  $class  class
     *
     * @return string
     *
     * @since   Kunena 6.0
     */
    public function tooltips(bool $class = false): string
    {
        $tooltips = $this->params->get('tooltips');

        if ($tooltips) {
            if ($class) {
                return 'class="hasTooltip"';
            }

            return 'hasTooltip';
        }

        return '';
    }
}
