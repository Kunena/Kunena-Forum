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
 * The moderators of an upgraded forum get the reports by e-mail as before. Kunena 8.0 has the option "E-mail to moderators for reports", off by
 * default; before it every report was mailed. Without the option and without a plugin for the reports, a report of an upgraded forum was refused.
 *
 * A forum which never had the option gets 1, also when its settings have a value: an earlier step of this same update stored the default there
 * (a save of the configuration stores all the options). A forum which had the option already keeps its choice.
 *
 * @param   mixed  $parent  The installer.
 *
 * @return  array
 *
 * @throws  Exception
 * @since   Kunena 8.0
 */
function kunena_800_2026_12_27_keep_report_mail_of_upgraded_forum($parent)
{
    $name = Text::_('COM_KUNENA_A_REPORT_MAIL');
    $db   = Factory::getContainer()->get('DatabaseDriver');

    // The versions which the site had are in #__kunena_version (the package writes the new one after this step); a site which runs
    // from a git checkout has the placeholder of the version there, which is no version.
    $versions = (array) $db->setQuery(
        $db->createQuery()->select($db->quoteName('version'))->from($db->quoteName('#__kunena_version'))
    )->loadColumn();

    $versions = array_filter($versions, static fn ($version): bool => (bool) preg_match('/^\d/', (string) $version));
    $older    = array_filter($versions, static fn ($version): bool => version_compare(strtolower((string) $version), '7.2.0-dev', '<'));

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
    if (!\is_array($params) || (\count($older) < \count($versions) && \array_key_exists('reportMail', $params))) {
        return ['action' => '', 'name' => $name, 'success' => true];
    }

    $params['reportMail'] = '1';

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
