<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Factory\KunenaFactory;

$user              = $this->user;
$avatar            = $user->getAvatarImage($this->ktemplate->params->get('avatarType'), 'thumb');
$show              = $this->config->showUserStats;
$optional_username = $this->ktemplate->params->get('optional_username');

$canseekarma = false;

if ($this->config->showKarma) {
    $canseekarma = $user->canSeeKarma();
}

// The rank is a statistic of the user ("Show User Statistics": the posts and the type of the user), as the profile and its summary
// show it: the box of the messages showed it with the option off.
$rankImage    = $show ? $user->getRank($this->category_id, 'image') : null;
$rankTitle    = $show ? $user->getRank($this->category_id, 'title') : null;
$personalText = $user->getPersonalText();
?>
<div class="container">
    <div class="row">
        <div class="col-6 col-md-2">
            <ul class="unstyled center profilebox">
                <li>
                    <strong><?php echo $user->getLink(null, null, '', '', null, $this->category_id); ?></strong>
                </li>

                <?php if ($optional_username) :
                    ?>
                <li>
                    [<?php echo $user->getLinkNoStyle('', '', 'kpost-username-optional') ?>]
                </li>
                <?php endif; ?>

                <?php if ($avatar) :
                    ?>
                <li>
                    <?php echo $user->getLink($avatar, null, '', '', null, 0, $this->config->avatarEdit); ?>
                </li>
                    <?php if (isset($this->topic_starter) && $this->topic_starter) :
                        ?>
                <span class="d-none d-lg-block topic-starter"><?php echo Text::_('COM_KUNENA_TOPIC_AUTHOR') ?></span>
                    <?php endif; ?>

                    <?php // If (!$this->topic_starter && $user->isModerator()) :
                    ?><!--
                    <span class="topic-moderator"><?php // Echo Text::_('COM_KUNENA_MODERATOR')
                    ?></span>
                --><?php // Endif;  ?>

                <?php endif; ?>
                <?php
                if ($user->exists() && $this->config->userStatus) :
                    ?>
                    <li>
                    <?php echo $this->subLayout('User/Item/Status')->set('user', $user); ?>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
        <div class="col-6 col-md-2">
            <br>
            <ul class="profilebox center">
                <?php if (!empty($rankTitle)) :
                    ?>
                <li>
                    <?php echo $this->escape($rankTitle); ?>
                </li>
                <?php endif; ?>

                <?php if (!empty($rankImage)) :
                    ?>
                <li>
                    <?php echo $rankImage; ?>
                </li>
                <?php endif; ?>

                <?php if (!empty($personalText)) :
                    ?>
                <li>
                    <?php echo $personalText; ?>
                </li>
                <?php endif; ?>
            </ul>
        </div>
        <div class="col-6 col-md-2">
            <br>
            <?php if ($user->posts >= 1) :
                ?>
            <li>
                <strong> <?php echo Text::_('COM_KUNENA_POSTS'); ?> </strong>
                <span> <?php echo Text::sprintf((int) $user->posts); ?> </span>
            </li>
            <?php endif; ?>

            <?php if ($canseekarma && $this->config->showKarma) :
                if ($user->karma > 0) :
                    $karmanumber = $user->karma;
                else :
                    $karmanumber = '';
                endif; ?>
            <li>
                <strong> <?php echo Text::_('COM_KUNENA_KARMA'); ?>: <?php echo $karmanumber; ?></strong>
                <span>
                    <?php echo $this->subLayout('Widget/Karma')->set('topicicontype', $this->ktemplate->params->get('topicicontype'))->set('userid', $user->userid)->set('karmatype', 'karmadown') . $this->subLayout('Widget/Karma')->set('topicicontype', KunenaFactory::getTemplate()->params->get('topicicontype'))->set('userid', $user->userid)->set('karmatype', 'karmaup'); ?> 
                </span>
            </li>
            <?php endif; ?>

            <?php if ($show && isset($user->thankyou) && $this->config->showThankYou) :
                ?>
            <li>
                <strong> <?php echo Text::_('COM_KUNENA_THANK_YOU_RECEIVED'); ?>:</strong>
                <span> <?php echo Text::sprintf((int) $user->thankyou); ?> </span>
            </li>
            <?php endif; ?>
            <?php
            if (isset($user->points)) :
                ?>
                <li>
                    <strong> <?php echo Text::_('COM_KUNENA_AUP_POINTS'); ?> </strong>
                    <span> <?php echo (int) $user->points; ?> </span>
                </li>
            <?php endif; ?>
                <?php
                if ($show && !empty($user->medals)) :
                    ?>
            <li>
                    <?php echo implode(' ', $user->medals); ?>
            </li>
                <?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <br>
            <li>
                <strong> <?php echo Text::_('COM_KUNENA_MYPROFILE_GENDER'); ?>:</strong>
                <span> <?php echo $user->getGender(); ?> </span>
            </li>
            <li>
                <?php if ($user->showsBirthdate()) : ?>
                    <strong> <?php echo Text::_('COM_KUNENA_MYPROFILE_BIRTHDATE'); ?>:</strong>
                    <span> <?php echo (!empty($user->birthdate) && $user->birthdate != '1000-01-01') ? KunenaDate::getInstance($user->birthdate)->toSpan('date', 'ago', 'utc') : ''; ?> </span>
                <?php else : ?>
                    <strong> <?php echo Text::_('COM_KUNENA_AGE'); ?>:</strong>
                    <span> <?php echo $user->getAge() !== null ? (int) $user->getAge() : ''; ?> </span>
                <?php endif; ?>
            </li>
            <?php echo $this->subLayout('Widget/Module')->set('position', 'kunena_profile_horizontal'); ?>
            <?php echo $this->subLayout('Widget/Module')->set('position', 'kunena_profile_horizontal_' . $user->userid); ?>
            <?php echo $this->subLayout('Widget/Module')->set('position', 'kunena_profile_horizontal_' . $user->rank); ?>
        </div>
    </div>
</div>


