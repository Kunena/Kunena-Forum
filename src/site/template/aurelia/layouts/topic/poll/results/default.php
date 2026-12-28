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

use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;

$this->addScript('poll.js');

$polllifespan = '';

// The end in the time zone of the viewer (it is kept in UTC, and was shown so).
if ($this->show_title && $this->poll->polltimetolive != '1000-01-01 00:00:00') {
    // Running until the end has passed (the interval is inverted then). The whole days were compared: on its last day the poll
    // was "ended" while it still took votes.
    if (!$this->intervalTimeToLive->invert) {
        $polllifespan = '<span class="kpoll-lifespan"> (' . Text::sprintf('COM_KUNENA_POLL_RUNS_UNTILL', KunenaDate::getInstance($this->poll->polltimetolive)->toKunena('datetime')) . ')</span>';
    } else {
        $polllifespan = '<span class="kpoll-lifespan"> (' . Text::sprintf('COM_KUNENA_POLL_WAS_ENDED', KunenaDate::getInstance($this->poll->polltimetolive)->toKunena('datetime')) . ')</span>';
    }
}
?>

<?php if ($this->show_title) :
    ?>
    <button class="btn btn-outline-primary border float-end" type="button" data-bs-toggle="collapse"
            data-bs-target="#poll-results"
            aria-label="<?php echo $this->escape(Text::sprintf('COM_KUNENA_TOGGLE_NAMED', $this->poll->title)); ?>"
            aria-expanded="true"
            aria-controls="poll-results">
        &times;
    </button>
    <h2>
        <?php echo Text::_('COM_KUNENA_POLL_NAME') . ' ' . KunenaParser::parseText($this->poll->title) . $polllifespan; ?>
    </h2>
<?php endif; ?>

<?php // The classes of an open box: without them the first click on the button opened it again, and only the second one closed it. ?>
<div class="collapse show" id="poll-results" <?php echo $this->show_title ? '' : 'hidden'; ?>>
    <table class="table table-striped table-bordered table-condensed">

        <?php
        // The widths of the bars: rules in the head of the page, which have its nonce (a style attribute has none).
        $bars = [];

        foreach ($this->poll->getOptions() as $option) :
            $percentage = round(($option->votes * 100) / max($this->poll->getTotal(), 1), 1);
            $bar        = 'kpoll-percent-' . str_replace('.', '-', (string) $percentage);

            $bars[$bar] = "#kunena .{$bar}{width:{$percentage}%}";
            ?>
            <tr>
                <td>
                    <?php echo KunenaParser::parseText($option->text); ?>
                </td>
                <td class="col-md-5">
                    <div class="progress progress-striped">
                        <div class="progress-bar kpoll-bar <?php echo $bar; ?>" role="progressbar" aria-valuenow="<?php echo $percentage; ?>"
                             aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </td>
                <td>
                    <?php
                    if (isset($option->votes) && $option->votes > 0) {
                        echo $option->votes;
                    } else {
                        echo Text::_('COM_KUNENA_POLL_NO_VOTE');
                    }
                    ?>
                </td>
                <td class="text-nowrap">
                    <?php echo $percentage; ?>%
                </td>
            </tr>
        <?php endforeach;

        KunenaFactory::getTemplate()->addStyleDeclaration(implode('', $bars)); ?>

        <tfoot>
        <tr>
            <td colspan="4">
                <?php
                echo Text::_('COM_KUNENA_POLL_VOTERS_TOTAL') . " <b>" . $this->usercount . "</b> ";

                if (!empty($this->users_voted_list)) :
                    echo ' ( ' . implode(', ', $this->users_voted_list); ?> <span hidden id="kpoll-moreusers-span">, <?php echo implode(', ', $this->users_voted_morelist); ?> </span>)
                    <?php
                    if ($this->usercount > '5') :
                        ?>
                        <a href="#kpoll-moreusers-span" class="link-show-extra-users link-show-more" id="kpoll-moreusers"><?php echo Text::_('COM_KUNENA_POLLUSERS_MORE') ?></a>
                        <a href="#kpoll-moreusers-span" class="link-show-extra-users" id="kpoll-lessusers" hidden><?php echo Text::_('COM_KUNENA_POLLUSERS_LESS') ?></a>
                    <?php endif;
                endif; ?>
            </td>
        </tr>
        <?php
        $guest     = !$this->me->exists();
        $voteLink  = !$guest && $this->show_title && $this->topic->isAuthorised('poll.vote') && $this->topic->isAuthorised('reply');
        $voteLater = !$voteLink && $this->show_title && $this->waitToChangeVote;
        $moderator = $this->me->isModerator($this->category);

        if ($guest || $voteLink || $voteLater || $moderator) :
            ?>
        <tr>
            <td colspan="4">
                <?php if ($guest) : ?>
                    <?php echo Text::_('COM_KUNENA_POLL_NOT_LOGGED'); ?>
                <?php elseif ($voteLink) : ?>
                    <a href="<?php echo KunenaRoute::_("index.php?option=com_kunena&view=topic&layout=vote&catid={$this->category->id}&id={$this->topic->id}"); ?>"
                       class="kpoll-vote-link">
                        <?php echo $this->canChangeVote ? Text::_('COM_KUNENA_POLL_BUTTON_CHANGEVOTE') : Text::_('COM_KUNENA_POLL_BUTTON_VOTE'); ?>
                    </a>
                <?php elseif ($voteLater) : ?>
                    <span class="kpoll-change-vote-later"><?php echo Text::_('COM_KUNENA_POLL_CHANGE_VOTE_LATER'); ?></span>
                <?php endif; ?>

                <?php if ($moderator) :
                    ?>
                <button type="button" class="btn btn-outline-primary border" command="show-modal" commandfor="resetVotes">
                    <?php echo Text::_('COM_KUNENA_TOPIC_VOTE_RESET'); ?>
                </button>
                <dialog id="resetVotes" class="kunena-dialog" aria-labelledby="resetVotesLabel" closedby="any">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h3 class="modal-title" id="resetVotesLabel">
                                <?php echo Text::_('COM_KUNENA_TOPIC_MODAL_LABEL_VOTE_RESET'); ?>
                            </h3>
                            <button type="button" class="btn-close" command="close" commandfor="resetVotes"
                                    aria-label="<?php echo Text::_('JLIB_HTML_BEHAVIOR_CLOSE'); ?>"></button>
                        </div>
                        <div class="modal-body">
                            <p><?php echo Text::_('COM_KUNENA_TOPIC_MODAL_DESC_VOTE_RESET'); ?></p>
                        </div>
                        <div class="modal-footer">
                            <?php // The safe choice has the focus: the votes stay. ?>
                            <button type="button" class="btn btn-outline-primary border" command="close" commandfor="resetVotes" autofocus>
                                <?php echo Text::_('COM_KUNENA_TOPIC_MODAL_LABEL_CLOSE_RESETVOTE'); ?>
                            </button>
                            <a href="<?php echo KunenaRoute::_("index.php?option=com_kunena&view=topic&catid={$this->category->id}&id={$this->topic->id}&pollid={$this->poll->id}&task=resetvotes&" . Session::getFormToken() . '=1') ?>"
                               class="btn btn-outline-primary">
                                <?php echo Text::_('COM_KUNENA_TOPIC_MODAL_LABEL_CONFIRM_RESETVOTE'); ?>
                            </a>
                        </div>
                    </div>
                </dialog>
                <?php endif; ?>
            </td>
        </tr>
        <?php endif; ?>
        </tfoot>
    </table>
</div>
<div class="clearfix"></div>
