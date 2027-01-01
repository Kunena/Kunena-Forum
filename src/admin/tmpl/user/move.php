<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Users
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Version\KunenaVersion;

?>

<div id="kunena" class="container-fluid">
    <div class="row">
        <div id="j-main-container" class="col-md-12" role="main">
            <form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena') ?>" method="post"
                  id="adminForm" name="adminForm">
                <input type="hidden" name="view" value="users"/>
                <input type="hidden" name="task" value=""/>
                <input type="hidden" name="boxchecked" value="1"/>
                <?php foreach ($this->users as $user) { ?>
                    <input type="hidden" name="cid[]" value="<?php echo (int) $user->id; ?>"/>
                <?php } ?>
                <?php echo HTMLHelper::_('form.token'); ?>

                <fieldset>
                    <legend><?php echo Text::_('COM_KUNENA_A_MOVE_USERMESSAGES'); ?></legend>
                    <table class="table table-striped">
                        <thead>
                        <tr>
                            <th style="width: 25%"><?php echo Text::_('COM_KUNENA_MOVE_USERMESSAGES_TITLE'); ?></th>
                            <th style="width: 25%"><?php echo Text::_('COM_KUNENA_MOVE_USERMESSAGES_OPTION'); ?></th>
                            <th><?php echo Text::_('COM_KUNENA_MOVE_USERMESSAGES_DESCRIPTION'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr>
                            <td>
                                <label for="catid"><?php echo Text::_('COM_KUNENA_CATEGORY_TARGET'); ?></label>
                            </td>
                            <td>
                                <?php
                                echo $this->catsList;
                                ?>
                            </td>
                            <td>
                                <strong><?php echo Text::_('COM_KUNENA_MOVEUSERMESSAGES_USERS_CURRENT'); ?></strong>
                                <ol>
                                    <?php
                                    foreach ($this->users as $user) {
                                        echo '<li>' . $this->escape($user->username) . ' (' . Text::_('COM_KUNENA_TRASH_AUTHOR_USERID') . ' ' . $this->escape($user->id) . ')</li> ';
                                    }
                                    ?>
                                </ol>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </fieldset>
            </form>
        </div>
    </div>
    <div class="float-end small">
        <?php echo KunenaVersion::getLongVersionHTML(); ?>
    </div>
</div>
