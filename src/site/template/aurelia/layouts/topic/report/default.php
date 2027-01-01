<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Topic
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
use Kunena\Forum\Libraries\Route\KunenaRoute;

// The form is rendered once per message: the ids must be unique.
$uid = $this->message ? (int) $this->message->id : 0;

// A double click on "Send" sent the report twice, or said that it was refused although it was sent.
$this->addScript('assets/js/submitonce.js');
?>

<form method="post" action="<?php echo KunenaRoute::_('index.php?option=com_kunena'); ?>" class="form-horizontal" data-kunena-submit-once>
    <input type="hidden" name="view" value="topic"/>
    <input type="hidden" name="task" value="report"/>
    <input type="hidden" name="catid" value="<?php echo (int) $this->category->id; ?>"/>
    <input type="hidden" name="id" value="<?php echo (int) $this->topic->id; ?>"/>

    <?php if ($this->message) :
        ?>
        <input type="hidden" name="mesid" value="<?php echo (int) $this->message->id; ?>"/>
    <?php endif; ?>

    <?php echo HTMLHelper::_('form.token'); ?>

    <div class="card card-body">
        <div class="control-group">
            <label class="control-label" for="kreport-reason<?php echo $uid; ?>">
                <?php echo Text::_('COM_KUNENA_REPORT_REASON'); ?>
            </label>
            <div class="controls">
                <input class="input-xxlarge form-control" type="text" name="reason" size="30" value="<?php echo $this->escape((string) $this->reason); ?>" id="kreport-reason<?php echo $uid; ?>"/>
            </div>
        </div>
        <div class="control-group">
            <label class="control-label" for="kreport-msg<?php echo $uid; ?>">
                <?php echo Text::_('COM_KUNENA_REPORT_MESSAGE'); ?>
            </label>
            <div class="controls">
                <textarea class="input-xxlarge form-control" id="kreport-msg<?php echo $uid; ?>" name="text" cols="40"
                          rows="10"><?php echo $this->escape((string) $this->text); ?></textarea>
            </div>
        </div>
        <br>
        <div class="control-group">
            <div class="controls">
                <input class="btn btn-outline-primary" type="submit" name="Submit"
                       value="<?php echo Text::_('COM_KUNENA_REPORT_SEND'); ?>"/>
                <?php if (Factory::getApplication()->getInput()->getCmd('layout') === 'report') : ?>
                    <?php // The page of the report has no dialog to close (the button did nothing): back to the post. ?>
                    <a class="btn btn-secondary border" href="<?php echo $this->escape($this->message ? $this->message->getUrl(null, false) : $this->topic->getUrl(null, false)); ?>">
                        <?php echo Text::_('COM_KUNENA_REPORT_CLOSEMODAL_LABEL'); ?></a>
                <?php else : ?>
                    <?php // In the dialog of a message: the form closes its dialog and is not sent. ?>
                    <button type="submit" class="btn btn-secondary border" formmethod="dialog" formnovalidate>
                        <?php echo Text::_('COM_KUNENA_REPORT_CLOSEMODAL_LABEL'); ?></button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

