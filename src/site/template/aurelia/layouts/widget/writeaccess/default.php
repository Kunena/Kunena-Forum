<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

$me     = KunenaUserHelper::getMyself();
$config = KunenaFactory::getConfig();

// The page of a category gives its category, the page of a topic the id of the topic.
$topic    = isset($this->category) ? null : KunenaTopicHelper::get($this->id);
$category = $topic ? $topic->getCategory() : $this->category;
$canReply = $topic ? $topic->isAuthorised('reply') : $category->isAuthorised('topic.reply');

// [allowed, the language key of the right].
$rights = [
    [$category->isAuthorised('topic.create'), 'COM_KUNENA_ACCESS_ALLOWED_CREATETOPIC'],
    [$canReply, 'COM_KUNENA_ACCESS_ALLOWED_REPLY'],
];

if ($canReply || ($topic && $topic->isAuthorised('edit'))) {
    // The checks of the upload itself: a moderator of the category only was told that he may not add files.
    $rights[] = [$category->isAuthorised('topic.post.attachment.createimage'), 'COM_KUNENA_ACCESS_ALLOWED_IMAGE_ADDATTACH'];
    $rights[] = [$category->isAuthorised('topic.post.attachment.createfile'), 'COM_KUNENA_ACCESS_ALLOWED_ADDATTACH'];
}

// The edit of a post depends on the posts of the topic: not on the page of a category.
if ($topic) {
    // The rule of the edit itself (KunenaMessage): a moderator may always, a member his own posts in a topic which is not locked, as the option
    // says. The box refused the moderators who had not written the last (or the first) post, and allowed what the forum refuses.
    $canEdit = $me->isModerator($category) || ($topic->isAuthorised('post.edit') && $topic->getUserTopic()->posts && match ((int) $config->userEdit) {
        0       => false,
        2       => !$topic->getReplies(),
        3       => $topic->getLastPostAuthor()->userid == $me->userid,
        4       => $topic->getFirstPostAuthor()->userid == $me->userid,
        default => true,
    });

    $rights[] = [$canEdit, 'COM_KUNENA_ACCESS_ALLOWED_EDITPOST'];
}
?>

<div class="kfrontend shadow-lg rounded mt-4 border">
    <div class="btn-toolbar float-end">
        <div class="btn-group">
            <button type="button" class="btn btn-outline-primary border btn-sm" data-bs-toggle="collapse"
                data-bs-target="#writeaccess" aria-controls="writeaccess" aria-expanded="true"
                aria-label="<?php echo $this->escape(Text::sprintf('COM_KUNENA_TOGGLE_NAMED', Text::_('COM_KUNENA_WRITEACCESS'))); ?>"><?php echo KunenaIcons::collapse(); ?></button>
        </div>
    </div>

    <h3 class="btn-link">
        <?php echo Text::_('COM_KUNENA_WRITEACCESS'); ?>
    </h3>

    <div class="row-fluid collapse show" id="writeaccess">
        <div class="card card-block bg-faded p-2">
            <ul class="unstyled col-md-6">
                <?php foreach ($rights as [$allowed, $right]) : ?>
                    <li>
                        <b><?php echo Text::_($allowed ? 'COM_KUNENA_ACCESS_ALLOWED' : 'COM_KUNENA_ACCESS_NOTALLOWED'); ?></b> <?php echo Text::_($right); ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>