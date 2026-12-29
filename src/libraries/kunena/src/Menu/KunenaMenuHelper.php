<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Menu
 *
 * @copyright     Copyright (C) 2005 - 2012 Open Source Matters, Inc. All rights reserved.
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Menu;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Table\MenuType;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * @since   Kunena 6.0
 */
abstract class KunenaMenuHelper
{
    /**
     * @since   Kunena 6.0
     */
    public static function cleanCache(): void
    {
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController();
        $cache->clean('mod_menu');
    }

    /**
     * Get active menu item.
     *
     * @param   Registry  $params  The module options.
     *
     * @throws Exception
     * @since    3.0.2
     */
    public static function getActive(Registry $params): object
    {
        $menu = Factory::getApplication()->getMenu();

        return $menu->getActive() ?: self::getDefault();
    }

    /**
     * Get base menu item.
     *
     * @param   Registry  $params  The module options.
     *
     * @return  object
     *
     * @throws Exception
     * @since    3.0.2
     */
    public static function getBase(Registry $params)
    {
        // Get base menu item from parameters
        if ($params->get('base')) {
            $base = Factory::getApplication()->getMenu()->getItem($params->get('base'));
        } else {
            $base = false;
        }

        // Use active menu item if no base found
        if (!$base) {
            $base = self::getActive($params);
        }

        return $base;
    }

    /**
     * Get default menu item (home page) for current language.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getDefault(): object
    {
        $menu = Factory::getApplication()->getMenu();
        $lang = Factory::getApplication()->getLanguage();

        // Look for the home menu
        if (Multilanguage::isEnabled()) {
            return $menu->getDefault($lang->getTag());
        }

        return $menu->getDefault();
    }

    /**
     * Get a list of the menu items (taken from Joomla 2.5.1).
     * This only method need to be used only in frontend part
     *
     * @param   Registry  $params  The module options.
     *
     * @throws Exception
     * @since    Kunena 6.0
     *
     * @see      modules/mod_menu/helper.php
     */
    public static function getList(Registry $params): array
    {
        $app  = Factory::getApplication();
        $menu = $app->getMenu();

        // Get active menu item
        $base   = self::getBase($params);
        $user   = Factory::getApplication()->getIdentity();
        $levels = $user->getAuthorisedViewLevels();
        asort($levels);
        // With the language: Joomla gives the items of the language of the page, and the first visitor's menu was shown to the readers of the others.
        $key     = 'menuinternalItems' . $params . implode(',', $levels) . '.' . $base->id . '.' . $app->getLanguage()->getTag();
        $options = ['defaultgroup' => 'mod_menu'];
        $cache   = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('', $options);
        $items   = $cache->contains($key) ? $cache->get($key) : false;

        // Also when the file of the cache was cut off (a full disk): every page with the menu failed until it expired.
        if (!\is_array($items)) {
            $path           = $base->tree;
            $start          = (int) $params->get('startLevel');
            $showAll        = 1;
            $items          = $menu->getItems('menutype', $params->get('menutype'));
            $hidden_parents = [];
            $lastitem       = 0;

            if ($items) {
                foreach ($items as $i => $item) {
                    // A copy of the item: the menu of Joomla gives the same objects to every menu module of the page, and what is
                    // set below (the escaped title, the link, the level) was set on the items of the other modules too.
                    $item      = clone $item;
                    $items[$i] = $item;

                    $item->parent = false;

                    if (isset($items[$lastitem]) && $items[$lastitem]->id == $item->parent_id && $item->getParams()->get('menu_show', 1) == 1) {
                        $items[$lastitem]->parent = true;
                    }

                    if (
                        ($start && $start > $item->level)
                        || (!$showAll && $item->level > 1 && !\in_array($item->parent_id, $path))
                        || ($start > 1 && !\in_array($item->tree[$start - 2], $path))
                    ) {
                        unset($items[$i]);
                        continue;
                    }

                    // Exclude item with menu item option set to exclude from menu modules
                    if (($item->getParams()->get('menu_show', 1) == 0) || \in_array($item->parent_id, $hidden_parents)) {
                        $hidden_parents[] = $item->id;
                        unset($items[$i]);
                        continue;
                    }

                    $item->deeper     = false;
                    $item->shallower  = false;
                    $item->level_diff = 0;

                    if (isset($items[$lastitem])) {
                        $items[$lastitem]->deeper     = ($item->level > $items[$lastitem]->level);
                        $items[$lastitem]->shallower  = ($item->level < $items[$lastitem]->level);
                        $items[$lastitem]->level_diff = ($items[$lastitem]->level - $item->level);
                    }

                    $lastitem     = $i;
                    $item->active = false;
                    $item->flink  = $item->link;

                    // Reverted back for CMS version 2.5.6
                    switch ($item->type) {
                        case 'separator':
                            break;

                        case 'heading':
                            // No further action needed.
                            break;

                        case 'url':
                            if ((str_starts_with($item->link, 'index.php?')) && (!str_contains($item->link, 'Itemid='))) {
                                // If this is an internal Joomla link, ensure the Itemid is set.
                                $item->flink = $item->link . '&Itemid=' . $item->id;
                            }
                            break;

                        case 'alias':
                            $item->flink = 'index.php?Itemid=' . $item->getParams()->get('aliasoptions');
                            break;

                        default:
                            $item->flink = 'index.php?Itemid=' . $item->id;
                            break;
                    }

                    if ((str_contains($item->flink, 'index.php?')) && strcasecmp(substr($item->flink, 0, 4), 'http')) {
                        $item->flink = Route::_($item->flink, true, $item->getParams()->get('secure'));
                    } else {
                        $item->flink = Route::_($item->flink);
                    }

                    // No double encoding (the last argument): the menu module of Joomla escapes the titles on the items it shares with
                    // every menu module, so a title can come here escaped already (mod_menu has the same argument for that reason).
                    $item->title          = htmlspecialchars($item->title, ENT_COMPAT, 'UTF-8', false);
                    $item->anchor_css     = htmlspecialchars($item->getParams()->get('menu-anchor_css', ''), ENT_COMPAT, 'UTF-8', false);
                    $item->anchor_title   = htmlspecialchars($item->getParams()->get('menu-anchor_title', ''), ENT_COMPAT, 'UTF-8', false);
                    $item->anchor_rel     = htmlspecialchars($item->getParams()->get('menu-anchor_rel', ''), ENT_COMPAT, 'UTF-8', false);
                    $item->menu_image     = $item->getParams()->get('menu_image', '') ?
                        htmlspecialchars($item->getParams()->get('menu_image', ''), ENT_COMPAT, 'UTF-8', false) : '';
                    $item->menu_image_css = htmlspecialchars($item->getParams()->get('menu_image_css', ''), ENT_COMPAT, 'UTF-8', false);
                }

                if (isset($items[$lastitem])) {
                    $items[$lastitem]->deeper     = (($start ?: 1) > $items[$lastitem]->level);
                    $items[$lastitem]->shallower  = (($start ?: 1) < $items[$lastitem]->level);
                    $items[$lastitem]->level_diff = ($items[$lastitem]->level - ($start ?: 1));
                }
            }

            $cache->store($items, $key);
        }

        return $items;
    }

    /**
     * Check if Kunena menus exist
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public static function kunenaMenusExists()
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $table = new MenuType($db);
        $data  = [
            'menutype'    => 'kunenamenu',
            'title'       => Text::_('COM_KUNENA_MENU_TITLE'),
            'description' => Text::_('COM_KUNENA_MENU_TITLE_DESC'),
        ];

        if (!$table->bind($data) || !$table->check()) {
            // Menu already exists, do nothing
            return true;
        }

        return false;
    }
}
