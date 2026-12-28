<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Application
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Application\Home\Initial;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\BaseLayout;
use Joomla\CMS\Menu\AbstractMenu;
use Kunena\Forum\Libraries\Controller\KunenaControllerApplication;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;

/**
 * Class ComponentKunenaControllerApplicationHomeDefaultDisplay
 *
 * @since   Kunena 4.0
 */
class HomeDisplay extends KunenaControllerDisplay
{
    /**
     * Return true if layout exists.
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function exists()
    {
        return KunenaFactory::getTemplate()->isHmvc();
    }

    /**
     * Redirect to home page.
     *
     * @return  BaseLayout|KunenaLayout
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function execute()
    {
        $menu = $this->app->getMenu();
        $home = $menu->getActive();

        if (!$home) {
            $this->input->set('view', 'category');
            $this->input->set('layout', 'list');
        } else {
            // Find default menu item.
            $default = $this->getDefaultMenuItem($menu, $home);

            if (!$default || $default->id == $home->id) {
                // There is no default menu item, use category view instead.
                $default = $menu->getItem(KunenaRoute::getItemID('index.php?option=com_kunena&view=category&layout=list'));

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

            $this->showDefaultPage($menu, $default ?: null);
        }

        // Reset our router.
        KunenaRoute::initialize();

        // Get HMVC controller for the current page.
        $controller = KunenaControllerApplication::getInstance(
            $this->input->getCmd('view'),
            $this->input->getCmd('layout', 'default'),
            $this->input->getCmd('task', 'display'),
            $this->input,
            $this->app
        );

        if (!$controller) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 404);
        }

        return $controller->execute();
    }

    /**
     * Gives the request the page of the default menu item. Without one (a new forum whose menu nobody made yet) it is the category
     * list, as without an active menu item: that was an error 500, while the list itself could be opened with its own address. The
     * list checks the rights of the user, and the dispatcher the setting of the direct access.
     *
     * @param   AbstractMenu  $menu     Joomla menu.
     * @param   ?object       $default  The default menu item.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function showDefaultPage(AbstractMenu $menu, ?object $default): void
    {
        // Add query variables from shown menu item.
        foreach ($default ? $default->query : ['view' => 'category', 'layout' => 'list'] as $var => $value) {
            $this->input->set($var, $value);
        }

        // Remove query variables coming from the home menu item.
        $this->input->set('defaultmenu', null);

        if (!$default) {
            return;
        }

        // The forum of the home menu item stays the forum of the page which it shows (read before the active item changes).
        KunenaCategoryHelper::getForumScope();

        // Set active menu item to point the real page.
        $this->input->set('Itemid', $default->id);
        $menu->setActive($default->id);

        // Its options too: Joomla keeps those of the first active item, the home menu item, for the whole request. The page had none of its own: a custom
        // page was empty, and the recent topics had the categories and the time of the configuration.
        $this->app->getParams('com_kunena')->merge($default->getParams());
    }

    /**
     * Get default menu item to be shown up.
     *
     * @param   AbstractMenu  $menu     Joomla menu.
     * @param   object        $active   Active menu item.
     * @param   array         $visited  Already visited menu items.
     *
     * @return  object|boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function getDefaultMenuItem(AbstractMenu $menu, $active, $visited = [])
    {
        KunenaFactory::loadLanguage('com_kunena.controllers');

        if (empty($active->query['defaultmenu']) || $active->id == $active->query['defaultmenu']) {
            // There is no highlighted menu item!
            return false;
        }

        $item = $menu->getItem($active->query['defaultmenu']);

        if (!$item) {
            // Menu item points to nowhere, abort!
            KunenaError::warning(Text::sprintf('COM_KUNENA_WARNING_MENU_NOT_EXISTS'), 'menu');

            return false;
        }

        if (isset($visited[$item->id])) {
            // Menu loop detected, abort!
            KunenaError::warning(Text::sprintf('COM_KUNENA_WARNING_MENU_LOOP'), 'menu');

            return false;
        }

        if (empty($item->component) || $item->component != 'com_kunena' || !isset($item->query['view'])) {
            // Menu item doesn't point to Kunena, abort!
            KunenaError::warning(Text::sprintf('COM_KUNENA_WARNING_MENU_NOT_KUNENA'), 'menu');

            return false;
        }

        if ($item->query['view'] == 'home') {
            // Menu item is pointing to another Home Page, try to find default menu item from there.
            $visited[$item->id] = 1;
            // The menu item itself: its id gave the next step no menu item, and the chain always ended with nothing.
            $item               = $this->getDefaultMenuItem($menu, $item, $visited);
        }

        return $item;
    }
}
