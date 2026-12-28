<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Field
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Field;

\defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Form\Field\CategoryListField;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;

/**
 * Kunenacategorylist field.
 *
 * @since  Kunena 6.0
 */
class KunenacategorylistField extends ListField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  Kunena 6.0
     */
    protected $type = 'KunenacategoryList';

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function getInput(): string
    {
        if (!class_exists('Kunena\Forum\Libraries\Forum\KunenaForum') || !KunenaForum::installed()) {
            echo '<a href="' . Route::_('index.php?option=com_kunena') . '">PLEASE COMPLETE KUNENA INSTALLATION</a>';

            return '';
        }

        if ($this->element['return_options'] && $this->element['return_options'] == 'true') {
            return parent::getInput();
        }

        Factory::getApplication()->bootComponent('com_kunena');
        KunenaFactory::loadLanguage('com_kunena');

        $size  = $this->element['size'];
        $class = $this->element['class'];

        $attribs = '';

        if ($size) {
            $attribs .= ' size="' . $size . '"';
        } else {
            $attribs .= ' size="5"';
        }

        if ($class) {
            $attribs .= ' class="' . $class . '"';
        } else {
            $attribs .= ' class="inputbox form-control"';
        }

        if (!empty($this->element['multiple'])) {
            $attribs .= ' multiple="multiple"';
        }

        // Get the field options.
        $options = array_merge($this->getOptions(), $this->getHiddenChoices());

        return HTMLHelper::_('kunenaforum.categorylist', $this->name, 0, $options, $this->element, $attribs, 'value', 'text', $this->value);
    }

    /**
     * The chosen categories which are not in the list, because they (or a section above them) are not published at the moment. Without an option the browser
     * does not send them: the next save of the menu item or the plugin lost them, a menu item with no category left showed the whole forum, and one which hides
     * a category showed it again.
     *
     * @return  array  The field option objects.
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    private function getHiddenChoices(): array
    {
        $chosen = array_filter(array_map('intval', (array) $this->value));

        if (!$chosen) {
            return [];
        }

        $params  = ((array) $this->element->attributes())['@attributes'] ?? [];
        $listed  = HTMLHelper::_('kunenaforum.categorylist', $this->name, 0, [], ['return_options' => 1] + $params);
        $listed  = array_map(static fn ($option): int => (int) $option->value, \is_array($listed) ? $listed : []);
        $options = [];

        foreach (array_diff($chosen, $listed) as $id) {
            $category = KunenaCategoryHelper::get($id);

            if ($category->exists()) {
                $options[] = HTMLHelper::_('select.option', $id, CategoryListField::hiddenChoice($category));
            }
        }

        return $options;
    }

    /**
     * Method to get the field options.
     *
     * @return  array  The field option objects.
     *
     * @since   Kunena 6.0
     */
    protected function getOptions(): array
    {
        // Initialize variables.
        $options = [];

        if ($this->element['return_options'] && $this->element['return_options'] == 'true') {
            $options = parent::getOptions();

            return HTMLHelper::_('kunenaforum.categorylist', $this->name, 0, $options, $this->element, '', 'value', 'text', $this->value);
        }

        foreach ($this->element->children() as $option) {
            // Only add <option /> elements.
            if ($option->getName() != 'option') {
                continue;
            }

            // Create a new option object based on the <option /> element.
            $tmp = HTMLHelper::_('select.option', (string) $option['value'], Text::alt(trim((string) $option), preg_replace('/[^a-zA-Z0-9_\-]/', '_', $this->fieldname)), 'value', 'text', ((string) $option['disabled'] == 'true'));

            // Set some option attributes.
            $tmp->class = (string) $option['class'];

            // Set some JavaScript option attributes.
            $tmp->onclick = (string) $option['onclick'];

            // Add the option object to the result set.
            $options[] = $tmp;
        }

        reset($options);

        return $options;
    }
}
