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
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\User\KunenaUserSocials;

/**
 * Handle the data by group of 100 lines
 *
 * @param   array    $array    The rows.
 * @param   integer  $numRows  The number of rows.
 * @param   integer  $size     The size of a group.
 *
 * @return  array  The first group.
 *
 * @since   Kunena 6.4.0
 */
function chunk($array, $numRows, $size)
{
    $result = [];
    for ($i = 0; $i < $numRows; $i += $size) {
        $result[] = \array_slice($array, $i, $size);
    }

    return $result['0'];
}

/**
 * @param   mixed  $parent  The installer.
 *
 * @return  array
 *
 * @throws  Exception
 * @since   Kunena 6.4.0
 */
function kunena_640_2024_11_02_move_users_socials($parent)
{
    $db     = Factory::getContainer()->get('DatabaseDriver');

    // Check if some columns of socials are missing in the table #__kunena_users
    $db->setQuery("SHOW COLUMNS FROM `#__kunena_users`");
    $columnsKunenaUsers = $db->loadObjectList();

    $columsSocialsByDefault = ['x_social', 'facebook', 'myspace', 'linkedin', 'linkedin_company', 'digg', 'skype', 'yim', 'google', 'github', 'microsoft', 'blogspot', 'flickr', 'bebo', 'instagram', 'qqsocial', 'qzone', 'weibo', 'wechat', 'vk', 'telegram', 'apple', 'vimeo', 'whatsapp', 'youtube', 'ok', 'pinterest', 'reddit', 'bluesky_app'];
    $columsToAvoid          = ['userid', 'status', 'status_text', 'view', 'signature', 'moderator', 'banned', 'ordering', 'posts', 'avatar', 'timestamp', 'karma', 'group_id', 'uhits', 'personalText', 'gender', 'birthdate', 'location', 'websitename', 'websiteurl', 'rank', 'hideEmail', 'showOnline', 'canSubscribe', 'userListtime', 'thankyou', 'ip', 'socials'];
    $columsSocialsInTable   = [];

    foreach ($columnsKunenaUsers as $column) {
        if (array_search($column->Field, $columsToAvoid) === false) {
            $columsSocialsInTable[] = $column->Field;
        }
    }

    if (\count($columsSocialsInTable) > 0) {
        $listSocialsColumns = $columsSocialsInTable;
    } else {
        $listSocialsColumns = $columsSocialsByDefault;
    }

    // Get the number of lines in table #__kunena_users: all the users. Only the users without a ban date were moved, so the
    // socials of a user who was ever banned were lost when the next step removed the columns.
    $query  = $db->createQuery()
        ->select(['userid', 'banned'])
        ->from($db->quoteName('#__kunena_users'));

    $db->setQuery($query);
    $db->execute();
    $numRows = $db->getNumRows();

    if ($numRows > 0) {
        $listSocialsColumns[] = 'userid';

        $query  = $db->createQuery()
            ->select($db->quoteName($listSocialsColumns))
            ->from($db->quoteName('#__kunena_users'));

        $db->setQuery($query);
        $db->execute();
        $dataResults = (array) $db->loadAssocList();

        // Every user: chunk() gave the first 100 rows only, so the socials of the other users were lost.
        foreach ($dataResults as $line) {
            $result  = ArrayHelper::toObject($line);
            $socials = KunenaUserSocials::getInstance($result->userid, false);

            foreach ($columsSocialsByDefault as $socialColumn) {
                // Not the websites which are shut down (Skype, Yahoo, Google+, Bebo): Kunena has no provider for them any more, and the
                // error stopped the loop at the first user who had one. The next step removes the columns, so all the users after him
                // lost their social websites.
                if (!empty($result->{$socialColumn}) && \is_object($socials->{$socialColumn} ?? null)) {
                    $socials->{$socialColumn}->value = $result->{$socialColumn};
                }
            }

            $socials->save();
        }
    }

    return ['action' => '', 'name' => Text::_('COM_KUNENA_INSTALL_640_UPDATE_USERS_SOCIALS'), 'success' => true];
}
