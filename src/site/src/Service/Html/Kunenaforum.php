<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    HTML
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Service\Html;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class KunenaForum
 *
 * @since   Kunena 6.0
 */
class Kunenaforum
{
    /**
     * @param   string  $name       name
     * @param   mixed   $parent     parent
     * @param   array   $options    options
     * @param   array   $params     params
     * @param   array|string|null  $attribs  attribs
     * @param   string  $key        key
     * @param   string  $text       text
     * @param   array   $selected   selected
     * @param   bool    $idtag      idtag
     * @param   bool    $translate  translate
     *
     * @return  string|boolean|array  The options themselves with the parameter return_options
     *
     * @since   Kunena 6.0
     */
    public static function categorylist($name, $parent, $options = [], $params = [], $attribs = null, $key = 'value', $text = 'text', $selected = [], $idtag = false, $translate = false)
    {
        // A field of a form gives its attributes as XML (an object): (bool) of the attribute sections="0" was true, so the list of the
        // menu item "New topic" offered the sections. The flags are read as their text.
        $flag = static fn (string $name): bool => isset($params[$name]) && filter_var((string) $params[$name], FILTER_VALIDATE_BOOLEAN);

        $preselect     = isset($params['preselect']) ? (bool) ($params['preselect'] && $params['preselect'] != 'false') : true;
        $unpublished   = $flag('unpublished');
        $sections      = $flag('sections');
        $ordering      = isset($params['ordering']) ? (string) $params['ordering'] : 'ordering';
        $direction     = isset($params['direction']) && $params['direction'] == 'desc' ? -1 : 1;
        $action        = isset($params['action']) ? (string) $params['action'] : 'read';
        $levels        = isset($params['levels']) ? (int) $params['levels'] : 10;
        $topleveltxt   = isset($params['toplevel']) && (string) $params['toplevel'] !== '' ? (string) $params['toplevel'] : false;
        $catid         = isset($params['catid']) ? (int) $params['catid'] : 0;
        $hide_lonely   = $flag('hide_lonely');
        $returnOptions = $flag('return_options');

        $params                = [];
        $params['ordering']    = $ordering;
        $params['direction']   = $direction;
        $params['unpublished'] = $unpublished;
        $params['action']      = $action;
        $params['selected']    = $catid;

        if ($catid) {
            $category = KunenaCategoryHelper::get($catid);

            if (!$category->getParent()->isAuthorised($action) && !KunenaUserHelper::getMyself()->isAdmin()) {
                $categories = KunenaCategoryHelper::getParents($catid, $levels, $params);
            }
        }

        $channels = [];

        if (!isset($categories)) {
            if (!\is_array($parent)) {
                $parent = [$parent];
            }

            $categories = [];

            foreach ($parent as $p) {
                $channels_local = [];
                $category       = KunenaCategoryHelper::get($p);
                $children       = KunenaCategoryHelper::getChildren($p, $levels, $params);

                if ($params['action'] == 'topic.create') {
                    $channels_local = $category->getChannels();

                    if (empty($children) && !isset($channels_local[$category->id])) {
                        $category = KunenaCategoryHelper::get();
                    }

                    foreach ($channels_local as $id => $channel) {
                        if (!$id || $category->id == $id || isset($children[$id]) || !$channel->isAuthorised($action)) {
                            unset($channels_local[$id]);
                        }
                    }
                }

                $categories += $category->id > 0 ? [$category->id => $category] + $children : $children;

                if (!empty($channels_local)) {
                    $channels += $channels_local;
                }
            }

            if ($hide_lonely && \count($categories) + \count($channels) <= 1) {
                return false;
            }
        }

        if (!\is_array($options)) {
            $options = [];
        }

        if ($selected === false || $selected === null) {
            $selected = [];
        } elseif (!\is_array($selected)) {
            $selected = [(string) $selected];
        }

        if ($topleveltxt) {
            $me        = KunenaUserHelper::getMyself();
            $disabled  = ($action == 'admin' && !$me->isAdmin());
            $options[] = HTMLHelper::_('select.option', '0', Text::_($topleveltxt), 'value', 'text', $disabled);

            if ($preselect && empty($selected) && !$disabled) {
                $selected[] = 0;
            }

            $toplevel = 1;
        } else {
            // The level of the parent of the list (it is a list of parents by now: the empty category of an array had the level 0,
            // so the categories under a parent kept the dashes of their whole depth).
            $toplevel = -KunenaCategoryHelper::get(\is_array($parent) ? (int) reset($parent) : (int) $parent)->level;
        }

        foreach ($categories as $category) {
            $disabled = !$category->isAuthorised($action) || (!$sections && $category->isSection());

            if ($preselect && empty($selected) && !$disabled) {
                $selected[] = $category->id;
            }

            $options[] = HTMLHelper::_('select.option', $category->id, str_repeat('- ', $category->level + $toplevel) . ' ' . $category->name, 'value', 'text', $disabled);
        }

        foreach ($channels as $category) {
            if ($preselect && empty($selected)) {
                $selected[] = $category->id;
            }

            $options[] = HTMLHelper::_('select.option', $category->id, '+ ' . $category->getParent()->name . ' / ' . $category->name, 'value', 'text', false);
        }

        reset($options);

        if ($returnOptions) {
            return $options;
        }

        if (\is_array($attribs)) {
            $attribs = ArrayHelper::toString($attribs);
        }

        $id = $name;

        if ($idtag) {
            $id = $idtag;
        }

        $id = str_replace('[', '', $id);
        $id = str_replace(']', '', $id);

        $html = '';

        if (!empty($options)) {
            $html .= '<select name="' . $name . '" id="' . $id . '" ' . $attribs . '>';
            $html .= HTMLHelper::_('select.options', $options, $key, $text, $selected, $translate);
            $html .= '</select>';
        }

        return $html;
    }

    /**
     * The forum jump: a list which has only "Forum top" and the chosen category, and the address of all its options, which
     * forumjump.js loads when the list comes near the screen or is used. The whole forum was in the list of every page (504 options
     * on a forum of 500 categories, twice on some pages); without JavaScript "Go" opens the index, which lists every category.
     *
     * @param   int     $selected  The chosen category (0: none).
     * @param   string  $attribs   The attributes of the list.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public static function jumplist(int $selected = 0, string $attribs = ''): string
    {
        $options  = [HTMLHelper::_('select.option', '0', Text::_('COM_KUNENA_FORUM_TOP'))];
        $category = $selected ? KunenaCategoryHelper::get($selected) : null;

        if ($category && $category->exists() && $category->isAuthorised('read')) {
            $options[] = HTMLHelper::_('select.option', $category->id, $category->name);
        } else {
            $selected = 0;
        }

        $url = KunenaRoute::_('index.php?option=com_kunena&view=category&task=jumpoptions&format=json', false);

        return '<select name="catid" id="catid" ' . $attribs . ' data-kunena-jump="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . HTMLHelper::_('select.options', $options, 'value', 'text', [(string) $selected])
            . '</select>';
    }

    /**
     * The options of the forum jump after "Forum top" (see jumplist()): the sections and the categories which the user may read.
     *
     * @return  array  [value, text, disabled] of each option.
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public static function jumpOptions(): array
    {
        $options = (array) self::categorylist('catid', 0, [], ['sections' => 1, 'catid' => 0, 'preselect' => false, 'return_options' => 1]);

        return array_map(static fn ($option) => [(string) $option->value, html_entity_decode((string) $option->text, ENT_QUOTES, 'UTF-8'), !empty($option->disable)], $options);
    }

    /**
     * Creates link pointing to a Kunena page
     *
     * @param   mixed   $uri         Kunena URI, either as string, Joomla\CMS\Uri\Uri or array
     * @param   string  $content     content
     * @param   string  $title       Link title
     * @param   string  $class       Link class
     * @param   string  $rel         Link relationship, see: http://www.w3.org/TR/html401/types.html#type-links
     * @param   mixed   $attributes  Tag attributes as: 'accesskey="a" lang="en"' or array('accesskey'=>'a',
     *                               'lang'=>'en')
     *
     * @return  string
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function link($uri, string $content, $title = '', $class = '', $rel = '', $attributes = ''): string
    {
        if (!empty($uri)) {
            if (\is_string($uri) && $uri[0] == '/') {
                $list['href'] = $uri;
            } else {
                $list['href'] = KunenaRoute::_($uri);
            }
        } else {
            $list['href'] = KunenaRoute::_($uri);
        }

        if ($title) {
            $list['title'] = htmlspecialchars($title);
        }

        if ($class) {
            $list['class'] = htmlspecialchars($class);
        }

        if ($rel) {
            $list['rel'] = htmlspecialchars($rel);
        }

        if (\is_array($attributes)) {
            $list += $attributes;
        }

        // Parse attributes
        $attr = [];

        foreach ($list as $key => $value) {
            $attr[] = "{$key}=\"{$value}\"";
        }

        if (!empty($attributes) && !\is_array($attributes)) {
            $attr[] = (string) $attributes;
        }

        $attributes = implode(' ', $attr);

        return "<a {$attributes}>{$content}</a>";
    }

    /**
     * @param   string       $name         name
     * @param   mixed        $options      options
     * @param   array        $selected     selected
     * @param   string|null  $class_input  input
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public static function checklist(string $name, $options, $selected = [], $class_input = null): string
    {
        if ($selected !== true && !\is_array($selected)) {
            $selected = (array) $selected;
        }

        $html   = [];
        $html[] = '<ul class="checklist list-unstyled">';

        foreach ($options as $item) {
            // Set up the variable attributes.
            $eid     = "checklist_{$name}_{$item}";
            $checked = $selected === true || \in_array($item, $selected) ? ' checked="checked"' : '';

            // Build the HTML for the item.
            $html[] = '	<li class="form-check">';
            $html[] = '		<input type="checkbox" name="' . $name . '[]" value="' . $item . '" id="' . $eid . '" class="form-check-input ' . $class_input . '"';
            $html[] = '			' . $checked . ' />';
            $html[] = '		<label class="form-check-label" for="' . $eid . '">';
            $html[] = '			' . $item;
            $html[] = '		</label>';
            $html[] = '	</li>';
        }

        $html[] = '</ul>';

        if ($selected === true) {
            $html[] = '<input type="hidden" name="' . $name . '_all" value="' . implode(',', $options) . '" />';
        }

        return implode("\n", $html);
    }

    /**
     * Method to convert bytes to formatted units
     *
     * @param   integer   $bytes  The bytes that need to be converted to formatted units
     * @param   integer   $round  The number of decimals
     *
     * @return  string
     *
     * @since   Kunena 6.4.3
     */
    public static function formatfilesize(int $bytes, int $round = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i     = 0;

        while ($bytes >= 1024 && $i < \count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, $round) . ' ' . Text::_('COM_KUNENA_USER_ATTACHMENT_FILE_WEIGHT_' . $units[$i]);
    }
}
