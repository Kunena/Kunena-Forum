<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      File
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https: //www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Form\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

/**
 * CategoryListField
 *
 * @since 7.0.0
 */
class CategoryListField extends ListField
{
    /**
     * The form field type.
     *
     * @var    string
     */
    public $type = 'CategoryList';

    /**
     * Method to get the field options.
     *
     * @return  array  The field option objects.
     * @since   1.0.0
     */
    protected function getOptions(): array
    {
        $sections  = isset($this->element['sections']) ? (string) $this->element['sections'] : 0;
        $action    = isset($this->element['action']) ? (string) $this->element['action'] : 'read';
        $select    = isset($this->element['select']) ? (string) $this->element['select'] : '';
        $params    = [
            'sections'       => (bool) $sections,
            'action'         => $action,
            'return_options' => 1,
        ];

        if (!empty($select)) {
            $selectOption = [HTMLHelper::_('select.option', 0, Text::_($select))];
        } else {
            $selectOption = [];
        }

        $options = HTMLHelper::_('kunenaforum.categorylist', 'cfg_latestCategory[]', 0, $selectOption, $params);

        // A chosen category which is not published (or its section is not) is not in the list: without an option it was lost at the next save of
        // the form, although nobody had changed it ("RSS Excluded Categories" of the configuration).
        $listed = array_map(static fn ($option): int => (int) $option->value, $options);

        foreach (array_diff(array_filter(array_map('intval', (array) $this->value)), $listed) as $id) {
            $category = KunenaCategoryHelper::get($id);

            if ($category->exists()) {
                $options[] = HTMLHelper::_('select.option', $id, self::hiddenChoice($category));
            }
        }

        return $options;
    }

    /**
     * The text of a chosen category which the list of a form leaves out: it is not published, or the administrator may not read it (the access level "Guest").
     *
     * @param   KunenaCategory  $category  The category.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function hiddenChoice(KunenaCategory $category): string
    {
        for ($parent = $category; $parent->exists(); $parent = $parent->getParent()) {
            if ((int) $parent->published !== 1) {
                return $category->name . ' (' . Text::_('JUNPUBLISHED') . ')';
            }
        }

        return (string) $category->name;
    }
}
