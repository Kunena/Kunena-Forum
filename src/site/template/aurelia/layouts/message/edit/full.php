<?php

/**
 * Kunena Component
 *
 * @package     Kunena.Template.Aurelia
 * @subpackage  Layout.Message
 *
 * @copyright   Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license     https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link        https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

$message  = $this->message;
$template = KunenaTemplate::getInstance();
$topic    = isset($this->topic) ? $this->topic : $message->getTopic();

// The form replies to the last post of the topic (parentid below): its right to be replied to, not the one of the message of the
// page (the first one of the page: a moderator with a message waiting for approval first on the page had no quick reply).
$replyTo = $topic->last_post_id ? KunenaMessageHelper::get((int) $topic->last_post_id) : $message;

if (!$replyTo->isAuthorised('reply')) {
    return;
}

$author   = isset($this->author) ? $this->author : $message->getAuthor();
$category = isset($this->category) ? $this->category : $message->getCategory();
$config   = isset($this->config) ? $this->config : KunenaFactory::getConfig();
$me       = isset($this->me) ? $this->me : KunenaUserHelper::getMyself();

// The session stays while a reply is written: without it the reply was refused after a pause, and its text was gone.
HTMLHelper::_('behavior.keepalive');

$this->addScriptOptions('com_kunena.kunena_topicicontype', '');
$this->addScriptOptions('com_kunena.kunena_quickreplymesid', $message->displayField('id'));

$this->addScript('assets/js/edit.js');
$this->addScript('assets/js/submitonce.js');

if (KunenaFactory::getTemplate()->params->get('formRecover')) {
    $this->addScript('form-recover.js');
}

if ($me->canDoCaptcha() && KunenaConfig::getInstance()->quickReply) {
    $this->captchaDisplay = $template->getCaptcha();
    $this->captchaEnabled = true;
}
?>

<div class="kreply col-md-12 card d-inline-block" id="kreply<?php echo $message->displayField('id'); ?>_form">
    <form action="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic'); ?>" method="post" enctype="multipart/form-data" name="postform" id="postform" class="form-horizontal" data-kunena-submit-once>
        <input type="hidden" name="task" value="post" />
        <input type="hidden" name="parentid" value="<?php echo $topic->last_post_id; ?>" />
        <input type="hidden" name="quickreply" value="1" />
        <input type="hidden" name="catid" value="<?php echo $category->displayField('id'); ?>" />
        <?php
        if (!$config->allowChangeSubject) :
            ?>
            <?php // The subject of the post which is answered (the last one): the one of the first post of the page renamed the topic back. ?>
            <input type="hidden" name="subject" value="<?php echo $this->escape($replyTo->subject); ?>" />
        <?php endif; ?>
        <?php
        if ($me->exists()) :
            ?>
            <input type="hidden" id="kurl_users" name="kurl_users" value="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=user&layout=listmention&format=raw') ?>" />
        <?php endif; ?>
        <?php echo HTMLHelper::_('form.token'); ?>

        <div class="card-header">
            <h5 class="mb-0">
                <?php echo Text::sprintf('COM_KUNENA_MESSAGE_ACTIONS_LABEL_QUICK_REPLY', $author->getLink()); ?>
            </h5>
        </div>

        <div class="card-body">
            <?php if (!$me->exists()) :
                ?>
                <div class="mb-3">
                    <label class="form-label" for="authorname">
                        <?php echo Text::_('COM_KUNENA_GEN_NAME'); ?>:
                    </label>
                    <input type="text" id="authorname" name="authorname" class="form-control" maxlength="35" placeholder="<?php echo Text::_('COM_KUNENA_GEN_NAME'); ?>" value="" required />
                </div>
            <?php endif; ?>

            <?php if ($config->askEmail && !$me->exists()) :
                ?>
                <div class="mb-3">
                    <label class="form-label" for="email">
                        <?php echo $config->showEmail == '0' ? Text::_('COM_KUNENA_POST_EMAIL_NEVER') : Text::_('COM_KUNENA_POST_EMAIL_REGISTERED'); ?>
                    </label>
                    <input type="text" id="email" name="email" placeholder="<?php echo Text::_('COM_KUNENA_TOPIC_EDIT_PLACEHOLDER_EMAIL') ?>" class="inputbox form-control" maxlength="254" value="" required />
                </div>
            <?php endif; ?>

            <div class="mb-3">
                <label class="form-label" for="subject">
                    <?php echo Text::_('COM_KUNENA_GEN_SUBJECT'); ?>:
                </label>
                <input type="text" id="subject" name="subject" class="form-control" maxlength="<?php echo (int) $template->params->get('SubjectLengthMessage') ?: ''; ?>"
                    <?php echo (!$config->allowChangeSubject && !$me->isModerator($category)) ? 'disabled' : ''; ?>
                    value="<?php echo $this->escape($replyTo->subject); ?>" />
            </div>
            <div class="mb-3">
                <label class="form-label" for="editor">
                    <?php echo Text::_('COM_KUNENA_MESSAGE'); ?>:
                </label>
                <?php echo '<textarea class="form-control qreply qrlocalstorage' . $message->displayField("id") . '" id="editor" name="message" rows="6" cols="60" placeholder="' . Text::_('COM_KUNENA_ENTER_MESSAGE') . '"></textarea>'; ?>
            </div>
            <?php if (!empty($this->captchaEnabled)) : ?>
                <div class="mb-3">
                    <?php echo $this->captchaDisplay; ?>
                </div>
            <?php endif; ?>
            <?php // Not for a member who follows the topic already (as the form of a reply): an empty box did not end his subscription. ?>
            <?php if ($topic->isAuthorised('subscribe') && !$topic->getUserTopic()->subscribed) :
                ?>
                <div class="mb-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="subscribeMe" id="subscribeMe<?php echo (int) $message->id; ?>" value="1" <?php if (($config->subscriptionsChecked == 1 && $me->canSubscribe != 0) || ($config->subscriptionsChecked == 0 && $me->canSubscribe == 1) || $category->getSubscribed($me->userid)) {
                                                                                                                                            echo 'checked="checked"';
                                                                                                          } ?> />
                        <label class="form-check-label" for="subscribeMe<?php echo (int) $message->id; ?>"><?php echo Text::_('COM_KUNENA_POST_NOTIFIED'); ?></label>
                    </div>
                </div>
            <?php endif; ?>
            <?php
            if ($me->exists() && $category->allowsAnonymous()) :
                ?>
                <div class="mb-2">
                    <div class="form-check">
                        <input type="checkbox" id="kanonymous<?php echo $message->displayField('id'); ?>" name="anonymous" value="1" class="form-check-input"
                            <?php echo $category->postAnonymous ? 'checked="checked"' : ''; ?> />
                        <label class="form-check-label" for="kanonymous<?php echo $message->displayField('id'); ?>">
                            <?php echo Text::_('COM_KUNENA_POST_AS_ANONYMOUS_DESC'); ?>
                        </label>
                    </div>
                </div>
            <?php endif; ?>
            <div class="clearfix">
                <a href="<?php echo Route::_('index.php?option=com_kunena&view=topic&layout=reply&catid=' . $message->catid . '&id=' . $message->thread . '&mesid=' . $message->id . '&Itemid=' . KunenaRoute::getItemID()) ?>" role="button" class="btn btn-outline-primary btn-sm float-end" id="gotoeditor" rel="nofollow"><?php echo Text::_('COM_KUNENA_GO_TO_EDITOR'); ?></a>
            </div>
        </div>
        <div class="card-footer d-flex flex-wrap align-items-center gap-2">
            <small class="text-muted me-auto"><?php echo Text::_('COM_KUNENA_QMESSAGE_NOTE'); ?></small>
            <input type="submit" class="btn btn-outline-primary border kreply-submit" name="Submit" value="<?php echo Text::_('COM_KUNENA_SUBMIT'); ?>" data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_EDITOR_HELPLINE_SUBMIT');
            ?>" />
            <?php // Cancel empties the editor (its reset) and forgets the text which was kept for the form (form-recover.js). ?>
            <input type="reset" name="reset" class="btn btn-outline-primary border" value="<?php echo ' ' . Text::_('COM_KUNENA_CANCEL') . ' '; ?>" data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_EDITOR_HELPLINE_CANCEL'); ?>" />
        </div>
        <input type="hidden" id="kurl_emojis" name="kurl_emojis" value="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=listemoji&format=raw') ?>" />
        <input type="hidden" id="kemojis_allowed" name="kemojis_allowed" value="<?php echo (int) $template->params->get('disableEmoticons', '0'); ?>" />
    </form>
</div>