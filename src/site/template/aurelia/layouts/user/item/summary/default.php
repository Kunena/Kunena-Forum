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

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Html\KunenaMap;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserBadges;

?>
<div class="clearfix"></div>
<div class="row">
    <div class="col-md-3">
        <div class="center kwho-<?php echo $this->profile->getType(0, true); ?>">
            <?php echo $this->profile->getLink($this->avatar, Text::sprintf('COM_KUNENA_VIEW_USER_LINK_TITLE', $this->profile->getName()), '', '', KunenaTemplate::getInstance()->tooltips(), null, $this->config->avatarEdit); ?>
        </div>

        <?php if ($this->config->userStatus) :
            ?>
            <div class="center">
                <strong><?php echo $this->subLayout('User/Item/Status')->set('user', $this->profile); ?></strong>
            </div>
        <?php endif; ?>

        <ul class="list-group list-group-flush">
            <li class="list-group-item">
                <strong><?php echo Text::_('COM_KUNENA_USERTYPE'); ?>:</strong>
                <span class="<?php echo $this->profile->getType(0, true); ?>"><?php echo Text::_($this->profile->getType()); ?></span>
            </li>

            <?php if ($this->banInfo && $this->banInfo->reason_public) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_BANINFO'); ?>:</strong>
                    <span><?php echo $this->escape($this->banInfo->reason_public); ?></span>
                </li>
            <?php endif ?>

            <?php $userBadges = KunenaUserBadges::render($this->profile); ?>
            <?php if ($userBadges !== '') : ?>
                <li class="list-group-item">
                    <?php echo $userBadges; ?>
                </li>
            <?php endif; ?>

            <?php $rankImage = $this->profile->getRank(0, 'image'); ?>
            <?php $rankTitle = $this->profile->getRank(0, 'title'); ?>
            <?php if ($this->config->showUserStats && $this->config->showRanking) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_RANK'); ?>:</strong>
                    <span>
                            <?php echo $this->escape($rankTitle); ?>
                            <?php echo $rankImage; ?>
                        </span>
                    <?php $rankChoices = $this->rankChoices(); ?>
                    <?php if ($rankChoices) : ?>
                        <?php // The change of the rank opens with a small button beside the rank (no JavaScript needed). ?>
                        <details class="krank-edit">
                            <summary class="btn btn-outline-secondary btn-sm" title="<?php echo $this->escape(Text::_('COM_KUNENA_USER_RANK_CHANGE_LABEL')); ?>"
                                     aria-label="<?php echo $this->escape(Text::_('COM_KUNENA_USER_RANK_CHANGE_LABEL')); ?>"><?php echo KunenaIcons::pencil(); ?></summary>
                            <form action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=user&task=changerank'); ?>"
                                  method="post" class="d-flex flex-wrap gap-1">
                                <input type="hidden" name="userid" value="<?php echo (int) $this->profile->userid; ?>"/>
                                <select name="rank" class="form-select form-select-sm"
                                        aria-label="<?php echo Text::_('COM_KUNENA_USER_RANK_CHANGE_LABEL'); ?>">
                                    <?php foreach ($rankChoices as $rankId => $rankText) : ?>
                                        <option value="<?php echo (int) $rankId; ?>"<?php echo (int) $rankId === (int) $this->profile->rank ? ' selected="selected"' : ''; ?>><?php echo $this->escape($rankText); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline-primary border btn-sm"><?php echo Text::_('COM_KUNENA_USER_RANK_CHANGE_SUBMIT'); ?></button>
                                <?php echo HTMLHelper::_('form.token'); ?>
                            </form>
                        </details>
                    <?php endif; ?>
                </li>
            <?php endif; ?>
        </ul>
    </div>
    <div class="col-md-3">
        <ul class="list-group list-group-flush">
            <?php if ($this->config->userlistJoinDate || $this->me->isModerator()) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_REGISTERDATE'); ?>:</strong>
                    <span
                            data-bs-toggle="tooltip" title="<?php echo $this->profile->getRegisterDate()->toKunena('ago'); ?>"><?php echo $this->profile->getRegisterDate()->toKunena('date_today', 'utc'); ?></span>
                </li>
            <?php endif; ?>

            <?php if ($this->config->userlistLastVisitDate || $this->me->isModerator()) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_LASTLOGIN'); ?>:</strong>
                    <span
                            data-bs-toggle="tooltip" title="<?php echo $this->profile->getLastVisitDate()->toKunena('ago'); ?>"><?php echo $this->profile->getLastVisitDate()->toKunena('config_postDateFormat'); ?></span>
                </li>
            <?php endif; ?>

            <li class="list-group-item">
                <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_TIMEZONE'); ?>:</strong>
                <span> UTC <?php echo $this->profile->getTime()->toTimezone(); ?></span>
            </li>
            <li class="list-group-item">
                <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_LOCAL_TIME'); ?>:</strong>
                <span><?php // The time in the time zone of the member, not of the visitor (toKunena() takes the zone of the visitor without one). ?><?php echo $this->profile->getTime()->toKunena('time', $this->profile->getTime()->getTimezone()->getName()); ?></span>
            </li>
        </ul>
    </div>
    <div class="col-md-3">
        <ul class="list-group list-group-flush">
            <?php if (!empty($this->profile->posts)) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_POSTS'); ?></strong>
                    <span><?php echo Text::sprintf((int) $this->profile->posts); ?></span>
                </li>
            <?php endif; ?>

            <?php if ($this->config->showUserStats && !empty($this->profile->karma) && $this->config->showKarma) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_KARMA'); ?>:</strong>
                    <span><?php echo Text::sprintf((int) $this->profile->karma); ?></span>
                </li>
            <?php endif; ?>

            <?php if (!empty($this->profile->uhits)) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_PROFILE_VIEWS'); ?>:</strong>
                    <span><?php echo Text::sprintf((int) $this->profile->uhits); ?></span>
                </li>
            <?php endif; ?>

            <?php if (!empty($this->profile->thankyou) && $this->config->showThankYou) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_THANK_YOU_RECEIVED'); ?>:</strong>
                    <span><?php echo Text::sprintf((int) $this->profile->thankyou); ?></span>
                </li>
            <?php endif; ?>
        </ul>
    </div>
    <div class="col-md-3">
        <ul class="list-group list-group-flush">
            <?php if (!empty($this->points)) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_AUP_POINTS'); ?></strong>
                    <span><?php echo $this->points; ?></span>
                </li>
            <?php endif; ?>

            <?php if (!empty($this->profile->location)) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_LOCATION') ?>:</strong>
                    <span>
                        <?php if ($this->profile->location) :
                            ?>
                            <a href="<?php echo $this->escape(KunenaMap::linkUrl((string) $this->profile->location)); ?>"
                               target="_blank"
                               rel="nofollow noopener noreferrer"><?php echo $this->escape($this->profile->location); ?></a>
                        <?php else :
                            ?>
                            <?php echo Text::_('COM_KUNENA_LOCATION_UNKNOWN'); ?>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endif; ?>

            <?php if ($this->profile->getGender()) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_GENDER'); ?>:</strong>
                    <span><?php echo $this->profile->getGender(); ?></span>
                </li>
            <?php endif; ?>

            <?php if ($this->profile->birthdate && $this->profile->birthdate != '1000-01-01') :
                ?>
                <li class="list-group-item">
                    <?php if ($this->profile->showsBirthdate()) : ?>
                        <strong><?php echo Text::_('COM_KUNENA_MYPROFILE_BIRTHDATE'); ?>:</strong>
                        <span><?php echo KunenaDate::getInstance($this->profile->birthdate)->toSpan('date', 'ago', 'utc'); ?></span>
                    <?php else : ?>
                        <strong><?php echo Text::_('COM_KUNENA_AGE'); ?>:</strong>
                        <span><?php echo (int) $this->profile->getAge(); ?></span>
                    <?php endif; ?>
                </li>
            <?php endif; ?>

            <?php if (!empty($this->medals)) :
                ?>
                <li class="list-group-item">
                    <strong><?php echo Text::_('COM_KUNENA_AUP_MEDALS'); ?> </strong>
                    <span><?php echo implode(' ', $this->medals); ?></span>
                </li>
            <?php endif; ?>
        </ul>
        <br>
        <div class="float-end">
            <?php if ($this->private) :
                ?>
                <?php echo $this->private->showNewIcon($this->profile->userid, 'btn btn-outline-primary border btn-sm', 'glyphicon glyphicon-comment'); ?>
            <?php endif; ?>
            <?php
            if ($this->candisplaymail) :
                ?>
                <a class="btn btn-outline-primary border btn-sm" href="mailto:<?php echo $this->escape($this->profile->email); ?>"
                   rel="nofollow" aria-label="<?php echo $this->escape(Text::_('COM_KUNENA_MYPROFILE_EMAIL')); ?>"><?php echo KunenaIcons::email(); ?></a>
            <?php endif; ?>
            <?php
            if (!empty($this->profile->getWebsiteName()) && !empty($this->profile->getWebsiteURL())) :
                ?>
                <a class="btn btn-outline-primary border btn-sm" rel="nofollow noopener noreferrer" target="_blank"
                   href="<?php echo htmlspecialchars($this->profile->getWebsiteURL(), ENT_COMPAT, 'UTF-8')  ?>"><?php echo KunenaIcons::globe() . ' ' . $this->escape($this->profile->getWebsiteName()); ?></a>
            <?php elseif (empty($this->profile->getWebsiteName()) && !empty($this->profile->getWebsiteURL())) :
                ?>
                <a class="btn btn-outline-primary border btn-sm" rel="nofollow noopener noreferrer" target="_blank" aria-label="<?php echo $this->escape(Text::_('COM_KUNENA_MYPROFILE_WEBSITE')); ?>"
                   href="<?php echo htmlspecialchars($this->profile->getWebsiteURL(), ENT_COMPAT, 'UTF-8')  ?>"><?php echo KunenaIcons::globe(); ?></a>
            <?php elseif (!empty($this->profile->getWebsiteName()) && empty($this->profile->getWebsiteURL())) :
                ?>
                <button class="btn btn-outline-primary border btn-sm"><?php echo KunenaIcons::globe() . ' ' . $this->escape($this->profile->getWebsiteName()); ?></button>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="col-md-9">
        <?php echo $this->subLayout('User/Item/Socials')->set('socials', $this->socials); ?>
    </div>
</div>

<br/>
<div class="col-md-12">
    <?php if ($this->profile->getSignature()) :
        ?>
        <blockquote>
            <span><?php echo $this->profile->getSignature(); ?></span>
        </blockquote>
    <?php endif; ?>
    <?php
    if ($this->profile->getPersonalText()) :
        ?>
        <blockquote>
            <span><?php echo Text::_('COM_KUNENA_MYPROFILE_ABOUTME'); ?>: </span>
            <br/>
            <span><?php echo $this->profile->getPersonalText(); ?></span>
        </blockquote>
    <?php endif; ?>
</div>
