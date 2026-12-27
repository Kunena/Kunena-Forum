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

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;

$this->addScript('poll.js');

$polllifespan = '';

// The end in the time zone of the viewer (it is kept in UTC, and was shown so).
if ($this->poll->polltimetolive != '1000-01-01 00:00:00') {
    // Running until the end has passed (the interval is inverted then). The whole days were compared: on its last day the poll
    // was "ended" while it still took votes.
    if (!$this->intervalTimeToLive->invert) {
        $polllifespan = '<span class="kpoll-lifespan"> (' . Text::sprintf('COM_KUNENA_POLL_RUNS_UNTILL', KunenaDate::getInstance($this->poll->polltimetolive)->toKunena('datetime')) . ')</span>';
    } else {
        $polllifespan = '<span class="kpoll-lifespan"> (' . Text::sprintf('COM_KUNENA_POLL_WAS_ENDED', KunenaDate::getInstance($this->poll->polltimetolive)->toKunena('datetime')) . ')</span>';
    }
}
?>
    <button class="btn btn-outline-primary border float-end" type="button" data-bs-toggle="collapse"
            data-bs-target="#poll-vote"
            aria-label="<?php echo $this->escape(Text::sprintf('COM_KUNENA_TOGGLE_NAMED', $this->poll->title)); ?>"
            aria-expanded="true"
            aria-controls="poll-vote">
        &times;
    </button>
    <h2>
        <?php echo Text::_('COM_KUNENA_POLL_NAME') . ' ' . KunenaParser::parseText($this->poll->title) . $polllifespan; ?>
    </h2>

    <?php // The classes of an open box: without them the first click on the button opened it again, and only the second one closed it. ?>
    <div class="collapse show" id="poll-vote">
        <form action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic'); ?>" method="post">
            <input type="hidden" name="task" value="vote"/>
            <input type="hidden" name="catid" value="<?php echo $this->topic->category_id; ?>"/>
            <input type="hidden" name="id" value="<?php echo $this->topic->id; ?>"/>
            <?php echo HTMLHelper::_('form.token'); ?>

            <div class="card card-body">
                <ul class="unstyled">

                    <?php foreach ($this->poll->getOptions() as $key => $poll_option) :
                        ?>
                        <li>
                            <label>
                                <input class="kpoll-boxvote" type="radio" name="kpollradio"
                                       id="radio_name<?php echo (int) $key; ?>"
                                       value="<?php echo (int) $poll_option->id; ?>"
                                    <?php
                                    if ($this->userhasvoted && $this->userhasvoted->lastvote == $poll_option->id) {
                                        echo 'checked="checked"';
                                    } ?> />
                                <?php echo KunenaParser::parseText($poll_option->text); ?>
                            </label>
                        </li>
                    <?php endforeach; ?>

                </ul>

                <input id="kpoll-button-vote" class="btn btn-outline-success" type="submit"
                       value="<?php echo $this->userhasvoted && !$this->config->pollAllowVoteOne
                           ? Text::_('COM_KUNENA_POLL_BUTTON_CHANGEVOTE')
                           : Text::_('COM_KUNENA_POLL_BUTTON_VOTE'); ?>"/>
                <input id="kpoll_go_results" type="button" class="btn btn-outline-success"
                       value="<?php echo Text::_('COM_KUNENA_POLL_BUTTON_VIEW_RESULTS') ?>"/>
                <input id="kpoll_hide_results" type="button" class="btn btn-outline-success" hidden
                       value="<?php echo Text::_('COM_KUNENA_POLL_BUTTON_HIDE_RESULTS') ?>"/>
            </div>
        </form>
    </div>
    <?php echo $this->subLayout('Topic/Poll/Results')->set('poll', $this->poll)->set('usercount', $this->usercount)->set('me', $this->me)->set('topic', $this->topic)->set('category', $this->category)->set('show_title', false);
