<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Users
 * @subpackage      Users
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

?>
<div class="p-3">
    <div class="row">
        <p><label for="catidsubscribelist"><?php echo Text::_('COM_KUNENA_BATCH_SUBSCIRBE_USERS_CATEGORIES_TIP'); ?></label></p>
        <div class="mb-3">
            <div>
                <?php echo $this->subscribeCatList; ?>
            </div>
        </div>
    </div>
</div>
<div class="btn-toolbar p-3">
    <button type="button" class="btn btn-danger ms-auto" data-bs-dismiss="modal">
        <?php echo Text::_('JCANCEL'); ?>
    </button>
    <button type="submit" class="btn btn-success" data-kunena-task="users.subscribeuserstocategories">
        <?php echo Text::_('JSUBMIT'); ?>
    </button>
</div>