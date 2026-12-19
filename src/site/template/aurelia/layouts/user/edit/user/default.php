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
use Kunena\Forum\Libraries\User\KunenaUserName;

?>
    <h2 class="h3">
        <?php echo $this->headerText; ?>
    </h2>

    <table class="table table-bordered table-striped table-hover" role="presentation">
        <tbody>
        <tr>
            <td class="col-md-3">
                <label for="username"><?php echo Text::_('COM_KUNENA_UNAME'); ?></label>
            </td>
            <td>
                <input type="text" name="username" id="username" class="form-control" autocomplete="username"
                       value="<?php echo $this->escape($this->user->get('username')); ?>"
                    <?php
                    if (!$this->changeUsername) {
                        echo 'disabled="disabled"';
                    } ?> />
            </td>
        </tr>
        <tr>
            <td>
                <label for="name"><?php echo Text::_('COM_KUNENA_REALNAME'); ?></label>
            </td>
            <td>
                <input class="required form-control" type="text" id="name" name="name" autocomplete="name"
                       value="<?php echo $this->escape($this->user->get('name')); ?>" size="40"/>
            </td>
        </tr>
        <?php if (KunenaUserName::getDisplayNameField()) : ?>
            <tr>
                <td>
                    <label for="nickname"><?php echo Text::_('COM_KUNENA_NICKNAME'); ?></label>
                </td>
                <td>
                    <input class="form-control" type="text" id="nickname" name="nickname" maxlength="100" autocomplete="nickname"
                           value="<?php echo $this->escape(KunenaUserName::getDisplayName((int) $this->user->get('id'))); ?>" size="40"/>
                </td>
            </tr>
        <?php endif; ?>
        <tr>
            <td>
                <label for="email"><?php echo Text::_('COM_KUNENA_USRL_EMAIL'); ?></label>
            </td>
            <td>
                <input class="required validate-email form-control" type="email" id="email" name="email" autocomplete="email"
                       value="<?php echo $this->escape($this->user->get('email')); ?>" size="40"/>
            </td>
        </tr>
        <?php if ($this->user->get('password')) :
            ?>
            <tr>
                <td>
                    <label for="password"><?php echo Text::_('COM_KUNENA_PASS'); ?></label>
                </td>
                <td>
                    <?php // A new password: a password manager fills both fields or none (it filled the saved password in the first one only, and the
                    // profile was not saved: the passwords did not match). ?>
                    <input class="validate-password form-control" type="password" id="password" name="password" autocomplete="new-password"
                           value="" size="40"/>
                </td>
            </tr>
            <tr>
                <td>
                    <label for="password2"><?php echo Text::_('COM_KUNENA_VPASS'); ?></label>
                </td>
                <td>
                    <input class="validate-passverify form-control" type="password" id="password2" name="password2" autocomplete="new-password"
                           value="" size="40"/>
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>

<?php if (!empty($this->frontendForm)) :
    ?>
    <h2 class="h3">
        <?php echo Text::_('COM_KUNENA_GLOBAL_SETTINGS'); ?>
    </h2>

    <table class="table table-bordered table-striped table-hover" role="presentation">
        <tbody>

        <?php foreach ($this->frontendForm as $field) :
            ?>
            <tr>
                <td class="col-md-3">
                    <?php echo $field->label; ?>
                </td>
                <td>
                    <?php echo $field->input; ?>
                </td>
            </tr>
        <?php endforeach; ?>

        </tbody>
    </table>
<?php endif;
