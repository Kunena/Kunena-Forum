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

/**
 * The new users of an upgraded forum show their birthdate as before. Kunena 8.0 Beta 2 has the option "Display Age Or Birthdate (New
 * Users)" with the birthday as its default (config.xml); before it every new profile showed the full birthdate (1). The profiles
 * which are there are not changed.
 *
 * A forum which never had the option gets 1, also when its settings have a value: an earlier step of this same update stored the
 * default there (a save of the configuration stores all the options). A forum which had the option already keeps its choice: the
 * block of 8.0 runs again on each update of a pre-release of 8.0.
 *
 * The settings are read from the database, not from the cache of the components of Joomla: the upgrade of a Kunena 6 converts the
 * configuration to the settings earlier in the same request.
 *
 * @param   mixed  $parent  The installer.
 *
 * @return  array
 *
 * @throws  Exception
 * @since   Kunena 8.0
 */
function kunena_800_2026_12_20_keep_birthdate_display_of_upgraded_forum($parent)
{
    $name = Text::_('COM_KUNENA_INSTALL_800_KEEP_BIRTHDATE_DISPLAY');
    $db   = Factory::getContainer()->get('DatabaseDriver');

    // The versions which the site had are in #__kunena_version (the package writes the new one after this step); a site which runs
    // from a git checkout has the placeholder of the version there, which is no version.
    $versions = (array) $db->setQuery(
        $db->createQuery()->select($db->quoteName('version'))->from($db->quoteName('#__kunena_version'))
    )->loadColumn();

    $versions = array_filter($versions, static fn ($version): bool => (bool) preg_match('/^\d/', (string) $version));
    $older    = array_filter($versions, static fn ($version): bool => version_compare(strtolower((string) $version), '8.0.0-beta2-dev', '<'));

    if ($older === []) {
        return ['action' => '', 'name' => $name, 'success' => true];
    }

    $query = $db->createQuery()
        ->select($db->quoteName(['extension_id', 'params']))
        ->from($db->quoteName('#__extensions'))
        ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
        ->where($db->quoteName('element') . ' = ' . $db->quote('com_kunena'));
    $row = $db->setQuery($query)->loadObject();

    if (!$row) {
        return ['action' => '', 'name' => $name, 'success' => true];
    }

    $params = json_decode((string) $row->params ?: '{}', true);

    // With a version which has the option, a stored value is the choice of the forum.
    if (!\is_array($params) || (\count($older) < \count($versions) && \array_key_exists('defaultDisplayAgeBirthdate', $params))) {
        return ['action' => '', 'name' => $name, 'success' => true];
    }

    $params['defaultDisplayAgeBirthdate'] = '1';

    $json = json_encode($params);
    $id   = (int) $row->extension_id;

    $query = $db->createQuery()
        ->update($db->quoteName('#__extensions'))
        ->set($db->quoteName('params') . ' = :params')
        ->where($db->quoteName('extension_id') . ' = :id')
        ->bind(':params', $json)
        ->bind(':id', $id, ParameterType::INTEGER);
    $db->setQuery($query)->execute();

    // The configuration of this request is read again with the option.
    KunenaConfig::getInstance()->reset();

    return ['action' => '', 'name' => $name, 'success' => true];
}
