<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Search
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Route\KunenaRoute;

$childforums = (int) (!isset($this->childforums) || $this->childforums);
?>
<div class="kunena-search search">
    <form role="search" action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=search'); ?>" method="post">
        <input type="hidden" name="view" value="search" />
        <input type="hidden" name="task" value="results" />
        <?php if (isset($this->catid)) :
            ?>
            <input type="hidden" name="catids[]" value="<?php echo $this->catid; ?>" />
            <?php // With its subcategories (the search of a form without the box takes none, so they were left out). ?>
            <input type="hidden" name="childforums" value="<?php echo $childforums; ?>" />
        <?php endif; ?>

        <?php if (isset($this->id)) :
            ?>
            <input type="hidden" name="ids[]" value="<?php echo $this->id; ?>" />
            <?php // All the posts of the topic: with the default period (a year) a word which is on the page was not found in an old topic. ?>
            <input type="hidden" name="searchdate" value="all" />
        <?php endif; ?>
        <?php echo HTMLHelper::_('form.token'); ?>
        <div class="input-group">
            <input name="query" class="form-control hasTooltip" id="<?php echo $this->uniqueId('kunena-search-topic-query'); ?>" type="search" maxlength="64" placeholder="<?php echo Text::_('COM_KUNENA_MENU_SEARCH'); ?>" data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_WIDGET_SEARCH_INPUT_TOOLTIP'); ?>" />
            <button class="btn btn-outline-primary" type="submit" aria-label="<?php echo Text::_('COM_KUNENA_MENU_SEARCH'); ?>">
                <?php echo KunenaIcons::search(); ?>
            </button>
        </div>
    </form>
</div>