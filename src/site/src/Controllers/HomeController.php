<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controllers;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Menu\AbstractMenu;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;

/**
 * Kunena Home Controller
 *
 * @since   Kunena 2.0
 */
class HomeController extends KunenaController
{
    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $home = 1;

    protected $default_view = 'Kunena\Forum\Site\Controller\Display';

    protected mixed $prefix = 'site';

    /**
     * @param   bool  $cachable   catchable
     * @param   bool  $urlparams  urlparams
     *
     * @return KunenaController
     *
     * @since   Kunena 1.0
     *
     * @throws KunenaException
     */
    public function display($cachable = false, $urlparams = false): KunenaController
    {
        // The page of the home menu item shows another page by running its controller: when that is this controller again
        // (view=home&layout=x), it would run for ever.
        static $depth = 0;

        if ($depth > 2) {
            throw new Exception(Text::_('JERROR_LAYOUT_REQUESTED_RESOURCE_WAS_NOT_FOUND'), 404);
        }

        $depth++;

        $menu = $this->app->getMenu();
        $home = $menu->getActive();

        if (!$home) {
            $this->app->getInput()->get('view', 'category');
            $this->app->getInput()->get('layout', 'list');
        } else {
            // Find default menu item
            $default = $this->_getDefaultMenuItem($menu, $home);

            if (!$default || $default->id == $home->id) {
                // There is no default menu item, use category view instead
                $default = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=category&layout=list"));

                if ($default) {
                    $default = clone $default;
                    $defhome = KunenaRoute::getHome($default);

                    if (!$defhome || $defhome->id != $home->id) {
                        $default = clone $home;
                    }

                    $default->query['view']   = 'category';
                    $default->query['layout'] = 'list';
                }
            }

            if (!$default) {
                throw new KunenaException(Text::_('COM_KUNENA_NO_ACCESS'), 500);
            }

            // Add query variables from shown menu item
            foreach ($default->query as $var => $value) {
                $this->app->getInput()->get($var, $value);
            }

            // Remove query variables coming from the home menu item
            $this->app->getInput()->set('defaultmenu', null);

            // The forum of the home menu item stays the forum of the page which it shows (read before the active item changes)
            KunenaCategoryHelper::getForumScope();

            // Set active menu item to point the real page
            $menu->setActive($default->id);
        }

        // Reset our router
        KunenaRoute::initialize();

        // Run display task from our new controller
        $controller = KunenaController::getInstance();
        $controller->execute('display');

        $depth--;

        // Set redirect and message
        $this->setRedirect($controller->getRedirect(), $controller->getMessage(), $controller->getMessageType());

        // The method says it returns the controller: without the return, PHP stopped with "Return value must be of type
        // KunenaController, none returned".
        return $this;
    }

    /**
     * @param   AbstractMenu  $menu     Joomla menu.
     * @param   object        $active   Active menu item.
     * @param   array         $visited  Already visited menu items.
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function _getDefaultMenuItem(AbstractMenu $menu, $active, $visited = [])
    {
        KunenaFactory::loadLanguage('com_kunena.controllers');

        if (empty($active->query['defaultmenu']) || $active->id == $active->query['defaultmenu']) {
            // There is no highlighted menu item
            return false;
        }

        $item = $menu->getItem($active->query['defaultmenu']);

        if (!$item) {
            // Menu item points to nowhere, abort
            KunenaError::warning(Text::sprintf('COM_KUNENA_WARNING_MENU_NOT_EXISTS'), 'menu');

            return false;
        } elseif (isset($visited[$item->id])) {
            // Menu loop detected, abort
            KunenaError::warning(Text::sprintf('COM_KUNENA_WARNING_MENU_LOOP'), 'menu');

            return false;
        } elseif (empty($item->component) || $item->component != 'com_kunena' || !isset($item->query['view'])) {
            // Menu item doesn't point to Kunena, abort
            KunenaError::warning(Text::sprintf('COM_KUNENA_WARNING_MENU_NOT_KUNENA'), 'menu');

            return false;
        } elseif ($item->query['view'] == 'home') {
            // Menu item is pointing to another Home Page, try to find default menu item from there
            $visited[$item->id] = 1;
            $item               = $this->_getDefaultMenuItem($menu, $item->query['defaultmenu'], $visited);
        }

        return $item;
    }
}
