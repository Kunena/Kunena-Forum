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
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserName;

$config = $this->config;

$cols = 1;

// The names of the users while a name is typed in the user field (search.js attaches it)
$this->addScript('user-autocomplete.js');
$this->addScript('assets/js/search.js');
KunenaFactory::getTemplate()->addScriptOptions('com_kunena.usersearch_url', KunenaRoute::_('index.php?option=com_kunena&view=user&task=getusersmentionssearch&format=json', false));
?>
<h1>
    <?php echo Text::_('COM_KUNENA_MEMBERS'); ?>
</h1>

<div class="float-end kunena-search-widget">
    <?php echo $this->subLayout('Widget/Search')
    ->set('state', $this->state->get('list.search'))
    ->setLayout('user'); ?>
</div>

<div class="float-start">
    <?php echo $this->subLayout('Widget/Pagination/List')
    ->set('pagination', $this->pagination)
    ->set('display', true); ?>
</div>

<form action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=user&layout=list'); ?>"
      method="post" id="kuserlist-form" name="kuserlist-form">
    <input type="hidden" name="filter_order" value="<?php echo $this->state->get('list.ordering'); ?>"/>
    <input type="hidden" name="filter_order_Dir" value="<?php echo $this->state->get('list.direction'); ?>"/>
    <?php // The search of the list stays when the list is sorted (the sort sends this form): it was dropped, and the whole list came back. ?>
    <input type="hidden" name="search" value="<?php echo $this->escape((string) $this->state->get('list.search')); ?>"/>
    <?php echo HTMLHelper::_('form.token'); ?>

    <table class="table table-bordered table-striped">
        <caption class="visually-hidden"><?php echo Text::_('COM_KUNENA_MEMBERS'); ?></caption>
        <thead>
        <tr>
            <th scope="col" class="col-md-1 center d-none d-md-table-cell">
                <a id="forumtop"> </a>
                <a href="#forumbottom" rel="nofollow" aria-label="<?php echo Text::_('COM_KUNENA_GEN_GOTOBOTTOM'); ?>">
                    <?php echo KunenaIcons::arrowdown(); ?>
                </a>
            </th>

            <?php if ($config->userlistOnline && $config->userStatus) :
                $cols++; ?>
                <th scope="col" class="col-md-1 center d-none d-md-table-cell">
                    <?php echo Text::_('COM_KUNENA_USRL_ONLINE'); ?>
                </th>
            <?php endif; ?>

            <?php if ($config->userlistAvatar) :
                $cols++; ?>
                <th scope="col" class="col-md-1 center d-none d-md-table-cell">
                    <?php echo Text::_('COM_KUNENA_USRL_AVATAR'); ?>
                </th>
            <?php endif; ?>

            <?php
            $cols++;
            // The name is sorted only by a column which has it (KunenaUserName::sortColumn()): with the display names, or a name
            // which each user chooses, the order was the one of the usernames which the forum hides.
            $nameSort  = KunenaUserName::sortColumn();
            $nameLabel = $config->username ? 'COM_KUNENA_USERNAME' : 'COM_KUNENA_REALNAME';
            ?>
            <th scope="col" class="<?php echo $config->username ? 'col-md-2' : 'col-md-3'; ?>">
                <?php echo $nameSort === null ? Text::_($nameLabel) : HTMLHelper::_(
                    'kunenagrid.sort',
                    $nameLabel,
                    $nameSort,
                    $this->state->get('list.direction'),
                    $this->state->get('list.ordering'),
                    '',
                    '',
                    'kuserlist-form'
                ); ?>
            </th>

            <?php if ($config->userlistPosts) :
                $cols++;
                ?>
                <th scope="col" class="col-md-1 center d-none d-md-table-cell">
                    <?php echo HTMLHelper::_(
                    'kunenagrid.sort',
                    'COM_KUNENA_USRL_POSTS',
                    'posts',
                    $this->state->get('list.direction'),
                    $this->state->get('list.ordering'),
                    '',
                    '',
                    'kuserlist-form'
                );
                    ?>
                </th>
            <?php endif;
            ?>

            <?php if ($config->userlistKarma && $config->showKarma) :
                $cols++;
                ?>
                <th scope="col" class="col-md-1 center d-none d-md-table-cell">
                    <?php echo HTMLHelper::_(
                    'kunenagrid.sort',
                    'COM_KUNENA_USRL_KARMA',
                    'karma',
                    $this->state->get('list.direction'),
                    $this->state->get('list.ordering'),
                    '',
                    '',
                    'kuserlist-form'
                );
                    ?>
                </th>
            <?php endif;
            ?>
            
            <?php if ($config->userListUserType) :
                $cols++;
                ?>
                <th scope="col" class="col-md-1 center d-none d-md-table-cell">
                    <?php echo Text::_('COM_KUNENA_USRL_USERTYPE'
                    );
                    ?>
                </th>
            <?php endif;
            ?>

            <?php if ($config->userlistEmail) :
                $cols++;
                ?>
            <th scope="col" class="col-md-1 d-none d-md-table-cell">
                <?php
                // The order by the e-mail addresses is for the moderators (UserModel): for the others the head is no sort link,
                // which ordered the list by the id.
                if ($this->me->isModerator()) :
                    echo HTMLHelper::_(
                        'kunenagrid.sort',
                        'COM_KUNENA_USRL_EMAIL',
                        'email',
                        $this->state->get('list.direction'),
                        $this->state->get('list.ordering'),
                        '',
                        '',
                        'kuserlist-form'
                    );
                else :
                    echo Text::_('COM_KUNENA_USRL_EMAIL');
                endif;
                ?>
            </th>
            <?php endif;
            ?>

                <?php if ($config->userlistJoinDate) :
                    $cols++;
                    ?>
            <th scope="col" class="col-md-2 d-none d-md-table-cell">
                    <?php echo HTMLHelper::_(
                        'kunenagrid.sort',
                        'COM_KUNENA_USRL_JOIN_DATE',
                        'registerDate',
                        $this->state->get('list.direction'),
                        $this->state->get('list.ordering'),
                        '',
                        '',
                        'kuserlist-form'
                    );
                    ?>
            </th>
                <?php endif;
                ?>

            <?php if ($config->userlistLastVisitDate) :
                $cols++;
                ?>
                <th scope="col" class="col-md-2 d-none d-md-table-cell">
                    <?php echo HTMLHelper::_(
                    'kunenagrid.sort',
                    'COM_KUNENA_USRL_LAST_LOGIN',
                    'lastvisitDate',
                    $this->state->get('list.direction'),
                    $this->state->get('list.ordering'),
                    '',
                    '',
                    'kuserlist-form'
                );
                    ?>
                </th>
            <?php endif;
            ?>

            <?php if ($config->userlistUserHits) :
                ?>
                <th scope="col" class="col-md-1 center d-none d-md-table-cell">
                    <?php echo HTMLHelper::_(
                    'kunenagrid.sort',
                    'COM_KUNENA_USRL_HITS',
                    'uhits',
                    $this->state->get('list.direction'),
                    $this->state->get('list.ordering'),
                    '',
                    '',
                    'kuserlist-form'
                );
                    ?>
                </th>
            <?php endif;
            ?>
        </tr>
        </thead>
        <tbody class="user-list">
        <?php
        $i               = $this->pagination->limitstart;
        $this->ktemplate = KunenaFactory::getTemplate();

        foreach ($this->users as $user) :
        $avatar = $config->userlistAvatar ? $user->getAvatarImage($this->ktemplate->params->get('avatarType'), 'thumb') : null;
            ?>
            <tr>
                <td class="col-md-1 center">
                    <?php echo ++$i; ?>
                </td>

                <?php if ($config->userlistOnline && $config->userStatus) :
                    ?>
                    <td class="col-md-1 center d-none d-md-table-cell">
                        <?php echo $this->subLayout('User/Item/Status')->set('user', $user); ?>
                    </td>
                <?php endif; ?>

                <?php // The cell with the column (its header is shown with the option), also without a picture: the values of the
                // user went one column to the left, under the wrong headers. ?>
                <?php if ($config->userlistAvatar) :
                    ?>
                    <td class="col-md-1 center d-none d-md-table-cell">
                        <div class="post-image kwho-<?php echo $user->getType(0, true); ?>">
                            <?php echo $avatar; ?>
                        </div>
                    </td>
                <?php endif; ?>

                <td class="col-md-2">
                    <?php echo $user->getLink(null, null, ''); ?>
                </td>

                <?php if ($config->userlistPosts) :
                    ?>
                    <td class="col-md-1 center d-none d-md-table-cell">
                        <?php echo (int) $user->posts; ?>
                    </td>
                <?php endif; ?>

                <?php if ($config->userlistKarma && $config->showKarma) :
                    ?>
                    <td class="col-md-1 center d-none d-md-table-cell">
                        <?php echo (int) $user->karma; ?>
                    </td>
                <?php endif; ?>
                
                <?php if ($config->userListUserType) :
                    ?>
                    <td class="col-md-1 center d-none d-md-table-cell">
                        <?php echo Text::_($user->getType()); ?>
                    </td>
                <?php endif; ?>

                <?php if ($config->userlistEmail) :
                    ?>
                    <td class="col-md-1 d-none d-md-table-cell">
                        <?php // The same rule as on the profile page: the address of a user who hides it is not shown (to the moderators it is). ?>
                        <?php echo $user->email && $this->me->canDisplayEmail($user) ? HTMLHelper::_('email.cloak', $user->email) : '' ?>
                    </td>
                <?php endif; ?>

                <?php if ($config->userlistJoinDate) :
                    ?>
                    <td data-bs-toggle="tooltip" title="<?php echo $user->getRegisterDate()->toKunena('ago'); ?>"
                        class="col-md-2 d-none d-md-table-cell">
                        <?php echo $user->getRegisterDate()->toKunena('datetime_today'); ?>
                    </td>
                <?php endif; ?>

                <?php if ($config->userlistLastVisitDate) :
                    ?>
                    <td data-bs-toggle="tooltip" title="<?php echo $user->getLastVisitDate()->toKunena('ago'); ?>"
                        class="col-md-2 d-none d-md-table-cell">
                        <?php echo $user->getLastVisitDate()->toKunena('datetime_today'); ?>
                    </td>
                <?php endif; ?>

                <?php if ($config->userlistUserHits) :
                    ?>
                    <td class="col-md-1 center d-none d-md-table-cell">
                        <?php echo (int) $user->uhits; ?>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>

        <tfoot>
        <tr>
            <td class="col-md-1 center d-none d-md-table-cell">
                <a id="forumbottom"> </a>
                <a href="#forumtop" rel="nofollow" aria-label="<?php echo Text::_('COM_KUNENA_GEN_GOTOTOP'); ?>">
                    <?php echo KunenaIcons::arrowup(); ?>
                </a>
            </td>
            <td colspan="8" class="d-none d-md-table-cell">
            </td>
        </tr>
        </tfoot>
    </table>

    <div class="float-start">
        <?php echo $this->subLayout('Widget/Pagination/List')
        ->set('pagination', $this->pagination)
        ->set('display', true); ?>
    </div>
</form>
<div class="clearfix"></div>
