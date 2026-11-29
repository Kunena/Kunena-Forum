<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Statistics
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;

?>

<?php if (!empty($this->onlineList)) : ?>
    <div id="whoisonlinelist">
        <?php
        $onlinelist = [];

        foreach ($this->onlineList as $user) {
            $avatar       = $user->getAvatarImage(KunenaFactory::getTemplate()->params->get('avatarType') . ' ', 20, 20);
            $onlinelist[] = '<span class="kwho-member" data-kwho-role="' . $user->getType(0, true) . '">' . ($user->getLink($avatar, null, '', '', null, 0, KunenaConfig::getInstance()->avatarEdit) . $user->getLink()) . '</span>';
        }
        ?>
        <?php echo implode('<span class="kwho-comma">, </span>', $onlinelist); ?>
    </div>
<?php endif; ?>

<?php if (!empty($this->hiddenList)) : ?>
    <div id="whoisonlinelist">
        <span><?php echo Text::_('COM_KUNENA_HIDDEN_USERS'); ?>:</span>

        <?php
        $hiddenlist = [];

        foreach ($this->hiddenList as $user) {
            $avatar       = $user->getAvatarImage(KunenaFactory::getTemplate()->params->get('avatarType') . ' ', 20, 20);
            $hiddenlist[] = '<span class="kwho-member" data-kwho-role="' . $user->getType(0, true) . '">' . ($user->getLink($avatar, null, '', '', null, 0, KunenaConfig::getInstance()->avatarEdit) . $user->getLink()) . '</span>';
        }
        ?>
        <?php echo implode('<span class="kwho-comma">, </span>', $hiddenlist); ?>
    </div>
<?php endif; ?>
