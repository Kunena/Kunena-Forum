<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Prune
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

            <div class="card card-block bg-faded p-2">
                <form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena&view=tools') ?>"
                      method="post" id="adminForm"
                      name="adminForm">
                    <?php // Enter in the field sent the form without the task of the toolbar: the list of the tools opened, and nothing was done. ?>
                    <button type="submit" disabled hidden></button>
                    <input type="hidden" name="task" value="prune"/>
                    <?php echo HTMLHelper::_('form.token'); ?>

                    <fieldset>
                        <legend><?php echo Text::_('COM_KUNENA_A_PRUNE'); ?></legend>
                        <table class="table table-bordered table-striped">
                            <tr>
                                <td colspan="2"><?php echo Text::_('COM_KUNENA_A_PRUNE_DESC') ?></td>
                            </tr>
                            <tr>
                                <td style="width: 20%"><?php echo Text::_('COM_KUNENA_A_PRUNE_NOPOSTS') ?></td>
                                <td>
                                    <div class="input-group w-auto">
                                        <input class="form-control" type="number" min="1" step="1" required name="pruneDays" value="30" aria-label="<?php echo Text::_('COM_KUNENA_A_PRUNE_DAYS') ?>"/>
                                        <span class="input-group-text"><?php echo Text::_('COM_KUNENA_A_PRUNE_DAYS') ?></span>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td><label for="trashDelete"><?php echo Text::_('COM_KUNENA_PRUNE_DELETEORTRASH') ?></label></td>
                                <td><?php echo $this->listTrashDelete ?></td>
                            </tr>
                            <tr>
                                <td><label for="PruneSelectCats"><?php echo Text::_('COM_KUNENA_A_PRUNE_NAME') ?></label></td>
                                <td><?php echo $this->forumList ?></td>
                            </tr>
                            <tr>
                                <td><label for="controlOptions"><?php echo Text::_('COM_KUNENA_A_PRUNE_CONTROL_OPTIONS') ?></label></td>
                                <td><?php echo $this->controlOptions ?></td>
                            </tr>
                            <tr>
                                <td><label for="keepsticky"><?php echo Text::_('COM_KUNENA_A_PRUNE_KEEP_STICKY') ?></label></td>
                                <td><?php echo $this->keepSticky ?></td>
                            </tr>
                        </table>
                    </fieldset>
                </form>
            </div>
        </div>
    </div>
    <div class="float-end small">
        <?php echo KunenaVersion::getLongVersionHTML(); ?>
    </div>
</div>
