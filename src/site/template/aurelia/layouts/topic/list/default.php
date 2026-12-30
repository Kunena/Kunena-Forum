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

defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicTags;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

$cols            = !empty($this->actions) ? 6 : 7;
$colspan         = !empty($this->actions) ? 4 : 3;
// Of the page: the list in a tab of a profile has an input without a view, and a tab without topics showed the choice of the time.
$view            = Factory::getApplication()->getInput()->getWord('view');
$layout          = $this->input->getWord('layout');
// In the tabs of a profile the list is a part of the page, whose h1 is the name of the user: one h1 per page (the input of
// a tab has no view, the request of the page has).
$heading = Factory::getApplication()->getInput()->getWord('view') === 'user' ? 'h2' : 'h1';
$this->ktemplate = KunenaFactory::getTemplate();
$me              = KunenaUserHelper::getMyself();

if (KunenaConfig::getInstance()->ratingEnabled) {
    $this->addStyleSheet('rating.css');
}

// Reload the list in the background and make new topics blink.
if ($this->ktemplate->params->get('ajaxTopicList', 1)) {
    Factory::getApplication()->getDocument()->addScriptOptions(
        'com_kunena.topiclist',
        ['interval' => (int) $this->ktemplate->params->get('ajaxTopicListInterval', 30)]
    );
    $this->addScript('assets/js/topiclist.js');
}

// A page can show this list more than once (in the tabs of a profile): the ids of its elements stay unique on the page.
$ids = [
    'filter'     => $this->uniqueId('ktopicsfilter'),
    'form'       => $this->uniqueId('ktopicsform'),
    'bottom'     => $this->uniqueId('forumbottom'),
    'time'       => $this->uniqueId('filter-time'),
    'timeselect' => $this->uniqueId('timeselect'),
    'top'        => $this->uniqueId('forumtop'),
    'task'       => $this->uniqueId('kchecktask'),
    'target'     => $this->uniqueId('kchecktarget'),
    'status'     => $this->uniqueId('kcheckstatus'),
    'sel'        => $this->uniqueId('sel'),
];

// Another period is a new list, which begins with its first page: the address of a later page has the start in it.
$firstPage = KunenaRoute::firstPageOfList(Uri::getInstance()->toString());
?>
<div class="row">
    <div class="col-md-12">        
        <div class="float-start">
            <?php echo '<' . $heading . '>'; ?>
                <?php echo $this->escape($this->headerText); ?>

                <?php if ($layout != 'unread') : ?>
                    <small class="d-none d-sm-block" data-ktopics-count>
                        (<?php echo KunenaCategory::getInstance()->totalCount($this->pagination->total); ?>)
                    </small>
                <?php endif; ?>
                <?php
                // The topics of the page with posts which the user has not read (not on the list of the unread topics itself).
                $unreadTopics = $layout != 'unread' && KunenaUserHelper::getMyself()->exists()
                    ? \count(array_filter((array) $this->topics, static fn ($topic): bool => (int) $topic->unread > 0)) : 0;
                ?>
                <?php // Always there, hidden without a number: topiclist.js gives it the one of the list it loads. ?>
                <span class="badge bg-success" data-ktopics-unread<?php echo $unreadTopics ? '' : ' hidden'; ?>><?php echo Text::plural('COM_KUNENA_LIST_N_UNREAD_TOPICS', $unreadTopics); ?></span>
            <?php echo '</' . $heading . '>'; ?>
        </div>

        <?php // Only a list with a period ("Topics need attention" has none, and showed the button alone). ?>
        <?php if ($view != 'user' && isset($this->state)) : ?>
            <div class="float-end" id="<?php echo $ids['time']; ?>">
                <form action="<?php echo $this->escape($firstPage); ?>"
                      id="<?php echo $ids['timeselect']; ?>" name="timeselect"
                      method="post" target="_self" class="form-inline d-none d-sm-block">
                    <div class="d-flex gap-2 align-items-center">
                        <?php $this->displayTimeFilter($ids['sel']); ?>
                        <button type="submit" class="btn btn-sm btn-outline-primary"><?php echo Text::_('COM_KUNENA_FILTER_APPLY'); ?></button>
                    </div>
                    <?php echo HTMLHelper::_('form.token'); ?>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
if ($this->config->enableForumJump && !$this->embedded && $this->topics) {
    echo $this->subLayout('Widget/Forumjump')->set('categorylist', $this->categorylist);
} ?>

<?php if (!empty($this->filterBar)) : ?>
    <?php
    $filterCategories = HTMLHelper::_(
        'kunenaforum.categorylist',
        'catid',
        0,
        [HTMLHelper::_('select.option', '0', Text::_('COM_KUNENA_FILTER_ALL_CATEGORIES'))],
        [],
        'class="form-select form-select-sm" aria-label="' . Text::_('COM_KUNENA_CATEGORY') . '"',
        'value',
        'text',
        $this->input->getInt('catid', 0),
        'kfilter-catid'
    );
    // The address without the filters: the other parameters (non SEF addresses, userid, ...) stay.
    $filterBase     = Uri::getInstance()->toString(['scheme', 'host', 'port', 'path']);
    $filterKeep     = array_filter(
        array_diff_key(Uri::getInstance()->getQuery(true), array_flip(['fq', 'fauthor', 'fstatus', 'ftag', 'flang', 'catid', 'start', 'limitstart'])),
        is_scalar(...)
    );
    $filterResetUrl = $filterBase . ($filterKeep !== [] ? '?' . http_build_query($filterKeep) : '');
    $statusOptions = [
        ''          => 'COM_KUNENA_FILTER_STATUS_ALL',
        'noreplies' => 'COM_KUNENA_FILTER_STATUS_NOREPLIES',
        'replied'   => 'COM_KUNENA_FILTER_STATUS_REPLIED',
        'sticky'    => 'COM_KUNENA_FILTER_STATUS_STICKY',
        'locked'    => 'COM_KUNENA_FILTER_STATUS_LOCKED',
        'poll'      => 'COM_KUNENA_FILTER_STATUS_POLL',
    ];
    ?>
    <form action="<?php echo $this->escape($filterBase); ?>" method="get"
          id="<?php echo $ids['filter']; ?>" class="row g-2 align-items-center mt-2 mb-3" role="search">
        <?php foreach ($filterKeep as $keepKey => $keepValue) : ?>
            <input type="hidden" name="<?php echo $this->escape($keepKey); ?>" value="<?php echo $this->escape($keepValue); ?>"/>
        <?php endforeach; ?>
        <div class="col-12 col-md-3">
            <?php echo $filterCategories; ?>
        </div>
        <div class="col-6 col-md-2">
            <select name="fstatus" class="form-select form-select-sm" aria-label="<?php echo Text::_('COM_KUNENA_FILTER_STATUS'); ?>">
                <?php foreach ($statusOptions as $value => $label) : ?>
                    <option value="<?php echo $value; ?>"<?php echo $this->filters['status'] === $value ? ' selected' : ''; ?>><?php echo Text::_($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php $filterTags = KunenaTopicTags::isEnabled() ? KunenaTopicTags::getAvailable() : []; ?>
        <?php if ($filterTags !== []) : ?>
            <div class="col-6 col-md-2">
                <select name="ftag" class="form-select form-select-sm" aria-label="<?php echo Text::_('COM_KUNENA_FILTER_TAG'); ?>">
                    <option value="0"><?php echo Text::_('COM_KUNENA_FILTER_ALL_TAGS'); ?></option>
                    <?php foreach ($filterTags as $filterTag) : ?>
                        <option value="<?php echo (int) $filterTag->id; ?>"<?php echo (int) $this->filters['tag'] === (int) $filterTag->id ? ' selected' : ''; ?>><?php echo $this->escape($filterTag->title); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-6 col-md-3">
            <input type="search" name="fq" value="<?php echo $this->escape($this->filters['q']); ?>" class="form-control form-control-sm"
                   placeholder="<?php echo Text::_('COM_KUNENA_FILTER_SUBJECT'); ?>" aria-label="<?php echo Text::_('COM_KUNENA_FILTER_SUBJECT'); ?>" autocomplete="off"/>
        </div>
        <?php if (KunenaMultilanguage::isEnabled()) : ?>
            <div class="col-6 col-md-2">
                <select name="flang" class="form-select form-select-sm" data-default="<?php echo $this->escape(KunenaMultilanguage::getCurrent()); ?>" aria-label="<?php echo Text::_('COM_KUNENA_FILTER_LANGUAGE'); ?>">
                    <option value="all"<?php echo $this->filters['language'] === 'all' ? ' selected' : ''; ?>><?php echo Text::_('COM_KUNENA_FILTER_ALL_LANGUAGES'); ?></option>
                    <?php foreach (KunenaMultilanguage::getLanguages() as $languageCode => $languageTitle) : ?>
                        <option value="<?php echo $this->escape($languageCode); ?>"<?php echo $this->filters['language'] === $languageCode ? ' selected' : ''; ?>><?php echo $this->escape($languageTitle); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-6 col-md-2">
            <input type="search" name="fauthor" value="<?php echo $this->escape($this->filters['author']); ?>" class="form-control form-control-sm"
                   placeholder="<?php echo Text::_('COM_KUNENA_FILTER_AUTHOR'); ?>" aria-label="<?php echo Text::_('COM_KUNENA_FILTER_AUTHOR'); ?>" autocomplete="off"/>
        </div>
        <div class="col-6 col-md-2 text-end">
            <button type="submit" class="btn btn-sm btn-outline-primary"><?php echo Text::_('COM_KUNENA_FILTER_APPLY'); ?></button>
            <a href="<?php echo $this->escape($filterResetUrl); ?>" class="btn btn-sm btn-outline-secondary" data-ktopics-reset><?php echo Text::_('COM_KUNENA_FILTER_RESET'); ?></a>
        </div>
    </form>
<?php endif; ?>

<div class="float-end">
    <?php echo $this->subLayout('Widget/Search')
        ->set('catid', 'all')
        ->setLayout('topic'); ?>
</div>

<div class="float-start" data-ktopics-pagination>
    <?php echo $this->subLayout('Widget/Pagination/List')
        ->set('pagination', $this->pagination->setDisplayedPages(4))
        ->set('display', true); ?>
</div>

<div class="kfrontend shadow-lg rounded mt-4 border">
    <form action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topics'); ?>" method="post"
          name="ktopicsform"
          id="<?php echo $ids['form']; ?>">
        <?php echo HTMLHelper::_('form.token'); ?>
        <?php // The list of a member has actions for his subscriptions too: without his id "Unsubscribe" took the ones of the moderator who opened it. ?>
        <?php if ($view == 'user' || (isset($this->state) && $this->state->get('list.mode') === 'subscriptions' && !empty($this->user->userid))) : ?>
            <input type="hidden" name="userid" value="<?php echo $this->user->userid; ?>"/>
        <?php endif; ?>
        <?php // The target of the arrow in the foot: not in the head of the table, which a phone and the cards hide (nothing happened then). ?>
        <a id="<?php echo $ids['top']; ?>"></a>
        <table class="table<?php echo KunenaTemplate::getInstance()->borderless(); ?> shadow-lg rounded">
            <thead>
            <tr>
                <th scope="col" class="center d-none d-md-table-cell">
                    <a href="#<?php echo $ids['bottom']; ?>" rel="nofollow" aria-label="<?php echo Text::_('COM_KUNENA_GEN_GOTOBOTTOM'); ?>">
                        <?php echo KunenaIcons::arrowdown(); ?>
                    </a>
                </th>
                <?php // With the boxes also on a phone: without it the box which selects all stood above the subjects. ?>
                <th scope="col"<?php echo empty($this->actions) ? ' class="d-none d-md-table-cell"' : ''; ?>><?php echo Text::_('COM_KUNENA_GEN_SUBJECT'); ?></th>
                <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_KUNENA_GEN_REPLIES'); ?>
                    / <?php echo Text::_('COM_KUNENA_GEN_HITS'); ?></th>
                <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_KUNENA_GEN_LAST_POST'); ?></th>

                <?php if (!empty($this->actions)) : ?>
                    <th scope="col" class="center"><label>
                            <input class="kcheckall" type="checkbox" name="toggle" value="" aria-label="<?php echo Text::_('COM_KUNENA_CHECK_ALL'); ?>"/>
                        </label>
                    </th>
                <?php endif; ?>
            </tr>
            </thead>
            <tfoot>
            <tr>
                <td class="center d-none d-md-table-cell">
                    <a id="<?php echo $ids['bottom']; ?>"> </a>
                    <a href="#<?php echo $ids['top']; ?>" rel="nofollow" aria-label="<?php echo $this->escape(Text::_('COM_KUNENA_GEN_GOTOTOP')); ?>">
                        <span class="dropdown-divider"></span>
                        <?php echo KunenaIcons::arrowup(); ?>
                    </a>
                </td>
                <?php if (!empty($this->actions) || !empty($this->moreUri)) : ?>
                    <td colspan="5">
                        <div class="form-group">
                            <div class="input-group" role="group">
                                <?php if (!empty($this->topics) && !empty($this->moreUri)) {
                                    echo HTMLHelper::_('kunenaforum.link', $this->moreUri, Text::_('COM_KUNENA_MORE'), null, 'btn btn-outline-primary float-start', 'follow');
                                } ?>
                                <?php if (!empty($this->actions)) : ?>
                                    <?php echo HTMLHelper::_('select.genericlist', $this->actions, 'task', 'class="form-select kchecktask" data-kunena-confirm-for="permdel" data-kunena-confirm-text="' . $this->escape(Text::_('COM_KUNENA_BULK_DELETE_CONFIRM')) . '" aria-label="' . Text::_('COM_KUNENA_BULK_ACTIONS_LABEL') . '"', 'value', 'text', 0, $ids['task']); ?>
                                    <?php if (isset($this->actions['move'])) :
                                        $options = [HTMLHelper::_('select.option', '0', Text::_('COM_KUNENA_BULK_CHOOSE_DESTINATION'))];
                                        echo HTMLHelper::_('kunenaforum.categorylist', 'target', 0, $options, [], 'class="form-select fbs" disabled="disabled" aria-label="' . Text::_('COM_KUNENA_BULK_CHOOSE_DESTINATION') . '"', 'value', 'text', 0, $ids['target']);
                                    endif; ?>
                                    <?php if (isset($this->actions['status'])) :
                                        $statusOptions = [HTMLHelper::_('select.option', '-1', Text::_('COM_KUNENA_BULK_CHOOSE_STATUS'))];

                                        foreach (KunenaFactory::getTemplate()->getUserTopicIcons() as $statusIcon) {
                                            $statusOptions[] = HTMLHelper::_('select.option', (string) $statusIcon->id, Text::_($statusIcon->title));
                                        }

                                        echo HTMLHelper::_('select.genericlist', $statusOptions, 'status_icon', 'class="form-select" disabled="disabled" aria-label="' . Text::_('COM_KUNENA_BULK_SET_STATUS') . '"', 'value', 'text', '-1', $ids['status']);
                                    endif; ?>
                                    <button type="submit" name="kcheckgo"
                                            class="btn btn-outline-primary border"><?php echo Text::_('COM_KUNENA_GO') ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                <?php endif; ?>
                <td></td>
                <td></td>
                <td></td>
            </tr>
            </tfoot>
            <tbody class="topic-list">
            <?php if (empty($this->topics) && empty($this->subcategories)) : ?>
                <tr>
                    <td colspan="4" class="text-center fw-bold">
                        <?php echo Text::_('COM_KUNENA_VIEW_NO_TOPICS') ?>
                        <?php // Not in the lists of a profile: they do not read the language of the address. ?>
                        <?php echo $this->embedded ? '' : $this->subLayout('Topic/List')->setLayout('languages'); ?>
                    </td>
                </tr>
            <?php else : ?>
                <?php $counter = 2; ?>

                <?php foreach ($this->topics as $i => $topic) {
                    echo $this->subLayout('Topic/Row')
                        ->set('topic', $topic)
                        ->set('position', 'kunena_topic_' . $i)
                        ->set('checkbox', !empty($this->actions));

                    if ($this->ktemplate->params->get('displayModule')) {
                        echo $this->subLayout('Widget/Module')
                            ->set('position', 'kunena_topic_' . $counter++)
                            ->set('cols', $cols)
                            ->setLayout('table_row');
                    }
                } ?>
            <?php endif; ?>
            </tbody>
        </table>
    </form>
</div>

<div class="float-start" data-ktopics-pagination>
    <?php echo $this->subLayout('Widget/Pagination/List')
        ->set('pagination', $this->pagination->setDisplayedPages(4))
        ->set('display', true); ?>
</div>

<div class="clearfix"></div>

