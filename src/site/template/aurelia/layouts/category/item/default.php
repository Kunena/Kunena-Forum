<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Category
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;

$categoryActions = $this->getCategoryActions();
$this->addStyleSheet('rating.css');
?>

<?php if ($this->category->headerdesc) : ?>
    <div class="clearfix"></div>
    <br>
    <div id="category-headerdesc<?php echo $this->category->id; ?>" class="alert alert-info shadow-lg rounded alert-dismissible fade show">
        <?php echo $this->category->displayField('headerdesc'); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?php echo Text::_('JCLOSE'); ?>"></button>
    </div>
<?php endif; ?>

<?php if (!$this->category->isSection()) : ?>
    <?php if (!empty($this->topics)) : ?>
        <div class="row">
            <div class="col-md-12">
                <div class="float-end kunena-search-widget">
                    <?php echo $this->subLayout('Widget/Search')
                        ->set('catid', $this->category->id)
                        ->setLayout('topic'); ?>
                </div>

                <div class="float-start">
                    <?php echo $this->subLayout('Widget/Pagination/List')
                        ->set('pagination', $this->pagination)
                        ->set('display', true); ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <form action="<?php echo KunenaRoute::_('index.php?option=com_kunena'); ?>" method="post" id="categoryactions">
        <input type="hidden" name="view" value="topics" />
        <?php echo HTMLHelper::_('form.token'); ?>
        <div>
            <ul class="inline">
                <?php if ($categoryActions) : ?>
                    <li>
                        <?php echo implode('', $categoryActions); ?>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
        <?php if ($this->topics) : ?>
            <?php // The target of the arrow in the foot: not in the head of the table, which a phone and the cards hide (nothing happened then). ?>
            <a id="forumtop"></a>
            <table class="table<?php echo KunenaTemplate::getInstance()->borderless(); ?>">
                <thead>
                    <tr>
                        <th scope="col" class="center d-none d-md-table-cell">
                            <a href="#forumbottom" rel="nofollow" aria-label="<?php echo Text::_('COM_KUNENA_GEN_GOTOBOTTOM'); ?>">
                                <?php echo KunenaIcons::arrowdown(); ?>
                            </a>
                        </th>
                        <?php // With the boxes also on a phone: without it the box which selects all stood above the subjects. ?>
                        <th scope="col"<?php echo empty($this->topicActions) ? ' class="d-none d-md-table-cell"' : ''; ?>><?php echo Text::_('COM_KUNENA_GEN_SUBJECT'); ?></th>
                        <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_KUNENA_GEN_REPLIES'); ?>
                            / <?php echo Text::_('COM_KUNENA_GEN_HITS'); ?></th>
                        <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_KUNENA_GEN_LAST_POST'); ?></th>

                        <?php if (!empty($this->topicActions)) : ?>
                            <th scope="col" class="center"><label>
                                    <input class="kcheckall" type="checkbox" name="toggle" value="" aria-label="<?php echo Text::_('COM_KUNENA_CHECK_ALL'); ?>" />
                                </label>
                            </th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="category-item">
                    <?php
                    /** @var KunenaTopic $previous */
                    $previous = null;

                    foreach ($this->topics as $position => $topic) {
                        echo $this->subLayout('Topic/Row')
                            ->set('topic', $topic)
                            ->set('spacing', $previous && $previous->ordering != $topic->ordering)
                            ->set('position', 'kunena_topic_' . $position)
                            ->set('checkbox', !empty($this->topicActions))
                            ->setLayout('category');
                        $previous = $topic;
                    }
                    ?>
                </tbody>
                <tfoot>
                    <?php if ($this->topics) : ?>
                        <tr>
                            <td class="center d-none d-md-table-cell">
                                <a id="forumbottom"> </a>
                                <a href="#forumtop" rel="nofollow" aria-label="<?php echo $this->escape(Text::_('COM_KUNENA_GEN_GOTOTOP')); ?>">
                                    <span class="dropdown-divider"></span>
                                    <?php echo KunenaIcons::arrowup(); ?>
                                </a>
                            </td>
                            <td colspan="4">
                                <div class="form-group">
                                    <div class="input-group" role="group">
                                        <?php if (!empty($this->moreUri)) {
                                            echo HTMLHelper::_(
                                                'kunenaforum.link',
                                                $this->moreUri,
                                                Text::_('COM_KUNENA_MORE'),
                                                null,
                                                null,
                                                'follow'
                                            );
                                        } ?>

                                        <?php if (!empty($this->topicActions)) : ?>
                                            <?php echo HTMLHelper::_(
                                                'select.genericlist',
                                                $this->topicActions,
                                                'task',
                                                'class="form-select kchecktask" data-kunena-confirm-for="permdel" data-kunena-confirm-text="' . $this->escape(Text::_('COM_KUNENA_BULK_DELETE_CONFIRM')) . '" aria-label="' . Text::_('COM_KUNENA_BULK_ACTIONS_LABEL') . '"',
                                                'value',
                                                'text',
                                                0,
                                                'kchecktask'
                                            ); ?>

                                            <?php
                                            $statusAction = false;

                                            foreach ((array) $this->topicActions as $topicAction) {
                                                if (($topicAction->value ?? '') === 'status') {
                                                    $statusAction = true;
                                                }
                                            }

                                            if ($statusAction) {
                                                $statusOptions = [HTMLHelper::_('select.option', '-1', Text::_('COM_KUNENA_BULK_CHOOSE_STATUS'))];

                                                foreach (KunenaFactory::getTemplate()->getUserTopicIcons() as $statusIcon) {
                                                    $statusOptions[] = HTMLHelper::_('select.option', (string) $statusIcon->id, Text::_($statusIcon->title));
                                                }

                                                echo HTMLHelper::_('select.genericlist', $statusOptions, 'status_icon', 'class="form-select" disabled="disabled" aria-label="' . Text::_('COM_KUNENA_BULK_SET_STATUS') . '"', 'value', 'text', '-1', 'kcheckstatus');
                                            }
                                            ?>
                                            <?php if ($this->actionMove) : ?>
                                                <?php
                                                $options = [HTMLHelper::_('select.option', '0', Text::_('COM_KUNENA_BULK_CHOOSE_DESTINATION'))];
                                                echo HTMLHelper::_(
                                                    'kunenaforum.categorylist',
                                                    'target',
                                                    0,
                                                    $options,
                                                    [],
                                                    'class="form-select fbs" disabled="disabled" aria-label="' . Text::_('COM_KUNENA_BULK_CHOOSE_DESTINATION') . '"',
                                                    'value',
                                                    'text',
                                                    0,
                                                    'kchecktarget'
                                                );
                                                ?>
                                            <?php endif; ?>
                                            <?php // For every action, as the lists of topics: a moderator who may move none of the topics (a category of channels) had the actions and no button. ?>
                                            <button class="btn btn-outline-primary border" name="kcheckgo"
                                                type="submit"><?php echo Text::_('COM_KUNENA_GO') ?></button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tfoot>
            </table>
        <?php else : ?>
            <?php // A category without a topic says so (the page had its buttons only, and the end of a table which nothing opened). ?>
            <div class="alert alert-info">
                <?php echo Text::_('COM_KUNENA_VIEW_CATEGORY_NO_TOPICS'); ?>
                <?php echo $this->subLayout('Topic/List')->setLayout('languages'); ?>
            </div>
        <?php endif; ?>
    </form>

    <?php if ($this->topics) : ?>
        <div class="float-start">
            <?php echo $this->subLayout('Widget/Pagination/List')
                ->set('pagination', $this->pagination)
                ->set('display', true); ?>
        </div>
    <?php endif; ?>

    <div class="clearfix"></div>

    <?php if (!empty($this->moderators)) {
        echo $this->subLayout('Category/Moderators')
            ->set('moderators', $this->moderators);
    }
    ?>

    <?php if ($this->ktemplate->params->get('writeaccess')) : ?>
        <div><?php echo $this->subLayout('Widget/Writeaccess')->set('category', $this->category); ?></div>
    <?php endif; ?>

<?php endif; ?>