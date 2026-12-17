<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Templates
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Version\KunenaVersion;

?>
<div id="kunena" class="container-fluid">
    <div class="row">
        <div id="j-main-container" class="col-md-12" role="main">
            <div class="card card-block bg-faded p-2">
                <form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena&view=templates') ?>"
                      method="post" id="adminForm"
                      name="adminForm">
                    <input type="hidden" name="task" value=""/>
                    <input type="hidden" name="id" value="<?php echo $this->escape($this->templatename); ?>"/>
                    <input type="hidden" name="cid[]" value="<?php echo $this->escape($this->templatename); ?>"/>
                    <input type="hidden" name="boxchecked" value="0"/>

                    <fieldset>
                        <legend><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_CHOOSE_SCSS_TEMPLATE'); ?></legend>

                        <table class="table table-striped">
                            <thead>
                            <tr>
                                <th style="width: 1%"></th>
                                <th>
                                    <?php echo $this->escape($this->dir); ?>
                                </th>
                                <th>
                                    <?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_SCSS_FILE_PERMISSION'); ?>
                                </th>
                            </tr>
                            </thead>
                            <?php foreach ($this->files as $id => $file) :
                                ?>
                                <tr>
                                    <td>
                                        <label for="cb<?php echo $id; ?>"></label><input type="radio" id="cb<?php echo $id; ?>" name="filename"
                                                                                         value="<?php echo $this->escape($file); ?>"
                                                                                         onclick="Joomla.isChecked(this.checked);"/>
                                    </td>
                                    <td>
                                        <?php echo $this->escape($file); ?>
                                    </td>
                                    <td>
                                        <?php echo is_writable(is_file($this->dir . '/' . $file) ? $this->dir . '/' . $file : $this->dir) ? '<span style="color:green;"> ' . Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_PARAMSWRITABLE', $this->escape($file)) . '</span>' : '<span style="color:red;"> ' . Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_PARAMSUNWRITABLE', $this->escape($file)) . '</span>' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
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
