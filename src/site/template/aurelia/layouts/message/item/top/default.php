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
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHistory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicAnswer;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;

$message              = $this->message;
$category             = $message->getCategory();
$isReply              = $this->message->id != $this->topic->first_post_id;
$signature            = $this->profile->getSignature();
$attachments          = KunenaAttachmentHelper::sort(
    $message->getAttachments(),
    $this->ktemplate->params->get('attachmentsOrderBy', 'id'),
    $this->ktemplate->params->get('attachmentsOrderDir', 'asc')
);
$attachs              = $message->getNbAttachments();
// The author of the topic is a member: a guest (or an anonymous) reply in a topic started by a guest was shown as the author (0 is 0).
$topicStarter         = $this->message->userid > 0 && $this->topic->first_post_userid == $this->message->userid;
$subjectlengthmessage = $this->ktemplate->params->get('SubjectLengthMessage', 20);
$displayAttachments   = false;

foreach ($attachments as $attachment) {
    if (!$attachment->inline) {
        $displayAttachments = true;
        break;
    }
}

if ($this->config->orderingSystem == 'mesid') {
    $this->numLink = $this->location;
} else {
    $this->numLink = $message->replynum;
}
?>

<small class="text-muted float-end">
    <?php if ($this->ipLink && !empty($this->message->ip)) :
    ?>
        <?php echo KunenaIcons::ip(); ?>
        <span class="ip"> <?php echo $this->ipLink; ?> </span>
        <?php if ($this->ipMatchesCount > 0) : ?>
            <span class="badge bg-warning text-dark ms-1" data-bs-toggle="tooltip" title="<?php echo $this->escape($this->ipMatchesText); ?>"><?php echo (int) $this->ipMatchesCount; ?><span class="visually-hidden"> <?php echo $this->escape($this->ipMatchesText); ?></span></span>
        <?php endif; ?>
    <?php endif; ?>
    <?php echo KunenaIcons::clock(); ?>
    <?php echo $message->getTime()->toSpan('config_postDateFormat', 'config_postDateFormatHover'); ?>
    <?php
    if ($message->modified_time) :
    ?> - <?php echo KunenaIcons::edit() . ' ' . $message->getModifiedTime()->toSpan('config_postDateFormat', 'config_postDateFormatHover');
                endif; ?>
    <a href="#<?php echo $this->message->id; ?>" id="<?php echo $this->message->id; ?>" rel="canonical">#<?php echo $this->numLink; ?></a>
</small>
<div class="clear-fix"></div>
<?php if ($message->hold == 1 && $message->scheduled_time > 0) : ?>
    <div class="clearfix"></div>
    <div class="alert alert-warning kmsg-scheduled" role="status">
        <?php echo KunenaIcons::clock(); ?>
        <?php echo Text::sprintf('COM_KUNENA_MESSAGE_SCHEDULED_FOR', KunenaDate::getInstance($message->scheduled_time)->toKunena('datetime')); ?>
    </div>
<?php endif; ?>
<?php if ($isReply && KunenaTopicAnswer::isAnswer($this->topic, $message) && (int) $message->hold === 0) : ?>
    <div class="clearfix"></div>
    <p class="kmsg-answer mb-2">
        <span class="badge bg-success"><?php echo KunenaIcons::check(); ?> <?php echo Text::_('COM_KUNENA_MESSAGE_ACCEPTED_ANSWER'); ?></span>
    </p>
<?php endif; ?>
<div class="horizontal-message">
    <div class="profile-horizontal-top">
        <?php echo $this->subLayout('User/Profile')
        ->set('user', $this->profile)
        ->setLayout('horizontal')
        ->set('topic_starter', $topicStarter)
        ->set('category_id', $this->category->id)
        ->set('ktemplate', $this->ktemplate)
        ->set('config', $this->config); ?>
    </div>
    <div class="badger-left badger-info <?php if ($message->getAuthor()->isModerator()) :
                                        ?> badger-moderator <?php
                                        endif; ?> message-<?php echo $this->message->getState(); ?>">
        <div class="kmessage">
            <div class="mykmsg-header">
                <?php
                $langstr = $isReply ? 'COM_KUNENA_MESSAGE_REPLIED_NEW' : 'COM_KUNENA_MESSAGE_CREATED_NEW';
                echo Text::sprintf($langstr, $message->getAuthor()->getLink(), $this->getTopicLink($this->message->getTopic(), $this->message, $this->message->displayField('subject'), null, KunenaTemplate::getInstance()->tooltips() . ' topictitle', $category, true, false)); ?>
                <?php
                // Not with the private messages turned off, and not an empty box for a private part which has a file only.
                if ($this->pmHasBody && $this->config->privateMessage) : ?>
                    <div class="kmsg">
                        <div class="kmsgtext-hide">
                            <?php foreach($this->message->pm as $pm) {
                                echo $pm->displayField('body');
                            } ?>
                        </div>
                    </div>
                <?php endif ?>
            </div>
            <div class="horizontal-message-text">
                <div class="kmsg">
                    <?php if (!$this->me->userid && !$isReply) :
                        echo $message->displayField('message');
                    else :
                        echo (!$this->me->userid && $this->message->getCategory()->hidesRepliesForGuests()) ? Text::_('COM_KUNENA_TEASER_TEXT') : $this->message->displayField('message');
                    endif; ?>
                </div>
            </div>
            <?php if ($signature) :
            ?>
                <div class="ksig">
                    <hr>
                    <span class="ksignature"><?php echo $signature; ?></span>
                </div>
            <?php endif ?>
        </div>
    </div>
</div>
<?php if ($this->config->reportMsg && $this->me->exists()) : ?>
    <div class="report pb-5">
        <?php echo KunenaLayout::factory('Widget/Button')
            ->setProperties([
                'url'   => '#report' . $message->id . '', 'name' => 'report', 'scope' => 'message',
                'type'  => 'user', 'id' => 'btn_report', 'normal' => '', 'icon' => KunenaIcons::reportname(),
                'modal' => 'modal', 'pullright' => 'pullright',
            ]); ?>
    </div>
    <?php if ($this->me->isModerator($this->topic->getCategory()) || $this->config->userReport || !$this->config->userReport && $this->me->userid != $this->message->userid) : ?>
        <dialog id="report<?php echo $this->message->id; ?>" class="kunena-dialog" aria-labelledby="reportModalLabel<?php echo $this->message->id; ?>">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="reportModalLabel<?php echo $this->message->id; ?>">
                        <?php echo Text::_('COM_KUNENA_REPORT_TO_MODERATOR'); ?>
                    </h2>
                    <button type="button" class="btn-close" command="close" commandfor="report<?php echo $this->message->id; ?>" aria-label="<?php echo Text::_('JLIB_HTML_BEHAVIOR_CLOSE'); ?>"></button>
                </div>
                <div class="modal-body">
                    <?php echo $this->subRequest('Topic/Report')->set('id', $this->topic->id); ?>
                </div>
            </div>
        </dialog>
        <div class="clearfix"></div>
    <?php endif; ?>
<?php endif; ?>
<?php if (!empty($attachments) && $displayAttachments && $attachs->readable && $attachs->totalNonProtected > 0) : ?>
        <div class="card mx-2 mb-4">
            <div class="card-header px-4"><?php echo Text::_('COM_KUNENA_ATTACHMENTS'); ?></div>
            <div class="card-body kattach p-4">
                <ul class="thumbnails list-unstyled d-flex flex-wrap gap-3 mb-0">
                    <?php foreach ($attachments as $attachment) :
                    if (!$attachment->inline) : ?>
                            <?php if ($attachment->isAudio()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('audio') . '</li>'; ?>
                            <?php elseif ($attachment->isVideo()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('video') . '</li>'; ?>
                            <?php else : ?>
                                <li class="text-center">
                                    <div class="thumbnail">
                                        <?php echo $attachment->getLayout()->render('thumbnail'); ?>
                                        <?php echo $attachment->getLayout()->render('textlink'); ?>
                                    </div>
                                </li>
                            <?php endif; ?>                            
                         <?php elseif ($attachment->protected > 0): ?>
                         		<?php if ($attachment->isAudio()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('audio') . '</li>'; ?>
                            <?php elseif ($attachment->isVideo()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('video') . '</li>'; ?>
                            <?php else : ?>
                                <li class="text-center">
                                    <div class="thumbnail">
                                        <?php echo $attachment->getLayout()->render('thumbnail'); ?>
                                        <?php echo $attachment->getLayout()->render('textlink'); ?>
                                    </div>
                                </li>
                             <?php endif; ?>   
                         <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <div class="clearfix"></div>
    <?php elseif ($attachs->totalNonProtected > 0 && !$this->me->exists()) :
        if ($attachs->image > 0 && !$this->config->showImgForGuest) {
            if ($attachs->image > 1) {
                echo KunenaLayout::factory('BBCode/Image')->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG_MULTIPLES'))->setLayout('unauthorised');
            } else {
                echo KunenaLayout::factory('BBCode/Image')->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG_SIMPLE'))->setLayout('unauthorised');
            }
        }

        if ($attachs->file > 0 && !$this->config->showFileForGuest) {
            if ($attachs->file > 1) {
                echo KunenaLayout::factory('BBCode/Image')->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE_MULTIPLES'))->setLayout('unauthorised');
            } else {
                echo KunenaLayout::factory('BBCode/Image')->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE_SIMPLE'))->setLayout('unauthorised');
            }
        } ?>
    <?php elseif ($attachs->totalProtected > 0 && $this->config->privateMessage && $this->me->isModerator($this->topic->getCategory())) : ?>
    	<div class="card mx-2 mb-4">
    <div class="card-header px-4"><?php echo Text::_('COM_KUNENA_ATTACHMENTS'); ?></div>
            <div class="card-body kattach p-4">
                <ul class="thumbnails list-unstyled d-flex flex-wrap gap-3 mb-0">
                    <?php foreach ($attachments as $attachment) :
                     if ($attachment->protected > 0) : ?>
                            <?php if ($attachment->isAudio()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('audio') . '</li>'; ?>
                            <?php elseif ($attachment->isVideo()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('video') . '</li>'; ?>
                            <?php else : ?>
                                <li class="text-center">
                                    <div class="thumbnail">
                                        <?php echo $attachment->getLayout()->render('thumbnail'); ?>
                                        <?php echo $attachment->getLayout()->render('textlink'); ?>
                                    </div>
                                </li>
                            <?php endif; ?>                            
                         <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <div class="clearfix"></div>
    <?php endif; ?>

<?php if (!empty($attachments) && $displayAttachments && $this->config->privateMessage && $this->me->isModerator($this->topic->getCategory())) : ?>
	<div class="card mx-2 mb-4">
            <div class="card-header px-4"><?php echo Text::_('COM_KUNENA_ATTACHMENTS'); ?></div>
            <div class="card-body kattach p-4">
                <ul class="thumbnails list-unstyled d-flex flex-wrap gap-3 mb-0">
                    <?php foreach ($attachments as $attachment) :
                    if ($attachment->protected > 0) : ?>
                            <?php if ($attachment->isAudio()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('audio') . '</li>'; ?>
                            <?php elseif ($attachment->isVideo()) :
                                echo '<li class="w-100">' . $attachment->getLayout()->render('video') . '</li>'; ?>
                            <?php else : ?>
                                <li class="text-center">
                                    <div class="thumbnail">
                                        <?php echo $attachment->getLayout()->render('thumbnail'); ?>
                                        <?php echo $attachment->getLayout()->render('textlink'); ?>
                                    </div>
                                </li>
                            <?php endif; ?>                            
                         <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <div class="clearfix"></div>s
<?php endif; ?>

<?php if ($message->modified_by && $this->config->editMarkup) :
    $dateshown = $datehover = '';

    if ($message->modified_time) {
        $datehover = 'data-bs-toggle="tooltip" title="' . KunenaDate::getInstance($message->modified_time)->toKunena('config_postDateFormatHover') . '"';
        $dateshown = KunenaDate::getInstance($message->modified_time)->toKunena('config_postDateFormat') . ' ';
    }
?>
    <div class="alert alert-info d-none d-sm-block" <?php echo $datehover ?>>
        <?php echo Text::sprintf('COM_KUNENA_EDITING_LASTEDIT_ON_BY', $dateshown, $message->getModifier()->getLink(null, null, '', '', null, $this->category->id)); ?>
        <?php if ($message->modified_reason) {
            echo Text::_('COM_KUNENA_REASON') . ': ' . $this->escape($message->modified_reason);
        } ?>
        <?php
        // The edit history: a link with the number of the earlier versions, for the users who may see it.
        $historySetting = (int) ($this->config->editHistory ?? KunenaMessageHistory::MODERATORS);
        $historyCount   = $historySetting ? KunenaMessageHistory::getCount((int) $message->id) : 0;

        if ($historyCount && KunenaMessageHistory::canSee($historySetting, $this->me->isModerator($this->category), true)) : ?>
            &middot; <a class="kmsg-history-link" href="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=history&catid=' . (int) $this->category->id . '&id=' . (int) $this->topic->id . '&mesid=' . (int) $message->id); ?>" rel="nofollow"><?php echo Text::sprintf('COM_KUNENA_HISTORY_LINK', $historyCount); ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!empty($this->thankyou)) : ?>
    <div class="kmessage-thankyou">
        <?php
        $list = [];

        foreach ($this->thankyou as $userid => $thank) {
            if (!empty($this->thankyou_delete[$userid])) {
                $list[] = $thank . ' <a data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_BUTTON_THANKYOU_REMOVE_LONG') . '" href="'
                    . $this->thankyou_delete[$userid] . '">' . KunenaIcons::cancel() . '</a>';
            } else {
                $list[] = $thank;
            }
        }

        echo KunenaIcons::thumbsup() . Text::_('COM_KUNENA_THANKYOU') . ': ' . implode(', ', $list) . ' ';
        if ($this->more_thankyou) {
            echo Text::sprintf('COM_KUNENA_THANKYOU_MORE_USERS', $this->more_thankyou);
        }
        ?>
    </div>
<?php endif;
