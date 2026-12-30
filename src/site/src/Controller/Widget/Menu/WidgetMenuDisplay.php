<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Widget\Menu;

\defined('_JEXEC') or die();

use Exception;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Menu\KunenaMenuHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;

/**
 * Class ComponentKunenaControllerWidgetMenuDisplay
 *
 * @since   Kunena 4.0
 */
class WidgetMenuDisplay extends KunenaControllerDisplay
{
    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $basemenu = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $list = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $menu = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $active = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $path = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $active_id = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $showAll = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $class_sfx = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Widget/Menu';

    /**
     * Prepare menu display.
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function before(): bool
    {
        parent::before();

        $this->basemenu = KunenaRoute::getMenu();
        $basemenu       = $this->basemenu;

        if (!$basemenu) {
            return false;
        }

        $parameters = new Registry();
        $template   = KunenaFactory::getTemplate();
        $parameters->set('showAllChildren', $template->params->get('menu_showall', 0));
        $parameters->set('menutype', $basemenu->menutype);
        $parameters->set('startLevel', $basemenu->level + 1);
        $parameters->set('endLevel', $basemenu->level + $template->params->get('menu_levels', 1));

        $this->list      = KunenaMenuHelper::getList($parameters);
        $this->menu      = $this->app->getMenu();
        $this->active    = $this->menu->getActive();
        $this->active_id = $this->active !== null ? $this->active->id : $this->menu->getDefault()?->id;
        $this->path      = $this->active !== null ? $this->active->tree : [];
        $this->showAll   = $parameters->get('showAllChildren');

        if ($parameters->get('pageclass_sfx') !== null) {
            $this->class_sfx = htmlspecialchars($parameters->get('pageclass_sfx'), ENT_COMPAT, 'UTF-8');
        }

        return true;
    }
}
