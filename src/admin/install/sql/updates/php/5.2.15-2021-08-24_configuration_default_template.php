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

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Factory\KunenaFactory;

// Kunena 6.0.0: Set Aurelia as default template in config when update
/**
 * @param   string  $parent  parent
 *
 * @return  array
 *
 * @throws  Exception
 * @since   Kunena 6.0
 */
function kunena_5215_2021_08_24_configuration_default_template($parent)
{
    $config = KunenaFactory::getConfig();

    if (isset($config->template)) {
        if (\in_array($config->template, ['crypsis', 'crypsisb3', 'crypsisb4', 'blue_eagle5'])) {
            // KunenaConfig has no set(): a value is written as a property (__set()).
            $config->template = 'aurelia';
        }
    }

    // Save configuration
    $config->save();

    return ['action' => '', 'name' => Text::_('COM_KUNENA_INSTALL_5215_SET_AURELIA_AS_DEFAULT_IN_CONFIGURATION'), 'success' => true];
}
