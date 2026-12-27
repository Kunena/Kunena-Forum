<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Categories
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Layout;

\defined('_JEXEC') or die();

use AllowDynamicProperties;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Layout\BaseLayout;
use Joomla\CMS\Log\Log;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Compat\Joomla\Layout\KunenaLayoutBase;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Request\KunenaRequest;
use RuntimeException;
use Throwable;

/**
 * implements \Kunena layouts for the views.
 *
 * This class is part of Kunena HMVC implementation, allowing calls to
 * any layout file.
 *
 * <code>
 *    echo \Kunena\Forum\Libraries\Layout\Layout::factory('Pagination')->set('pagination', $this->pagination);
 *    echo \Kunena\Forum\Libraries\Layout\Layout::factory('Pagination/Footer')->set('pagination', $this->pagination);
 * </code>
 *
 * Individual layout classes are located in /components/com_kunena/layout,
 * but they are not needed to get layouts to work. They are useful, though,
 * if template files would otherwise have too much code in them.
 *
 * Layout template files can be found from /components/com_kunena/template/[template]/layouts.
 * Default layout can be overridden by ->setLayout():
 *
 * <code>
 *    echo \Kunena\Forum\Libraries\Layout\Layout::factory('Pagination')->set('pagination',
 *    $this->pagination)->setLayout('mini');
 * </code>
 *
 * @see     KunenaRequest
 *
 * The data of a layout is set with set(): every key becomes a property, so the class (and the layouts which extend it) allow dynamic
 * properties, which PHP 8.2 would report as deprecated.
 *
 * @since   Kunena 6.0
 */
#[AllowDynamicProperties]
class KunenaBase extends KunenaLayoutBase
{
    /**
     * Layout name.
     *
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_name = '';

    /**
     * The view layout.
     *
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $layout = 'default';

    /**
     * The paths queue.
     *
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $includePaths = null;

    /**
     * The layout files which were found in this request, by layout name and paths: a page renders the same layouts many
     * times (a row and its pagination for every topic), and looking for the file (realpath() and file_exists() in each path)
     * cost about a quarter of a page.
     *
     * @var     array<string, string|false>
     * @since   Kunena 8.0
     */
    private static array $foundPaths = [];

    /**
     * Support for closure variables.
     *
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $closures = [];

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $debug = null;

    public $id;
    public mixed $output         = null;
    public mixed $user           = null;
    public mixed $headerText     = null;
    public mixed $pagination     = null;
    public mixed $config         = null;
    public mixed $category       = null;
    public mixed $topic          = null;
    public mixed $poll           = null;
    public mixed $uri            = null;
    public mixed $usercount      = null;
    public mixed $userhasvoted   = null;
    public mixed $show           = null;
    public mixed $show_title     = null;
    public mixed $captchaDisplay = null;
    public mixed $body           = null;
    public mixed $topicsModel    = null;
    public mixed $topics         = null;

    /**
     * Method to instantiate the layout.
     *
     * @param   string      $name   name
     * @param   array|null  $paths  The paths queue.
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function __construct(string $name, ?array $paths = null)
    {
        // Setup dependencies.
        $this->_name        = $name;
        $this->includePaths = isset($paths) ? $paths : $this->loadPaths();
        // The paths of the files and the errors of the layouts: for the staff only (KunenaForum::isDebugViewer()).
        $this->debug        = KunenaForum::showsDebug();
    }

    /**
     * @param   string  $name       name
     * @param   mixed   $arguments  arguments
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws InvalidArgumentException
     */
    public function __call(string $name, $arguments)
    {
        throw new InvalidArgumentException(\sprintf('Method %s() is not defined', $name));
    }

    /**
     * Property overloading.
     *
     * @param   mixed  $property  property
     *
     * @return  mixed|void
     *
     * @since   Kunena 6.0
     *
     * @throws  InvalidArgumentException
     */
    public function __get($property)
    {
        if (!\array_key_exists($property, $this->closures)) {
            if ($this->debug) {
                throw new InvalidArgumentException(\sprintf('Property "%s" is not defined', $property));
            }

            return;
        }

        return $this->closures[$property]();
    }

    /**
     * Property overloading.
     *
     * @param   mixed  $property  properties
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function __isset($property): bool
    {
        return \array_key_exists($property, $this->closures);
    }

    /**
     * Property overloading.
     *
     * @param   mixed   $property  property
     * @param   object  $value     value
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function __set($property, $value)
    {
        $this->set($property, $value);
    }

    /**
     * Magic toString method that is a proxy for the render method.
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function __toString(): string
    {
        try {
            return (string) $this->render();
        } catch (Exception $e) {
            return $this->renderException($e);
        } catch (Throwable $t) {
            return $this->renderException($t);
        }
    }

    /**
     * Add script to the document.
     *
     * @param   string  $filename  filename
     *
     * @return  false|Document|void
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function addScript(string $filename)
    {
        return KunenaFactory::getTemplate()->addScript($filename);
    }

    /**
     * Add script declaration to the document.
     *
     * @param   string  $content  content
     * @param   string  $type     type
     *
     * @return  Document
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function addScriptDeclaration(string $content, $type = 'text/javascript')
    {
        return KunenaFactory::getTemplate()->addScriptDeclaration($content, $type);
    }

    /**
     * Add script options to the document.
     *
     * @param   string   $key      key
     * @param   boolean  $options  options
     * @param   boolean  $merge    merge
     *
     * @return  Document
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function addScriptOptions(string $key, bool $options, $merge = true)
    {
        return KunenaFactory::getTemplate()->addScriptOptions($key, $options, $merge);
    }

    /**
     * Add stylesheet to the document.
     *
     * @param   string  $filename  filename
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function addStyleSheet(string $filename)
    {
        return KunenaFactory::getTemplate()->addStyleSheet($filename);
    }

    /**
     * Set/override debug mode.
     *
     * @internal param bool $value
     * @internal param bool $value
     *
     * @param   array  $data  data
     *
     * @return  static Instance of $this to allow chaining (a KunenaLayout stays one: its render() has no required argument).
     *
     * @since    Kunena 6.0
     */
    public function debug($data = []): static
    {
        $this->debug = (bool) $data;

        return $this;
    }

    /**
     * The paths where the layout is searched and which of them exist, to debug a layout which is not found
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function debugInfo(): string
    {
        $rawPath = strtolower(str_replace('.', '/', $this->_name)) . '/' . $this->layout . '.php';

        $html = "<pre>";
        $html .= '<strong>Layout ($this->_name):</strong> ' . $this->_name . '<br />';
        $html .= '<strong>Template ($this->layout):</strong> ' . $this->layout . '.php<br />';
        $html .= '<strong>RAW Layout path:</strong> ' . $rawPath . '<br>';
        $html .= '<strong>includePaths:</strong> ';
        $html .= print_r($this->includePaths, true);
        $html .= '<strong>Checking paths:</strong> <br />';

        foreach ($this->includePaths as $path) {
            $file = $path . '/' . $this->layout . '.php';

            if (!is_file($file)) {
                $html .= 'NOT exists: ' . $file . '<br />';
                $file = $path . '/default.php';

                if (!is_file($file)) {
                    $html .= 'NOT exists: ' . $file . '<br />';
                } else {
                    $html .= '<strong>EXISTS: ' . $file . '</strong><br />';
                    break;
                }
            } else {
                $html .= '<strong>EXISTS: ' . $file . '</strong><br />';
                break;
            }
        }

        $html .= "</pre>";

        return $html;
    }

    /**
     * Returns layout class.
     *
     * <code>
     *    // Output pagination/pages layout with current cart instance.
     *    echo \Kunena\Forum\Libraries\Layout\Layout::factory('Pagination/Pages')->set('pagination', $this->pagination);
     * </code>
     *
     * @param   mixed   $paths  String or array of strings.
     * @param   string  $base   Base path.
     *
     * @return  KunenaLayout
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function factory($paths, $base = 'layouts')
    {
        $paths = (array) $paths;

        $app = Factory::getApplication();

        // Add all paths for the template overrides. It checks if the path contains 'Email' because when it is sent by the scheduler it should load the path from frontend
        if ($app->isClient('administrator') && stripos($paths[0], 'Email/') !== 0) {
            $template = KunenaFactory::getAdminTemplate();
        } else {
            $template = KunenaFactory::getTemplate();
        }

        $templatePaths = [];

        foreach ($paths as $path) {
            if (!$path) {
                continue;
            }

            $path   = (string) preg_replace('|\\\|', '/', strtolower($path));
            $lookup = $template->getTemplatePaths("{$base}/{$path}", true);

            foreach ($lookup as $loc) {
                array_unshift($templatePaths, $loc);
            }
        }

        // Go through all the matching layouts.
        $path = 'Undefined';

        foreach ($paths as $path) {
            if (!$path) {
                continue;
            }

            // Attempt to load layout class if it doesn't exist.
            $ex      = explode('/', $path);
            $subpart = '';

            if (\count($ex) == 3) {
                $subpart = $ex[1] . '\\';
            }

            $class = (string) preg_replace('/[^A-Z0-9_]/i', '', $path);

            $classnamespaced = 'Kunena\Forum\Site\Layout\\' . $ex[0] . '\\' . $subpart . $class;

            if (class_exists($classnamespaced)) {
                $classLoaded = new $classnamespaced($path, $templatePaths);

                // Create layout object.
                return $classLoaded;
            }
        }

        $layout = new KunenaLayout($path, $templatePaths);

        // Create default layout object.
        return $layout;
    }

    /**
     * Method to get the view layout.
     *
     * @return  string  The layout name.
     *
     * @since   Kunena 6.0
     */
    public function getLayout(): string
    {
        $layout = preg_replace('/[^a-z0-9_]/', '', strtolower($this->layout));

        return $layout ?: 'default';
    }

    /**
     * Method to get the layout path. If layout file isn't found, fall back to default layout.
     * The path is a file found in the folders of the templates (includePaths), and the name of the layout is reduced to
     * [a-z0-9_] by getLayout(): no value of the request chooses another file.
     *
     * @param   string  $layout  The layout name, defaulting to the current one.
     *
     * @return  mixed  The layout file name if found, false otherwise.
     *
     * @since   Kunena 6.0
     * @psalm-taint-escape include
     * @psalm-taint-escape file
     */
    public function getPath($layout = null)
    {
        if (!$layout) {
            $layout = $this->getLayout();
        }

        $paths = [];

        foreach ($this->includePaths ?? [] as $path) {
            $paths[] = $path;
        }

        // Find the layout file path, once in a request.
        return self::$foundPaths[$layout . "\0" . implode("\0", $paths)] ??= KunenaPath::find($paths, "{$layout}.php")
            ?: KunenaPath::find($paths, 'default.php');
    }

    /**
     * Method to get the view paths.
     *
     * @return  array  The paths queue.
     *
     * @since   Kunena 6.0
     */
    public function getPaths(): array
    {
        return $this->includePaths;
    }

    /**
     * Returns an associative array of public object properties.
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getProperties(): array
    {
        $properties = (array) $this;
        $list       = [];

        foreach ($properties as $property => $value) {
            if ($property[0] != "\0") {
                $list[$property] = $value;
            }
        }

        return $list;
    }

    /**
     * Method to load the paths queue.
     *
     * @return  array  The paths queue.
     *
     * @since   Kunena 6.0
     */
    protected function loadPaths(): array
    {
        return [];
    }

    /**
     * Method to render the view.
     *
     * @param   string  $layout  layout
     *
     * @return  string  The rendered view.
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception|RuntimeException
     */
    public function render($layout = null): string
    {
        // Get the layout path.
        if (!$layout) {
            $layout = $this->getLayout();
        }

        $path = $this->getPath($layout);

        // Check if the layout path was found.
        if (!$path) {
            throw new RuntimeException("Layout '{$this->_name}:{$layout}' Not Found");
        }

        try {
            // Start an output buffer.
            ob_start();

            // Load the layout.
            include $path;

            // And get the contents.
            $output = ob_get_clean();
        } catch (Throwable $e) {
            // Flush the contents and re-throw the exception. An error of PHP too (a TypeError): __toString() shows it as the text of
            // this layout, and with the buffer left open the layout around it lost its beginning.
            ob_end_clean();
            throw $e;
        }

        $format   =  Factory::getApplication()->getInput()->getWord('format', 'html');

        if ($this->debug && $format == 'html') {
            $output = trim($output);
            $output = "\n<!-- START {$path} -->\n{$output}\n<!-- END {$path} -->\n";
        }

        return $output;
    }

    /**
     * Render the exception as string
     *
     * @param   Throwable|Exception  $e  exception
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function renderException($e): string
    {
        // Exceptions aren't allowed in string conversion, log the error and output it as a string.
        $trace    = $e->getTrace();
        $location = null;

        foreach ($trace as $caller) {
            if (!$location && isset($caller['file']) && !strstr($caller['file'], '/libraries/')) {
                $location = $caller;
            }

            if (
                isset($caller['class'], $caller['function'])
                && $caller['function'] == '__toString' && $caller['class'] == __CLASS__
            ) {
                break;
            }
        }

        if (!$location) {
            $location = reset($trace);
        }

        if (isset($caller['file']) && strstr($caller['file'], '/libraries/')) {
            $caller = next($trace);
        }

        $error = "Rendering Error in layout {$this->_name}: {$e->getMessage()}";
        $error .= " in {$location['file']} on line {$location['line']}";

        if (isset($caller['file'])) {
            $error .= " called from {$caller['file']} on line {$caller['line']}";
        }

        Log::add($error, Log::CRITICAL, 'com_kunena');

        // The message of an exception can hold a text of the request (an id, a name...): the page shows it as text.
        $html  = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $error = "<b>Rendering Error</b> in layout <b>{$html($this->_name)}</b>: {$html($e->getMessage())}";

        if ($this->debug) {
            $error .= " in <b>{$html($location['file'] ?? '')}</b> on line {$html($location['line'] ?? '')}<br />";

            if (isset($caller['file'])) {
                $error .= "Layout was rendered in <b>{$html($caller['file'])}</b> on line {$html($caller['line'] ?? '')}";
            }
        } else {
            $error .= '. Please enable debug mode for more information.';
        }

        return '<br />' . $error . '<br />';
    }

    /**
     * Modifies a property of the object, creating it if it does not already exist.
     *
     * @param   string  $key    The name of the property.
     * @param   mixed   $value  The value of the property to set.
     *
     * @return  KunenaBase
     *
     * @since   Kunena 6.0
     */
    public function set($key, $value)
    {
        $isFactory = \is_object($value) && method_exists($value, '__invoke');

        if ($isFactory) {
            $this->closures[$key] = $value;
        } else {
            $this->{$key} = $value;
        }

        return $this;
    }

    /**
     * Method to set the view layout.
     *
     * @param   string  $layout  The layout name.
     *
     * @return  KunenaBase
     *
     * @since   Kunena 6.0
     */
    public function setLayout(string $layout)
    {
        if (!$layout) {
            $layout = 'default';
        }

        $this->layout = $layout;

        return $this;
    }

    /**
     * Method to set the view paths.
     *
     * @param   string  $path  The paths queue.
     *
     * @return  KunenaBase
     *
     * @since   Kunena 6.0
     */
    public function setPath(string $path)
    {
        array_unshift($this->includePaths, $path);

        return $this;
    }

    /**
     * Method to set the view paths.
     *
     * @param   array  $paths  The paths queue.
     *
     * @return  KunenaBase
     *
     * @since   Kunena 6.0
     */
    public function setPaths(array $paths)
    {
        $this->includePaths = $paths;

        return $this;
    }

    /**
     * Set the object properties based on a named array/hash.
     *
     * @see     set()
     *
     * @param   mixed  $properties  Either an associative array or another object.
     *
     * @return  KunenaBase
     *
     * @since   Kunena 6.0
     *
     * @throws  InvalidArgumentException
     */
    public function setProperties($properties)
    {
        if (!\is_array($properties) && !\is_object($properties)) {
            throw new InvalidArgumentException('Parameter should be either array or an object.');
        }

        foreach ((array) $properties as $k => $v) {
            // Use the set function which might be overridden.
            if ($k[0] != "\0") {
                $this->set($k, $v);
            }
        }

        return $this;
    }

    /**
     * Display layout from current layout.
     *
     * By using $this->subLayout() instead of \Kunena\Forum\Libraries\Layout\Layout::factory() you can make your
     * template files both easier to read and gain some context awareness -- for example possibility to use
     * setLayout().
     *
     * @param   string  $path  path
     *
     * @return  BaseLayout|KunenaLayout
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function subLayout(string $path)
    {
        return self::factory($path)
            ->setLayout($this->getLayout())
            ->setOptions($this->getOptions());
    }

    /**
     * Display arbitrary MVC triad from current layout.
     *
     * By using $this->subRequest() instead of \Kunena\Forum\Libraries\Request\Request::factory() you can make your
     * template files both easier to read and gain some context awareness.
     *
     * @param   string      $path     path
     * @param   Input|null  $input    input
     * @param   mixed       $options  options
     *
     * @return  KunenaControllerDisplay|KunenaLayout
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function subRequest(string $path, ?Input $input = null, $options = null)
    {
        return KunenaRequest::factory($path . '/Display', $input, $options)
            ->setLayout($this->getLayout());
    }
}
