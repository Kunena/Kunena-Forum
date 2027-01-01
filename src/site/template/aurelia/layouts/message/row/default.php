<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Message
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Template\KunenaTemplate;

$this->addStyleSheet('rating.css');

$message         = $this->message;
$topic           = $message->getTopic();
$userTopic       = $topic->getUserTopic();
$category        = $message->getCategory();
$this->ktemplate = KunenaFactory::getTemplate();
$config          = KunenaFactory::getConfig();
$avatar          = $config->avatarOnCategory ? $topic->getLastPostAuthor()->getAvatarImage(KunenaFactory::getTemplate()->params->get('avatarType'), 'thumb') : null;
$cols            = empty($this->checkbox) ? 5 : 6;
$txt             = $topic->getActions();
$topicPages      = $topic->getPagination(null, KunenaConfig::getInstance()->messagesPerPage, 3);

?>
<tr class="category<?php echo $this->escape($category->class_sfx) . $txt; ?>">
    <?php
    if ($topic->unread) :
        ?>
        <th scope="row" class="d-none d-md-table-cell topic-item-unread">
            <?php echo $this->getTopicLink($topic, $this->message, $topic->getIcon($topic->getCategory()->iconset), $topic->subject, null, $category, true, false); ?>
        </th>
    <?php else :
        ?>
        <th scope="row" class="d-none d-md-table-cell">
            <?php echo $this->getTopicLink($topic, $this->message, $topic->getIcon($topic->getCategory()->iconset), $topic->subject, null, $category, true, false); ?>
        </th>
    <?php endif; ?>
    <td>
        <div>
            <?php
            if ($this->ktemplate->params->get('labels') != 0) {
                echo $this->subLayout('Widget/Label')->set('topic', $topic)->setLayout('default');
            }

            // The link opens the post of the row, also with unread posts in its topic: a bookmark opened another post.
            if ($topic->unread) {
                echo $this->getTopicLink(
                    $topic,
                    $this->message,
                    $this->escape($topic->subject) .
                        '<sup class="knewchar" dir="ltr">(' . (int) $topic->unread . ' ' . Text::_('COM_KUNENA_A_GEN_NEWCHAR') . ')</sup>',
                    null,
                    KunenaTemplate::getInstance()->tooltips() . ' topictitle',
                    $category,
                    true,
                    false
                );
            } else {
                echo $this->getTopicLink($topic, $this->message, null, null, KunenaTemplate::getInstance()->tooltips() . ' topictitle', $category, true, false);
            }

            echo $this->subLayout('Widget/Rating')->set('config', $config)->set('category', $category)->set('topic', $topic)->setLayout('default'); ?>
        </div>
        <div class="float-end">
            <?php if ($userTopic->favorite) :
                ?>
                <span <?php echo KunenaTemplate::getInstance()->tooltips(true); ?> data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_FAVORITE'); ?>"><?php echo KunenaIcons::star(); ?></span>
            <?php endif; ?>

            <?php if ($userTopic->posts) :
                ?>
                <span <?php echo KunenaTemplate::getInstance()->tooltips(true); ?> data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_MYPOSTS'); ?>"><?php echo KunenaIcons::flag(); ?></span>
            <?php endif; ?>

            <?php if ($topic->attachments) :
                ?>
                <span <?php echo KunenaTemplate::getInstance()->tooltips(true); ?> data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_ATTACH'); ?>"><?php echo KunenaIcons::attach(); ?></span>
            <?php endif; ?>

            <?php if ($topic->poll_id && $config->pollEnabled && $category->allowPolls) :
                ?>
                <span <?php echo KunenaTemplate::getInstance()->tooltips(true); ?> data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_ADMIN_POLLS'); ?>"><?php echo KunenaIcons::poll(); ?></span>
            <?php endif; ?>
        </div>

        <div class="started">
            <?php // Who wrote the post of the row: a moderator ticks the posts which wait for approval here, and saw the names of others only. ?>
            <?php echo $message->getAuthor()->getLink(null, null, '', '', null, $category->id); ?>
            <?php if ($config->postDateFormat != 'none') : ?>
                · <?php echo $message->getTime()->toKunena('config_postDateFormat'); ?>
            <?php endif; ?>
            <br />
            <span class="ktopic-category"> <?php echo Text::sprintf('COM_KUNENA_CATEGORY_X', $this->getCategoryLink($topic->getCategory(), null, $topic->getCategory()->description, KunenaTemplate::getInstance()->tooltips())) ?></span>
            <br />
            <?php echo Text::_('COM_KUNENA_TOPIC_STARTED_ON') ?>
            <?php if ($config->postDateFormat != 'none') :
                ?>
                <?php echo $topic->getFirstPostTime()->toKunena('config_postDateFormat'); ?>,
            <?php endif; ?>
            <?php echo Text::_('COM_KUNENA_BY') ?>
            <?php echo $topic->getAuthor()->getLink(null, Text::sprintf('COM_KUNENA_VIEW_USER_LINK_TITLE', $topic->getFirstPostAuthor()->getName()), '', '', KunenaTemplate::getInstance()->tooltips(), $category->id); ?>
            <div class="float-end">
                <?php if ($topic->locked != 0) :
                    ?>
                    <?php echo $this->subLayout('Widget/Lock')->set('topic', $topic); ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="klastpostphone d-block d-sm-none">
            <?php echo $this->getTopicLink($topic, 'last', Text::_('COM_KUNENA_GEN_LAST_POST'), null, null, $category, false, true); ?>
            <?php
            if ($config->postDateFormat != 'none') :
                ?>
                <?php echo $topic->getLastPostTime()->toKunena('config_postDateFormat'); ?> <br>
            <?php endif; ?>
            <?php echo Text::_('COM_KUNENA_BY') . ' ' . $topic->getLastPostAuthor()->getLink(null, null, '', '', null, $category->id); ?>
        </div>

        <div class="float-start">
            <?php echo $this->subLayout('Widget/Pagination/List')->set('pagination', $topicPages)->setLayout('simple'); ?>
        </div>
    </td>

    <td class="d-none d-md-table-cell">
        <div class="replies"><?php echo Text::_('COM_KUNENA_GEN_REPLIES'); ?>:<span class="repliesnum"><?php echo $this->formatLargeNumber($topic->getReplies()); ?></span></div>
        <div class="views"><?php echo Text::_('COM_KUNENA_GEN_HITS'); ?>:<span class="viewsnum"><?php echo $this->formatLargeNumber($topic->hits); ?></span></div>
    </td>

    <td class="d-none d-md-table-cell">
        <div class="row">
            <?php if ($config->avatarOnCategory) :
                ?>
                <div class="col-6 col-md-3">
                    <?php // The avatar is the one of the last poster: the link goes to him (it went to the author of the listed post). ?>
                    <?php echo $topic->getLastPostAuthor()->getLink($avatar, Text::sprintf('COM_KUNENA_VIEW_USER_LINK_TITLE', $topic->getLastPostAuthor()->getName()), '', '', KunenaTemplate::getInstance()->tooltips(), $category->id, $config->avatarEdit); ?>
                </div>
                <div class="col-6 col-md-9">
            <?php else :
                ?>
                    <div class="col-md-12">
            <?php endif; ?>
                    <span class="lastpostlink"><?php echo $this->getTopicLink($topic, 'last', Text::_('COM_KUNENA_GEN_LAST_POST'), null, KunenaTemplate::getInstance()->tooltips(), $category, false, true); ?>
                        <?php echo ' ' . Text::_('COM_KUNENA_BY') . ' ' . $topic->getLastPostAuthor()->getLink(null, Text::sprintf('COM_KUNENA_VIEW_USER_LINK_TITLE', $topic->getLastPostAuthor()->getName()), '', '', KunenaTemplate::getInstance()->tooltips(), $category->id); ?>
                    </span>
                    <br>
                    <span class="datepost"><?php echo $topic->getLastPostTime()->toKunena('config_postDateFormat'); ?></span>
                    </div>
                </div>
    </td>

    <?php if (!empty($this->checkbox)) :
        ?>
        <td class="center">
            <label>
                <input class="kcheck" type="checkbox" name="posts[<?php echo $message->id; ?>]" value="1"
                       aria-label="<?php echo $this->escape(Text::sprintf('COM_KUNENA_SELECT_POST_NAMED', $topic->subject)); ?>" />
            </label>
        </td>
    <?php endif; ?>

    <?php
    if (!empty($this->position)) {
        echo $this->subLayout('Widget/Module')
            ->set('position', $this->position)
            ->set('cols', $cols)
            ->setLayout('table_row');
    }
    ?>
</tr>