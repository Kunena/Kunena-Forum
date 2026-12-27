<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Administrator.Template
 * @subpackage    Categories
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Layout;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Request\KunenaRequest;
use Kunena\Forum\Libraries\Route\KunenaRoute;

/**
 * implements \Kunena specific functions for page layouts.
 *
 * @see     KunenaLayout
 *
 * @since   Kunena 6.0
 */
class KunenaPage extends KunenaLayout
{
    public mixed $breadcrumb = null;

    /**
     * Add path to breadcrumbs.
     *
     * @param   string  $text    text
     * @param   string  $uri     uri
     * @param   bool    $ignore  ignore
     *
     * @return  $this
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function addBreadcrumb(string $text, $uri, $ignore = true)
    {
        if ($ignore && $this->isInMenuPath($uri)) {
            return $this;
        }

        $this->breadcrumb->addItem($text, KunenaRoute::normalize($uri));

        return $this;
    }

    /**
     * Is the page of the address in the breadcrumb already, through the active menu item?
     *
     * @param   mixed  $uri  The address.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    private function isInMenuPath($uri): bool
    {
        $active = KunenaRoute::$active;

        if (!$active || $active->component != 'com_kunena') {
            return false;
        }

        $view   = $active->query['view'] ?? '';
        $layout = $active->query['layout'] ?? 'default';
        $target = $uri instanceof Uri ? $uri : new Uri((string) $uri);
        // The page of the category itself, not its form (layout=manage).
        $catid  = $target->getVar('view') === 'category' && \in_array((string) $target->getVar('layout'), ['', 'default'], true) ? (int) $target->getVar('catid') : 0;
        $item   = $view === 'category' ? (int) ($active->query['catid'] ?? 0) : 0;

        // Below the menu item of a category: that category and the ones above it are there, its subcategories are not. Only the view and the
        // layout were compared: the page of a subcategory did not have its own name, and a topic had the category of the menu item twice.
        if ($catid && $view === 'category') {
            for ($seen = 0; $item && $seen < 100; $seen++) {
                if ($item === $catid) {
                    return true;
                }

                $item = (int) KunenaCategoryHelper::get($item)->parentid;
            }

            return false;
        }

        return strtolower("{$view}/{$layout}") == strtolower($this->_name);
    }

    /**
     * Execute main MVC triad to get the current layout.
     *
     * @param   mixed       $path     path
     * @param   Input|null  $input    input
     * @param   mixed       $options  options
     *
     * @return  KunenaLayout
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function execute($path, ?Input $input = null, $options = null)
    {
        return $this->request($path, $input, $options)->execute();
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
    public static function factory($paths, $base = 'pages')
    {
        $paths = (array) $paths;

        $app = Factory::getApplication();

        // Add all paths for the template overrides.
        if ($app->isClient('administrator')) {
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
            $class = 'KunenaPage' . (string) preg_replace('/[^A-Z0-9_]/i', '', $path);
            $fpath = (string) preg_replace('|\\\|', '/', strtolower($path));

            if (!class_exists($class)) {
                $filename = JPATH_BASE . "/components/com_kunena/page/{$fpath}.php";

                if (!is_file($filename)) {
                    continue;
                }

                require_once $filename;
            }

            // Create layout object.
            return new $class($fpath, $templatePaths);
        }

        // Create default layout object.
        return new KunenaPage($path, $templatePaths);
    }

    /**
     * Get main MVC triad from current layout.
     *
     * @param   mixed       $path     path
     * @param   Input|null  $input    input
     * @param   mixed       $options  options
     *
     * @return  KunenaControllerDisplay
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function request($path, ?Input $input = null, $options = null)
    {
        return KunenaRequest::factory($path . '/Display', $input, $options ? $options : $this->getOptions())
            ->setPrimary()->set('layout', $this->getLayout());
    }
}
