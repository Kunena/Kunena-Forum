<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Statistics
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Factory\KunenaFactory;

// The widths of the bars: rules in the head of the page, which have its nonce (a style attribute has none).
$bars = [];

foreach ($this->top as $top) {
    foreach ($top as $item) {
        $bars[(int) $item->percent] = '#kunena .kstats-percent-' . (int) $item->percent . '{width:' . (int) $item->percent . '%}';
    }
}

KunenaFactory::getTemplate()->addStyleDeclaration(implode('', $bars));
?>
<div class="statistics">
    <h1>
        <?php echo Text::_('COM_KUNENA_STATISTICS'); ?>
    </h1>
    <?php foreach ($this->top as $top) :
        ?>
        <h3>
            <?php echo $top[0]->title; ?>
        </h3>

        <table class="table table-striped table-bordered">
            <caption class="visually-hidden"><?php echo $top[0]->title; ?></caption>
            <thead>
            <tr>
                <th scope="col" colspan="1" class="center">#</th>
                <th scope="col" colspan="5"><?php echo $top[0]->titleName; ?></th>
                <th scope="col" colspan="6"><?php echo $top[0]->titleCount; ?></th>
            </tr>
            </thead>
            <tbody>

            <?php foreach ($top as $id => $item) :
                ?>
                <tr>
                    <td class="center" colspan="1">
                        <?php echo $id + 1; ?>
                    </td>
                    <td colspan="5">
                        <?php echo $item->link; ?>
                    </td>
                    <td colspan="6">
                        <?php // Beside the bar: a short bar cut the number off, and one of 0 percent had none. ?>
                        <?php echo $item->count; ?>
                        <div class="progress" aria-hidden="true">
                            <div class="progress-bar kstats-percent-<?php echo (int) $item->percent; ?>"></div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>

            </tbody>
        </table>
    <?php endforeach; ?>
    <?php
    if ($this->config->showGenStats) :
        ?>
        <div class="card">
            <h3 class="card-header">
                <?php echo Text::_('COM_KUNENA_STATISTICS'); ?>
            </h3>

            <div class="card-body">
                <?php echo Text::_('COM_KUNENA_STAT_TOTAL_USERS'); ?>:
                <b>

                    <?php if ($this->userlistUrl) :
                        ?>
                        <a href="<?php echo $this->userlistUrl; ?>"><?php echo $this->memberCount; ?></a>
                    <?php else :
                        ?>
                        <?php echo $this->memberCount; ?>
                    <?php endif; ?>

                </b>

                <?php echo Text::_('COM_KUNENA_STAT_LATEST_MEMBERS'); ?>:
                <b><?php echo $this->latestMemberLink ?></b>

                <br/>

                <?php echo Text::_('COM_KUNENA_STAT_TOTAL_MESSAGES'); ?>:
                <b><?php echo (int) $this->messageCount; ?></b>

                <?php echo Text::_('COM_KUNENA_STAT_TOTAL_SUBJECTS'); ?>:
                <b><?php echo (int) $this->topicCount; ?></b>

                <?php echo Text::_('COM_KUNENA_STAT_TOTAL_SECTIONS'); ?>:
                <b><?php echo (int) $this->sectionCount; ?></b>

                <?php echo Text::_('COM_KUNENA_STAT_TOTAL_CATEGORIES'); ?>:
                <b><?php echo (int) $this->categoryCount; ?></b>

                <br/>

                <?php echo Text::_('COM_KUNENA_STAT_TODAY_OPEN_THREAD'); ?>:
                <b><?php echo (int) $this->todayTopicCount; ?></b>

                <?php echo Text::_('COM_KUNENA_STAT_YESTERDAY_OPEN_THREAD'); ?>:
                <b><?php echo (int) $this->yesterdayTopicCount; ?></b>

                <?php echo Text::_('COM_KUNENA_STAT_TODAY_TOTAL_ANSWER'); ?>:
                <b><?php echo (int) $this->todayReplyCount; ?></b>

                <?php echo Text::_('COM_KUNENA_STAT_YESTERDAY_TOTAL_ANSWER'); ?>:
                <b><?php echo (int) $this->yesterdayReplyCount; ?></b>
            </div>
        </div>
    <?php endif; ?>

</div>
