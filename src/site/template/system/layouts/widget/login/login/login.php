<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.System
 * @subpackage      Layout.Widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Login\KunenaLogin;

$login       = KunenaLogin::getInstance();
$showHeading = isset($this->showHeading) ? $this->showHeading : true;
?>
<div class="kloginform center">
    <?php if ($showHeading) :
        ?>
        <h1><?php echo Text::_('COM_KUNENA_LOGIN_FORUM'); ?></h1>
    <?php endif; ?>
    <form action="" method="post" class="form-inline">
        <input type="hidden" name="view" value="user"/>
        <input type="hidden" name="task" value="login"/>
        <?php echo HTMLHelper::_('form.token'); ?>

        <div id="kform-login-username" class="control-group center">
            <div class="controls">
                <div class="input-prepend input-append">
                    <span class="add-on">
                        <?php echo KunenaIcons::user(); ?>
                        <label for="klogin-username" class="element-invisible">
                            <?php echo Text::_('JGLOBAL_USERNAME'); ?>
                        </label>
                    </span>
                    <label for="klogin-username-full"></label><input id="klogin-username-full" type="text" name="username" class="input-small"
                                                                     size="18" autocomplete="username" placeholder="<?php echo Text::_('JGLOBAL_USERNAME'); ?>"/>
                </div>
            </div>
        </div>

        <div id="kform-login-password" class="control-group center">
            <div class="controls">
                <div class="input-prepend input-append">
                    <span class="add-on">
                        <?php echo KunenaIcons::lock(); ?>
                        <label for="klogin-passwd" class="element-invisible">
                            <?php echo Text::_('JGLOBAL_PASSWORD'); ?>
                        </label>
                    </span>
                    <label for="klogin-passwd-full"></label><input id="klogin-passwd-full" type="password" name="password" class="input-small"
                                                                   size="18" autocomplete="current-password"
                                                                   placeholder="<?php echo Text::_('JGLOBAL_PASSWORD'); ?>"/>
                </div>
            </div>
        </div>

        <?php if ($login->getRememberMe()) : ?>
            <div class="form-check mb-3" id="kform-login-remember">
                <input type="checkbox" class="form-check-input" name="rememberme" id="klogin-remember-full" value="1"/>
                <label class="form-check-label" for="klogin-remember-full"><?php echo Text::_('JGLOBAL_REMEMBER_ME'); ?></label>
            </div>
        <?php endif; ?>

        <div id="kform-login-submit" class="control-group center">
            <p>
                <button type="submit" name="submit" class="btn btn-outline-primary btn">
                    <?php echo Text::_('JLOGIN'); ?>
                </button>
            </p>

            <p>
                <?php if ($login->getResetUrl()) :
                    ?>
                    <a href="<?php echo $login->getResetUrl(); ?>" rel="nofollow">
                        <?php echo Text::_('COM_KUNENA_PROFILEBOX_FORGOT_PASSWORD'); ?>
                    </a>
                    <br/>
                <?php endif ?>

                <?php if ($login->getRemindUrl()) :
                    ?>
                    <a href="<?php echo $login->getRemindUrl(); ?>" rel="nofollow">
                        <?php echo Text::_('COM_KUNENA_PROFILEBOX_FORGOT_USERNAME'); ?>
                    </a>
                    <br/>
                <?php endif ?>

                <?php if ($login->getRegistrationUrl()) :
                    ?>
                    <a href="<?php echo $login->getRegistrationUrl(); ?>" rel="nofollow">
                        <?php echo Text::_('COM_KUNENA_PROFILEBOX_CREATE_ACCOUNT'); ?>
                    </a>
                <?php endif ?>

            </p>
        </div>
    </form>
</div>
