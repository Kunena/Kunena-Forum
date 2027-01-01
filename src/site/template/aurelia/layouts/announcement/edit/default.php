<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Announcement
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Route\KunenaRoute;

// The session stays while the form is open, as in the form of a topic.
HTMLHelper::_('behavior.keepalive');

// A double click on "Save" of a new announcement made two of them.
$this->addScript('assets/js/submitonce.js');
?>
<h1 class="h2">
    <?php echo Text::_('COM_KUNENA_ANN_ANNOUNCEMENTS'); ?>:
    <?php echo $this->announcement->exists() ? Text::_('COM_KUNENA_ANN_EDIT') : Text::_('COM_KUNENA_ANN_ADD'); ?>
</h1>

<div class="shadow-lg p-3 mb-5 rounded">
    <form action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=announcement'); ?>" method="post"
          name="editform" id="editform" data-kunena-submit-once>
        <input type="hidden" name="task" value="save"/>
        <?php echo $this->displayInput('id'); ?>
        <?php echo HTMLHelper::_('form.token'); ?>

        <div class="control-group">
            <label class="control-label" for="ann-title">
                <?php echo Text::_('COM_KUNENA_ANN_TITLE'); ?>
            </label>
            <div class="controls">
                <?php echo $this->displayInput('title', 'id="ann-title" class="form-control input-xxlarge" required placeholder="' . Text::_('COM_KUNENA_ANN_LABEL_PLACEHOLDER_TITLE') . '"'); ?>
            </div>
        </div>

        <div class="control-group">
            <label class="control-label" for="ann-short">
                <?php echo Text::_('COM_KUNENA_ANN_SORTTEXT'); ?>
            </label>
            <div class="controls">
                <?php echo $this->displayInput('sdescription', 'id="ann-short" rows="9" class="form-control input-xxlarge" required placeholder="' . Text::_('COM_KUNENA_ANN_LABEL_PLACEHOLDER_SDESCRIPTION') . '"'); ?>
            </div>
        </div>

        <div class="control-group">
            <label class="control-label" for="ann-long">
                <?php echo Text::_('COM_KUNENA_ANN_LONGTEXT'); ?>
            </label>
            <div class="controls">
                <?php echo $this->displayInput('description', 'id="ann-long" rows="12" class="form-control input-xxlarge" placeholder="' . Text::_('COM_KUNENA_ANN_LABEL_PLACEHOLDER_DESCRITPION') . '"'); ?>
            </div>
        </div>

        <div class="control-group">
            <label class="control-label" for="addcreated">
                <?php echo Text::_('COM_KUNENA_ANN_DATE'); ?>
            </label>
            <div class="controls" id="ann-date">
                <?php echo $this->displayInput('created', '', 'addcreated'); ?>
            </div>
        </div>

        <div class="control-group">
            <label class="control-label" for="publish_up">
                <?php echo Text::_('COM_KUNENA_ANN_DATE_UP'); ?>
            </label>
            <div class="controls" id="ann-date2">
                <?php echo $this->displayInput('publish_up', '', 'publish_up'); ?>
            </div>
        </div>

        <div class="control-group">
            <label class="control-label" for="publish_down">
                <?php echo Text::_('COM_KUNENA_ANN_DATE_DOWN'); ?>
            </label>
            <div class="controls" id="ann-date3">
                <?php echo $this->displayInput('publish_down', '', 'publish_down'); ?>
            </div>
        </div>

        <div class="control-group">
            <label class="control-label" for="ann-showdate">
                <?php echo Text::_('COM_KUNENA_ANN_SHOWDATE'); ?>
            </label>
            <div class="controls">
                <?php echo $this->displayInput('showdate', 'class="form-select"', 'ann-showdate'); ?>
            </div>
        </div>

        <div class="control-group">
            <label class="control-label" for="ann-publish">
                <?php echo Text::_('COM_KUNENA_ANN_PUBLISH'); ?>
            </label>
            <div class="controls">
                <?php echo $this->displayInput('published', 'class="form-select col-md-2"', 'ann-publish'); ?>
            </div>
        </div>

        <div class="control-group">
            <div class="controls center">
                <input name="submit" class="btn btn-outline-primary" type="submit"
                       value="<?php echo Text::_('COM_KUNENA_SAVE'); ?>"/>
                <input data-kunena-back name="cancel" class="btn btn-outline-primary border"
                       type="button"
                       value="<?php echo Text::_('COM_KUNENA_CANCEL'); ?>"/>
            </div>
        </div>
    </form>
</div>
