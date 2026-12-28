<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Filesystem\Folder;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use RuntimeException;

/**
 * Smiley Model for Kunena
 *
 * @since 3.0
 */
class SmileyModel extends AdminModel
{
    use RefusedFormTrait;

    /**
     * The component of the model. Joomla reads it from the namespace of the class (what follows "\Component\"), which the namespace
     * of Kunena has not: it made "com_m" of it.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_kunena';

    /**
     * @inheritDoc
     *
     * @param   array    $data      data
     * @param   boolean  $loadData  load data
     *
     * @return false  This model has no form.
     *
     * @since  Kunena 6.0
     */
    public function getForm($data = [], $loadData = true)
    {
        // No form: this model does not use one (the method is kept for the callers of getForm()).
        return false;
    }

    /**
     * @return  mixed
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getSmileysPaths()
    {
        $template = KunenaFactory::getTemplate();

        $selected = $this->getSmiley();

        $smileyPath = $template->getSmileyPath();
        $files1     = (array) Folder::Files(JPATH_SITE . '/' . $smileyPath, false, false, false, ['index.php', 'index.html']);
        $files1     = (array) array_flip($files1);

        foreach ($files1 as $key => &$path) {
            $path = $smileyPath . $key;
        }
        unset($path);

        $smileyPath = 'media/kunena/emoticons/';
        $files2     = (array) Folder::Files(JPATH_SITE . '/' . $smileyPath, false, false, false, ['index.php', 'index.html']);
        $files2     = (array) array_flip($files2);

        foreach ($files2 as $key => &$path) {
            $path = $smileyPath . $key;
        }
        unset($path);

        $smileyImages = $files1 + $files2;

        // An image whose file is gone stays chosen: the list had no such entry, the browser showed its first image, and a save of another
        // field stored that one.
        if ((string) ($selected->location ?? '') !== '' && !isset($smileyImages[$selected->location])) {
            $smileyImages[$selected->location] = $smileyPath . $selected->location;
        }

        ksort($smileyImages);

        $smileyList = [];

        foreach ($smileyImages as $file => $path) {
            $smileyList[] = HTMLHelper::_('select.option', $path, $file);
        }

        return HTMLHelper::_('select.genericlist', $smileyList, 'smiley_url', 'class="inputbox form-select"', 'value', 'text', !empty($selected->location) ? $smileyImages[$selected->location] : '');
    }

    /**
     * @return  mixed|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getSmiley()
    {
        $db = $this->getDatabase();

        $id = $this->getState($this->getName() . '.id');

        // As typed, after a save which was refused.
        if ($refused = $this->getRefused('com_kunena.edit.smiley.data', (int) $id)) {
            return $refused;
        }

        if ($id) {
            $query = $db->createQuery();
            $query->select('*')
                ->from($db->quoteName('#__kunena_smileys'))
                ->where('id = ' . $db->quote($id));
            $db->setQuery($query);

            try {
                $selected = $db->loadObject();
            } catch (RuntimeException $e) {
                Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');

                return;
            }

            return $selected;
        }

        return;
    }

    /**
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string|null  $ordering   ordering
     * @param   string|null  $direction  direction
     *
     * @return  void
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        $value = Factory::getApplication()->getInput()->getInt('id');
        $this->setState($this->getName() . '.id', $value);
        $this->setState('item.id', $value);
    }
}
