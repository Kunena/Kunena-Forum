<?php

/**
 * Kunena Component
 *
 * @package        Kunena.Installer
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Tools\KunenaSettingsSnapshot;

/**
 * The saved numbers of the settings go into the range of their fields. The fields of the numbers have a range since 8.0, and the
 * save checks every field with it: a value saved before (an edit time of an hour, an image size of 80000) blocked every save of
 * the settings, also on the options page of Joomla (the page of Kunena shows such a value at the end of the range). A value above
 * the maximum is the maximum, one below the minimum becomes the minimum, a text in a number field is removed (the default of the field).
 * And the numbering of the posts of 6.4 gets the name which it has now.
 *
 * @param   mixed  $parent  The installer.
 *
 * @return  array
 *
 * @throws  Exception
 * @since   Kunena 8.0
 */
function kunena_800_2026_11_29_settings_in_range($parent)
{
    $name   = Text::_('COM_KUNENA_INSTALL_800_SETTINGS_IN_RANGE');
    $db     = Factory::getContainer()->get('DatabaseDriver');
    $ranges = KunenaSettingsSnapshot::rangesOf(JPATH_ADMINISTRATOR . '/components/com_kunena/config.xml');

    $query = $db->createQuery()
        ->select($db->quoteName(['extension_id', 'params']))
        ->from($db->quoteName('#__extensions'))
        ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
        ->where($db->quoteName('element') . ' = ' . $db->quote('com_kunena'));
    $row = $db->setQuery($query)->loadObject();

    $params = $row ? json_decode((string) $row->params ?: '{}', true) : null;

    if (!\is_array($params) || !$ranges) {
        return ['action' => '', 'name' => $name, 'success' => true];
    }

    $changed = false;

    // The numbers #1, #2, #3 of the posts had another name in 6.4: the settings showed the numbers of the messages, and the next save used them.
    if (($params['orderingSystem'] ?? '') === 'replyid') {
        $params['orderingSystem'] = 'lastpost';
        $changed                  = true;
    }

    foreach ($ranges as $option => [$min, $max]) {
        if (!\array_key_exists($option, $params) || ($min === null && $max === null) || KunenaSettingsSnapshot::inRange($params[$option], [$min, $max])) {
            continue;
        }

        $value = $params[$option];

        if (!\is_scalar($value) || !is_numeric((string) $value)) {
            unset($params[$option]);
        } else {
            $params[$option] = (string) ($min !== null && $value + 0 < $min ? $min + 0 : $max + 0);
        }

        $changed = true;
    }

    if ($changed) {
        $json = json_encode($params);
        $id   = (int) $row->extension_id;

        $query = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = :params')
            ->where($db->quoteName('extension_id') . ' = :id')
            ->bind(':params', $json)
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        // The configuration of this request is read again with the values in range.
        KunenaConfig::getInstance()->reset();
    }

    return ['action' => '', 'name' => $name, 'success' => true];
}
