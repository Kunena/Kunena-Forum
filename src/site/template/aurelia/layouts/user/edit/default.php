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

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Kunena\Kunena\Helper\KunenaAvatarKunena;

// The session stays while the form is open, as in the form of a topic.
HTMLHelper::_('behavior.keepalive');

$this->ktemplate = KunenaFactory::getTemplate();
$bootstrap = $this->ktemplate->params->get('bootstrap');

if ($bootstrap) {
    // The components of Bootstrap which the page uses (its tabs, the popovers of the attachments), not all of them: the dialogs
    // are native (dialog.js).
    HTMLHelper::_('bootstrap.tab');
    HTMLHelper::_('bootstrap.popover');
}

// A field which the browser refuses, in a hidden tab: its tab is opened. "Save" did nothing, without a message.
Factory::getApplication()->getDocument()->getWebAssetManager()->registerAndUseScript(
    'kunena.profile.tab',
    Uri::root() . 'media/kunena/core/js/profile-tab.js',
    ['version' => 'auto'],
    ['defer' => true],
    ['bootstrap.tab']
);

$this->profile = KunenaFactory::getUser($this->user->id);
$this->me      = KunenaUserHelper::getMyself();
$tabs          = $this->getTabsEdit();
$avatar        = KunenaFactory::getAvatarIntegration();
?>
<h1 class="h2">
    <?php echo Text::sprintf('COM_KUNENA_USER_PROFILE', $this->escape($this->profile->getName('', false))); ?>

    <?php echo $this->profile->getLink(
        KunenaIcons::back() . ' ' . Text::_('COM_KUNENA_BACK'),
        Text::_('COM_KUNENA_BACK'),
        'nofollow',
        '',
        'btn btn-outline-primary border float-end'
    ); ?>
</h1>

<form action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=user'); ?>" method="post"
    enctype="multipart/form-data" name="kuserform"
    class="form-validate" id="kuserform">
    <input type="hidden" name="task" value="save" />
    <input type="hidden" name="userid" value="<?php echo (int) $this->profile->userid; ?>" />
    <?php echo HTMLHelper::_('form.token'); ?>

    <div class="tabs">
        <ul id="UserEdit" class="nav nav-tabs">

            <?php foreach ($tabs as $name => $tab) : ?>
                <?php if ($name == 'avatar' && !$avatar instanceof KunenaAvatarKunena) : ?>
                <?php else : ?>
                    <li class="nav-item <?php echo $tab->active ? 'active' : ''; ?>">
                        <a <?php echo $tab->active ? ' class="nav-link active"' : ' class="nav-link"'; ?>
                            href="#edit<?php echo $name; ?>" data-bs-toggle="tab"
                            rel="nofollow"><?php echo $tab->title; ?></a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
        <div class="tab-content">

            <?php foreach ($tabs as $name => $tab) : ?>
                <?php if ($name == 'avatar' && !$avatar instanceof KunenaAvatarKunena) : ?>
                <?php else : ?>
                    <div class="tab-pane fade<?php echo $tab->active ? ' in active show' : ''; ?>"
                        id="edit<?php echo $name; ?>">
                        <div class="row">
                            <?php echo $tab->content; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>

        </div>
        <br />

        <div class="center">
            <button class="btn btn-outline-primary validate" type="submit">
                <?php echo KunenaIcons::save(); ?><?php echo Text::_('COM_KUNENA_SAVE'); ?>
            </button>
            <button class="btn btn-outline-primary border" type="button" name="cancel" data-kunena-back
                data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_EDITOR_HELPLINE_CANCEL'); ?>">
                <?php echo KunenaIcons::cancel(); ?><?php echo Text::_('COM_KUNENA_CANCEL'); ?>
            </button>
            <?php
            // Deleting a user is done in Joomla: open the user list of the Joomla backend with this user.
            // (Users ask to delete their own account on the forum settings tab.)
            $joomlaUser = Factory::getApplication()->getIdentity();

            if ($this->profile->userid && $this->profile->userid != $joomlaUser->id && $joomlaUser->authorise('core.delete', 'com_users')) :
                ?>
                <a class="btn btn-outline-danger border" rel="nofollow"
                   href="<?php echo Uri::root() . 'administrator/index.php?option=com_users&view=users&filter[search]=id:' . (int) $this->profile->userid; ?>">
                    <?php echo KunenaIcons::delete(); ?><?php echo Text::_('COM_KUNENA_USER_DELETE_IN_JOOMLA'); ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
</form>