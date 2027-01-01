<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicTags;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

HTMLHelper::_('behavior.formvalidator');
HTMLHelper::_('behavior.keepalive');

// Add assets
$this->wa->registerAndUseStyle('kunena.upload', 'media/kunena/core/css/upload.css')
    ->registerAndUseScript('kunena.uploader', 'media/kunena/core/js/uploader.js')
    ->registerAndUseScript('upload.main', 'media/kunena/core/js/upload.main.js')
    ->registerAndUseScript('edit', 'components/com_kunena/template/aurelia/assets/js/edit.js')
    ->registerAndUseScript('submitonce', 'components/com_kunena/template/aurelia/assets/js/submitonce.js')
    ->registerAndUseScript('leavewarning', 'components/com_kunena/template/aurelia/assets/js/leavewarning.js');

// If polls are enabled, load also poll JavaScript.
if ($this->config->pollEnabled) {
    Text::script('COM_KUNENA_POLL_OPTION_NAME');
    Text::script('COM_KUNENA_EDITOR_HELPLINE_OPTION');
    $this->wa->registerAndUseScript('poll', 'media/kunena/core/js/poll.js');
}

$this->k       = 0;
$topicicontype = $this->ktemplate->params->get('topicicontype');

echo $this->subLayout('Widget/Lightbox');

if ($this->ktemplate->params->get('formRecover')) {
    $this->wa->registerAndUseScript('kunena.form-recover', 'media/kunena/core/js/form-recover.js');
}

$this->doc->addScriptOptions('com_kunena.editor_type', $this->editorType);
$this->doc->addScriptOptions('com_kunena.kunena_topicicontype', $topicicontype);
$this->doc->addScriptOptions('com_kunena.topicIconLabels', (int) $this->ktemplate->params->get('topicIconLabels', 1));
// Not for a guest, as the private part of the editor: the server refuses it, and his files stayed for everybody without a word.
$privateFiles = $this->config->privateMessage && $this->me->exists();

// The files of the edited message stay in the form when the user may upload no more (the options, a new user): he could not remove them.
$mayUpload = $this->allowedExtensions && $this->UserCanPostImage;
$hasFiles  = $mayUpload || ($this->message->exists() && $this->message->getAttachments());
$this->doc->addScriptOptions('com_kunena.privateMessage', $privateFiles);

// The poll of the edited topic: the editors disable their poll button when it may not be edited, the save checks it again.
$editPoll        = $this->message->getTopic()->first_post_id == $this->message->id && $this->message->getTopic()->getPoll()->id;
$pollEditRefused = $editPoll ? $this->topic->tryAuthorise('poll.edit', null, false) : false;

if ($pollEditRefused) {
    $this->doc->addScriptOptions('com_kunena.pollEditRefused', $pollEditRefused->getMessage());
}

$this->doc->addScriptOptions('com_kunena.imageHeight', $this->config->imageHeight);
$this->doc->addScriptOptions('com_kunena.imageWidth', $this->config->imageWidth);
$this->doc->addScriptOptions(
    'com_kunena.kunena_upload_files_set_inline',
    KunenaRoute::_('index.php?option=com_kunena&view=topic&task=setinline&format=json&' . Session::getFormToken() . '=1', false)
);
$this->doc->addScriptOptions(
    'com_kunena.kunena_upload_files_set_private',
    KunenaRoute::_('index.php?option=com_kunena&view=topic&task=setprivate&format=json&' . Session::getFormToken() . '=1', false)
);
$this->doc->addScriptOptions(
    'com_kunena.kunena_upload_files_rem',
    KunenaRoute::_('index.php?option=com_kunena&view=topic&task=removeattachments&format=json&userid=' . KunenaUserHelper::getMyself()->userid . '&' .
        Session::getFormToken() . '=1', false)
);
$this->doc->addScriptOptions(
    'com_kunena.kunena_upload_files_cancel',
    KunenaRoute::_('index.php?option=com_kunena&view=topic&task=removependingattachments&format=json&' .
        Session::getFormToken() . '=1', false)
);
$this->doc->addScriptOptions(
    'com_kunena.kunena_upload_files_rem_inline',
    KunenaRoute::_('index.php?option=com_kunena&view=topic&task=setinlinestatus&format=json&' .
        Session::getFormToken() . '=1', false)
);
$this->doc->addScriptOptions(
    'com_kunena.kunena_upload_files_preload',
    KunenaRoute::_('index.php?option=com_kunena&view=topic&task=loadattachments&format=json&' .
        Session::getFormToken() . '=1', false)
);
// The uploads of a post which was refused: the form came back without them.
$this->doc->addScriptOptions('com_kunena.pending_files', KunenaPendingAttachment::getFormFiles((array) ($this->savedFields['files'] ?? []), (array) ($this->savedFields['private_files'] ?? [])));
// And which files of the message itself were marked private: the mark is only in the form until it is saved.
$this->doc->addScriptOptions('com_kunena.private_files', array_values(array_map(intval(...), (array) ($this->savedFields['private_files'] ?? []))));
$this->doc->addScriptOptions(
    'com_kunena.kunena_url_topic_get_mentions',
    KunenaRoute::_('index.php?option=com_kunena&view=user&task=getusersmentions&topicid=' . $this->topic->id . '&' . Session::getFormToken() . '=1', false)
);
// A new topic has no users to mention yet: the editor searches the users while the name is typed.
$this->doc->addScriptOptions('com_kunena.mentions_search', !$this->topic->exists());
$this->doc->addScriptOptions('com_kunena.kunena_upload_files_maxfiles', $this->config->attachmentLimit);
// The uploads of a guest are remembered in his session: of several requests at once only the last one was, and the other files were missing from the
// message without a word.
$this->doc->addScriptOptions('com_kunena.uploadOneByOne', !$this->me->exists());
$this->doc->addScriptOptions('com_kunena.kunena_upload_files_action', $this->action);
$this->doc->addScriptOptions('com_kunena.icons.upload', KunenaIcons::upload());
$this->doc->addScriptOptions('com_kunena.icons.trash', KunenaIcons::delete());
$this->doc->addScriptOptions('com_kunena.icons.attach', KunenaIcons::attach());
$this->doc->addScriptOptions('com_kunena.icons.secure', KunenaIcons::secure());

// Load scripts to handle fileupload process
Text::script('COM_KUNENA_UPLOADED_LABEL_INSERT_ALL_BUTTON');
Text::script('COM_KUNENA_UPLOADED_LABEL_SET_SECURE_ALL_BUTTON');
Text::script('COM_KUNENA_EDITOR_INSERT');
Text::script('COM_KUNENA_EDITOR_INSERT_PRIVATE_ATTACHMENT');
Text::script('COM_KUNENA_EDITOR_IN_MESSAGE');
Text::script('COM_KUNENA_GEN_REMOVE_FILE');
Text::script('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED');
Text::script('JCLOSE');
Text::script('COM_KUNENA_UPLOADED_LABEL_ERROR_REACHED_MAX_NUMBER_FILES');
Text::script('COM_KUNENA_UPLOADED_LABEL_ERROR_REMOVE_FILE');
Text::script('COM_KUNENA_UPLOADED_LABEL_UPLOAD_BUTTON');
Text::script('COM_KUNENA_UPLOADED_LABEL_PROCESSING_BUTTON');
Text::script('COM_KUNENA_UPLOADED_LABEL_ABORT_BUTTON');
Text::script('COM_KUNENA_UPLOADED_LABEL_DRAG_AND_DROP_OR_BROWSE');
Text::script('COM_KUNENA_EDITOR_BOLD');
Text::script('COM_KUNENA_EDITOR_COLORS');
Text::script('COM_KUNENA_EDITOR_OLIST');
Text::script('COM_KUNENA_EDITOR_TABLE');
Text::script('COM_KUNENA_EDITOR_ITALIC');
Text::script('COM_KUNENA_EDITOR_UNDERL');
Text::script('COM_KUNENA_EDITOR_STRIKE');
Text::script('COM_KUNENA_EDITOR_SUB');
Text::script('COM_KUNENA_EDITOR_SUP');
Text::script('COM_KUNENA_EDITOR_CODE');
Text::script('COM_KUNENA_EDITOR_QUOTE');
Text::script('COM_KUNENA_EDITOR_SPOILER');
Text::script('COM_KUNENA_EDITOR_CONFIDENTIAL');
Text::script('COM_KUNENA_EDITOR_HIDE');
Text::script('COM_KUNENA_EDITOR_RIGHT');
Text::script('COM_KUNENA_EDITOR_LEFT');
Text::script('COM_KUNENA_EDITOR_CENTER');
Text::script('COM_KUNENA_EDITOR_HR');
Text::script('COM_KUNENA_EDITOR_FONTSIZE_SELECTION');
Text::script('COM_KUNENA_EDITOR_LINK');
Text::script('COM_KUNENA_EDITOR_EBAY');
Text::script('COM_KUNENA_EDITOR_POLLS');
Text::script('COM_KUNENA_EDITOR_MAP');
Text::script('COM_KUNENA_EDITOR_POLL_SETTINGS');
Text::script('COM_KUNENA_EDITOR_VIDEO');
Text::script('COM_KUNENA_EDITOR_VIDEO_PROVIDER');
Text::script('COM_KUNENA_EDITOR_IMAGELINK');
Text::script('COM_KUNENA_EDITOR_EMOTICONS');
Text::script('COM_KUNENA_EDITOR_TWEET');
Text::script('COM_KUNENA_EDITOR_INSTAGRAM');
Text::script('COM_KUNENA_EDITOR_SOUNDCLOUD');
Text::script('COM_KUNENA_EDITOR_REMOVE_INLINE');
Text::script('COM_KUNENA_EDITOR_ATTACHMENT_IS_SECURED');
Text::script('COM_KUNENA_EDITOR_ATTACHMENTS_ARE_SECURED');
Text::script('COM_KUNENA_EDITOR_SET_SECURE');
Text::script('COM_KUNENA_EDITOR_COLOR_BLACK');
Text::script('COM_KUNENA_EDITOR_COLOR_ORANGE');
Text::script('COM_KUNENA_EDITOR_COLOR_RED');
Text::script('COM_KUNENA_EDITOR_COLOR_BLUE');
Text::script('COM_KUNENA_EDITOR_COLOR_PURPLE');
Text::script('COM_KUNENA_EDITOR_COLOR_GREEN');
Text::script('COM_KUNENA_EDITOR_COLOR_WHITE');
Text::script('COM_KUNENA_EDITOR_COLOR_GRAY');
Text::script('COM_KUNENA_EDITOR_ULIST');
Text::script('COM_KUNENA_EDITOR_LIST');
Text::script('COM_KUNENA_EDITOR_SIZE_VERY_VERY_SMALL');
Text::script('COM_KUNENA_EDITOR_SIZE_VERY_SMALL');
Text::script('COM_KUNENA_EDITOR_SIZE_SMALL');
Text::script('COM_KUNENA_EDITOR_SIZE_NORMAL');
Text::script('COM_KUNENA_EDITOR_SIZE_BIG');
Text::script('COM_KUNENA_EDITOR_SIZE_SUPER_BIGGER');
Text::script('COM_KUNENA_EDITOR_DIALOG_POLLS_PROPERTIES');
Text::script('COM_KUNENA_EDITOR_DIALOG_VIDEO_PROPERTIES');
Text::script('COM_KUNENA_EDITOR_DIALOG_MAPS_PROPERTIES');
Text::script('COM_KUNENA_EDITOR_DIALOG_BASIC_SETTINGS');
Text::script('COM_KUNENA_POLL_ADD_POLL_OPTION');
Text::script('COM_KUNENA_POLL_REMOVE_POLL_OPTION');
Text::script('COM_KUNENA_POLL_TIME_TO_LIVE');
Text::script('COM_KUNENA_EDITOR_DIALOG_POLLS_PROPERTIES');
Text::script('COM_KUNENA_EDITOR_DIALOG_VIDEO_PROPERTIES');
Text::script('COM_KUNENA_EDITOR_DIALOG_MAPS_PROPERTIES');
Text::script('COM_KUNENA_EDITOR_DIALOG_BASIC_SETTINGS');
Text::script('COM_KUNENA_POLL_TITLE');
Text::script('COM_KUNENA_POST_CANCEL_CONFIRM');
?>
<dialog id="modal_confirm_template_category" class="kunena-dialog" aria-labelledby="myModalLabel" closedby="any">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="myModalLabel"><?php echo Text::_('COM_KUNENA_MODAL_BOX_CATEGORY_TEMPLATE_TEXT_TITLE'); ?></h3>
            <button type="button" class="btn-close" command="close" commandfor="modal_confirm_template_category"
                    aria-label="<?php echo Text::_('JLIB_HTML_BEHAVIOR_CLOSE'); ?>"></button>
        </div>
        <div class="modal-body">
            <p><?php echo Text::_('COM_KUNENA_MODAL_BOX_CATEGORY_TEMPLATE_TEXT_DESC'); ?></p>
        </div>
        <div class="modal-footer">
            <?php // The safe choice has the focus: the text of the message stays as it is. ?>
            <button type="button" class="btn btn-outline-primary border" command="close" commandfor="modal_confirm_template_category" autofocus><?php echo Text::_('COM_KUNENA_MODAL_BOX_CATEGORY_TEMPLATE_TEXT_CLOSE'); ?></button>
            <button type="button" class="btn btn-outline-primary border" id="modal_confirm_erase"><?php echo Text::_('COM_KUNENA_MODAL_BOX_CATEGORY_TEMPLATE_TEXT_BUTTON_REPLACE'); ?></button>
            <button type="button" class="btn btn-outline-primary border" id="modal_confirm_erase_keep_old"><?php echo Text::_('COM_KUNENA_MODAL_BOX_CATEGORY_TEMPLATE_TEXT_BUTTON_REPLACE_KEEP'); ?></button>
        </div>
    </div>
</dialog>

<h1>
    <?php echo $this->escape($this->headerText) ?>
</h1>

<?php
// The first field which has to be filled gets the focus (actions.js): the name of a guest, the subject, else the message.
$focus = 'message';

if (!$this->message->name) {
    $focus = 'authorname';
} elseif (!$this->topic->subject) {
    $focus = $this->config->allowChangeSubject ? 'subject' : '';
}
?>
<form action="<?php echo KunenaRoute::_('index.php?option=com_kunena') ?>" method="post" class="form-validate" role="form" id="postform" name="postform" enctype="multipart/form-data" data-page-identifier="1" data-kunena-submit-once data-kunena-leave-warning<?php echo $focus ? ' data-kunena-focus="' . $focus . '"' : ''; ?><?php echo $this->unsentFields ? ' data-kunena-unsent="1"' : ''; ?>>
    <input type="hidden" name="view" value="topic" />
    <?php $draftId = Factory::getApplication()->getInput()->getInt('draftid', 0); ?>
    <?php if ($draftId) : ?>
        <input type="hidden" name="draftid" value="<?php echo $draftId; ?>" />
    <?php endif; ?>
    <input id="kurl_topicons_request" type="hidden" value="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic&task=topicicons&format=json&' . Session::getFormToken() . '=1', false); ?>" />
    <input id="kurl_category_template_text" type="hidden" value="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic&task=categorytemplate&format=json&' . Session::getFormToken() . '=1', false); ?>" />
    <input id="kcategory_poll" type="hidden" name="kcategory_poll" value="<?php echo $this->message->catid; ?>" />
    <input id="kpreview_url" type="hidden" name="kpreview_url" value="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=edit&format=raw', false) ?>" />
    <?php if (!$this->config->allowChangeSubject) : ?>
        <input type="hidden" name="subject" value="<?php echo $this->escape($this->message->subject); ?>" />
    <?php endif; ?>
    <?php if ($this->message->exists()) : ?>
        <input type="hidden" name="task" value="edit" />
        <input id="kmessageid" type="hidden" name="mesid" value="<?php echo \intval($this->message->id) ?>" />
    <?php else : ?>
        <input type="hidden" name="task" value="post" />
        <input type="hidden" name="parentid" value="<?php echo \intval($this->message->parent) ?>" />
    <?php endif; ?>
    <?php if ($this->selectcatlist === false) : ?>
        <input type="hidden" name="catid" value="<?php echo \intval($this->message->catid) ?>" />
    <?php endif; ?>
    <?php
    if ($this->category->id > 0) : ?>
        <input type="hidden" id="poll_catid" value="<?php echo \intval($this->message->catid) ?>" />
    <?php endif; ?>
    <?php if ($this->category->id && $this->category->id != $this->message->catid) : ?>
        <input type="hidden" name="return" value="<?php echo \intval($this->category->id) ?>" />
    <?php endif; ?>
    <?php
    if ($editPoll && !$pollEditRefused) :
        // The end in the time zone of the user: the editor sends its day back as a day of the user (it got the end in UTC, so every edit
        // moved it a day). The date which stands for "no end" stays as it is.
        $pollEnd = (string) $this->message->getTopic()->getPoll()->polltimetolive;

        if ($pollEnd !== '' && (int) $pollEnd >= 1970) {
            $app     = Factory::getApplication();
            $pollEnd = str_replace('T', ' ', KunenaDate::toDateTimeLocal($pollEnd, (string) $app->getIdentity()->getParam('timezone', $app->get('offset', 'UTC')))) . substr($pollEnd, -3);
        }
        ?>
        <input type="hidden" id="poll_exist_edit" name="poll_exist_edit" value="<?php echo \intval($this->message->getTopic()->getPoll()->id) ?>" />
        <input type="hidden" id="ckeditor_dialog_polltitle" name="ckeditor_dialog_polltitle" value="<?php echo $this->escape($this->message->getTopic()->getPoll()->title) ?>" />
        <input type="hidden" id="ckeditor_dialog_polltimetolive" name="ckeditor_dialog_polltimetolive" value="<?php echo $this->escape($pollEnd) ?>" />
        <?php foreach ($this->message->getTopic()->getPoll()->getOptions() as $index => $option) : ?>
            <input type="hidden" class="ckeditor_dialog_polloption" id="ckeditor_dialog_polloption<?php echo $index; ?>" name="ckeditor_dialog_polloption<?php echo $index; ?>" value="<?php echo $this->escape($option->text); ?>" />
        <?php endforeach; ?>
    <?php endif; ?>
    <input type="hidden" id="kunena_upload" name="kunena_upload" value="<?php echo \intval($this->message->catid) ?>" />
    <input type="hidden" id="kunena_upload_files_url" value="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=topic&task=upload&format=json&' . Session::getFormToken() . '=1', false) ?>" />
    <?php if ($this->me->exists()) : ?>
        <input type="hidden" id="kurl_users" name="kurl_users" value="<?php echo KunenaRoute::_('index.php?option=com_kunena&view=user&layout=listmention&format=raw') ?>" />
    <?php endif; ?>
    <?php echo HTMLHelper::_('form.token'); ?>

    <div class="shadow-lg p-3 mb-5 rounded">

        <?php if ($this->selectcatlist !== false) : ?>
            <div class="form-group row">
                <!-- Material input -->
                <label for="postcatid" class="col-sm-2 col-form-label"><?php echo Text::_('COM_KUNENA_CATEGORY') ?></label>
                <div class="col-md-10">
                    <div class="md-form mt-0">
                        <div class="controls"> <?php echo $this->selectcatlist ?> </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php
        // Every guest gives his name, as in the quick replies: the option "Allow anonymous" is for the members (the box "post as
        // anonymous" below). With it on, a guest had no name field, posted as "Anonymous", and the focus script below failed.
        if (!$this->me->userid) : ?>
            <div class="alert alert-info"><?php echo Text::_('COM_KUNENA_GEN_INFO_GUEST_CANNOT_EDIT_DELETE_MESSAGE'); ?></div>
            <div class="form-group row" id="kanynomous-check-name">
                <label for="kauthorname" class="col-sm-2 col-form-label"><?php echo Text::_('COM_KUNENA_GEN_NAME'); ?></label>
                <div class="col-md-10">
                    <input type="text" id="kauthorname" name="authorname" placeholder="<?php echo Text::_('COM_KUNENA_TOPIC_EDIT_PLACEHOLDER_AUTHORNAME') ?>" class="form-control" maxlength="35" value="<?php echo $this->escape($this->message->name); ?>" />
                    <!-- Encourage guest user to login or register -->
                    <?php
                    $login    = '<a class="btn-link" href="' . Route::_('index.php?option=com_users&view=login&return=' . base64_encode((string) Uri::getInstance())) . '"> ' . Text::_('JLOGIN') . '</a>';
                    // The address of the login integration (none when the site takes no new users): a relative one went to
                    // /forum/topic/index.php, which is no page of the registration.
                    $registerUrl = KunenaLogin::getInstance()->getRegistrationURL();
                    $register    = $registerUrl ? ' ' . Text::_('COM_KUNENA_LOGIN_OR') . ' <a class="btn-link" href="' . $registerUrl . '">' . Text::_('JREGISTER') . '</a>' : '';
                    echo Text::sprintf('COM_KUNENA_LOGIN_PLEASE_SKIP', $login, $register);
                    ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($this->config->askEmail && !$this->me->userid) : ?>
            <div class="form-group row">
                <!-- Material input -->
                <label for="email" class="col-sm-2 col-form-label"><?php echo Text::_('COM_KUNENA_GEN_EMAIL'); ?></label>
                <div class="col-md-10">
                    <div class="md-form mt-0">
                        <input type="email" id="email" name="email" size="35" placeholder="<?php echo Text::_('COM_KUNENA_TOPIC_EDIT_PLACEHOLDER_EMAIL') ?>" class="form-control validate-email" maxlength="254" value="<?php echo !empty($this->message->email) ? $this->escape($this->message->email) : '' ?>" required />
                        <br />
                        <?php echo $this->config->showEmail == '0' ? Text::_('COM_KUNENA_POST_EMAIL_NEVER') : Text::_('COM_KUNENA_POST_EMAIL_REGISTERED'); ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="form-group row">
            <label for="subject" class="col-sm-2 col-form-label"><?php echo Text::_('COM_KUNENA_GEN_SUBJECT'); ?></label>
            <div class="col-md-10">
                <?php if (!$this->config->allowChangeSubject && $this->topic->exists() && !KunenaUserHelper::getMyself()->isModerator($this->message->getCategory())) : ?>
                    <input class="form-control" type="text" name="subject" id="subject" value="<?php echo !empty($this->message->subject) ? $this->escape($this->message->subject) : ''; ?>" disabled />
                <?php else : ?>
                    <input class="form-control" type="text" placeholder="<?php echo Text::_('COM_KUNENA_TOPIC_EDIT_PLACEHOLDER_SUBJECT') ?>" name="subject" id="subject" maxlength="<?php echo $this->escape($this->ktemplate->params->get('SubjectLengthMessage')); ?>" value="<?php echo !empty($this->message->subject) ? $this->escape($this->message->subject) : ''; ?>" />
                <?php endif; ?>
            </div>
        </div>

        <?php
        // The tags (Joomla Tags) of a new topic, or of an existing topic when its first message is edited by its author or a moderator.
        $topicTagsAllowed = KunenaTopicTags::isEnabled()
            && (!$this->topic->exists()
                || ($this->topic->first_post_id == $this->message->id
                    && (KunenaUserHelper::getMyself()->userid == $this->topic->first_post_userid || KunenaUserHelper::getMyself()->isModerator($this->message->getCategory()))));
        $topicTagsList    = $topicTagsAllowed ? KunenaTopicTags::getAvailable() : [];
        ?>
        <?php if ($topicTagsList !== []) : ?>
            <?php
            // Those of a post which was refused, or of a draft; else those of the topic.
            $topicTagsChosen = isset($this->savedFields['topic_tags'])
                ? array_map(intval(...), (array) $this->savedFields['topic_tags'])
                : ($this->topic->exists() ? array_keys(KunenaTopicTags::get((int) $this->topic->id)) : []);
            ?>
            <div class="form-group row">
                <label for="topic-tags" class="col-sm-2 col-form-label"><?php echo Text::_('COM_KUNENA_TAGS'); ?></label>
                <div class="col-md-10">
                    <input type="hidden" name="topic_tags_present" value="1" />
                    <select class="form-select" name="topic_tags[]" id="topic-tags" multiple size="<?php echo min(6, max(3, \count($topicTagsList))); ?>">
                        <?php foreach ($topicTagsList as $tag) : ?>
                            <option value="<?php echo (int) $tag->id; ?>"<?php echo \in_array((int) $tag->id, $topicTagsChosen, true) ? ' selected' : ''; ?>><?php echo $this->escape($tag->title); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted"><?php echo Text::_('COM_KUNENA_TAGS_DESC'); ?></small>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$this->topic->exists() && $this->ktemplate->params->get('similarTopics', 0)) : ?>
            <?php // The topics with a similar subject are suggested while a new topic is written (similartopics.js). ?>
            <div class="form-group row d-none" id="similar-topics">
                <div class="col-md-10 offset-sm-2">
                    <div class="alert alert-info mb-0">
                        <strong><?php echo Text::_('COM_KUNENA_SIMILAR_TOPICS'); ?></strong>
                        <ul class="list-unstyled mb-0 mt-1" id="similar-topics-list"></ul>
                    </div>
                </div>
            </div>
            <?php
            $this->doc->addScriptOptions('com_kunena.similartopics', [
                'url'      => KunenaRoute::_('index.php?option=com_kunena&view=topic&task=similar&format=json&' . Session::getFormToken() . '=1', false),
                'replies'  => Text::_('COM_KUNENA_SIMILAR_TOPICS_REPLIES'),
                'reply'    => Text::_('COM_KUNENA_SIMILAR_TOPICS_REPLIES_1'),
            ]);
            $this->wa->registerAndUseScript('similartopics', 'components/com_kunena/template/aurelia/assets/js/similartopics.js');
            ?>
        <?php endif; ?>

        <?php if (!$this->topic->exists() && $this->ktemplate->params->get('topicLanguage', 'pick') === 'pick' && KunenaMultilanguage::hasLanguages() && KunenaMultilanguage::isEnabled()) : ?>
            <?php // On a multilingual site the language of a new topic is chosen: the language of the page is the default. ?>
            <?php $topicLanguageChosen = ($this->savedFields['topic_language'] ?? '') ?: KunenaMultilanguage::getCurrent(); ?>
            <div class="form-group row">
                <label for="topic-language" class="col-sm-2 col-form-label"><?php echo Text::_('COM_KUNENA_TOPIC_LANGUAGE'); ?></label>
                <div class="col-md-4">
                    <select class="form-select" name="topic_language" id="topic-language">
                        <option value="*"><?php echo Text::_('COM_KUNENA_TOPIC_LANGUAGE_ALL'); ?></option>
                        <?php foreach (KunenaMultilanguage::getLanguages() as $languageCode => $languageTitle) : ?>
                            <option value="<?php echo $this->escape($languageCode); ?>"<?php echo $languageCode === $topicLanguageChosen ? ' selected' : ''; ?>><?php echo $this->escape($languageTitle); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($this->topicIcons)) : ?>
            <div class="form-group row" id="kpost-topicIcons">
                <!-- Material input -->
                <p class="col-sm-2 col-form-label"><?php echo Text::_('COM_KUNENA_GEN_TOPIC_ICON'); ?></p>
                <div class="col-md-10">
                    <div id="iconset_inject" class="controls controls-select">
                        <div id="iconset_topicList">
                            <?php foreach ($this->topicIcons as $icon) : ?>
                            <label for="radio<?php echo $icon->id ?>"></label><input type="radio" id="radio<?php echo $icon->id ?>" name="topic_emoticon" value="<?php echo $icon->id ?>" aria-label="<?php echo $this->escape(Text::_($icon->title)); ?>" <?php echo !empty($icon->checked) ? ' checked="checked" ' : '' ?> />
                                <?php if ($this->config->topicIcons && $topicicontype == 'svg') : ?>
                                    <label class="radio inline" for="radio<?php echo $icon->id; ?>">
                                        <?php if (!$this->category->iconset) :
                                            $this->category->iconset = 'default';
                                        endif; ?>
                                        <?php echo KunenaSvgIcons::loadsvg($icon->svg, 'usertopicIcons', $this->category->iconset); ?>
                                <?php elseif ($this->config->topicIcons && $topicicontype == 'fa') : ?>
                                    <label class="radio inline" for="radio<?php echo $icon->id; ?>"><i class="fa fa-<?php echo $icon->fa; ?> glyphicon-topic fa-2x"></i>
                                <?php else : ?>
                                    <label class="radio inline" for="radio<?php echo $icon->id; ?>"><img loading=lazy src="<?php echo $icon->relpath; ?>" alt="<?php echo $icon->name; ?>" class="border-0" />
                                <?php endif; ?>
                                <?php if ($this->ktemplate->params->get('topicIconLabels', 1)) : ?>
                                    <span class="d-block small text-center"><?php echo Text::_($icon->title); ?></span>
                                <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php echo $this->subLayout('Widget/Editor')
            ->setLayout($this->editorType)->set('message', $this->message)
            ->set('config', $this->config)
            ->set('doc', $this->doc)
            ->set('allow_polls', $this->topic->getCategory()->allowPolls)
            ->set('template', $this->ktemplate)
            ->set('me', $this->me)
            ->set('wa', $this->wa)
            ->set('privateMessage', $this->privateMessage);
        ?>
        <?php if ($pollEditRefused) : ?>
            <?php // The reason why the poll button is disabled, also without hover: the editors link the button to it with aria-describedby. ?>
            <p class="form-text" id="poll-edit-refused"><?php echo $this->escape($pollEditRefused->getMessage()); ?></p>
        <?php endif; ?>
        <?php if (!empty($this->captchaEnabled)) : ?>
            <div class="form-group row">
                <?php echo $this->captchaDisplay; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($this->message->exists() && $this->config->editMarkup) : ?>
        <h2>
            <?php echo Text::_('COM_KUNENA_EDITING_REASON') ?>
        </h2>
        <div class="shadow-lg ps-5 pt-3 pb-1 mb-5 rounded">
            <div class="form-group row" id="modified-reason">
                <div class="col-md-10">
                    <input class="form-control" name="modified_reason"
                        maxlength="200"
                        type="text"
                        value="<?php echo $this->escape($this->modified_reason); ?>" data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_EDITING_ENTER_REASON') ?>"
                        placeholder="<?php echo Text::_('COM_KUNENA_EDITING_ENTER_REASON') ?>" />

                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($hasFiles) : ?>
        <h2>
            <?php echo Text::_('COM_KUNENA_EDITOR_ATTACHMENTS'); ?>
        </h2>
        <!-- Placeholder to display errors messages or exception for attachments  -->
        <div id="kattachments-message-container" aria-live="polite"></div>
        <!-- End of placeholder -->
        <div class="shadow-lg p-3 mb-5 rounded">
            <div class="form-group row krow<?php echo 1 + $this->k ^= 1; ?> p-3 mb-5" id="kpost-attachments">
                <div class="controls">
                    <div id="kattach_form">
                        <?php if ($mayUpload) : ?>
                        <span class="badge bg-info"><?php echo Text::_('COM_KUNENA_FILE_EXTENSIONS_ALLOWED') ?>
                            : <?php echo $this->escape(implode(', ', $this->allowedExtensions)) ?></span><br /><br />
                        <span class="badge bg-info"><?php echo Text::_('COM_KUNENA_UPLOAD_MAX_FILES_WEIGHT') ?>
                            : <?php echo $this->config->fileSize != 0 ? round($this->config->fileSize / 1024, 1) : $this->config->fileSize ?> <?php echo Text::_('COM_KUNENA_UPLOAD_ATTACHMENT_FILE_WEIGHT_MB') ?> <?php echo Text::_('COM_KUNENA_UPLOAD_MAX_IMAGES_WEIGHT') ?>
                            : <?php echo $this->config->imageSize != 0 ? round($this->config->imageSize / 1024, 1) : $this->config->imageSize ?> <?php echo Text::_('COM_KUNENA_UPLOAD_ATTACHMENT_FILE_WEIGHT_MB') ?>
                        </span>
                        <br />
                        <br />
                        <!-- The fileinput-button span is used to style the file input field as button -->
                        <span class="btn btn-outline-primary fileinput-button">
                            <?php echo KunenaIcons::plus(); ?>
                            <span><?php echo Text::_('COM_KUNENA_UPLOADED_LABEL_ADD_FILES_BUTTON') ?></span>
                            <!-- The file input field used as target for the file upload widget -->
                            <input id="fileupload" type="file" name="file" multiple
                                   aria-label="<?php echo $this->escape(Text::_('COM_KUNENA_UPLOADED_LABEL_ADD_FILES_BUTTON')); ?>">
                        </span>
                        <?php endif; ?>
                        <?php // Buttons, not submit buttons: Enter in a field of the form clicked the first one (Insert All) and inserted every file. ?>
                        <button id="insert-all" class="btn btn-outline-primary" type="button" hidden>
                            <?php echo KunenaIcons::upload(); ?>
                            <span><?php echo Text::_('COM_KUNENA_UPLOADED_LABEL_INSERT_ALL_BUTTON') ?></span>
                        </button>
                        <button id="remove-all" class="btn btn-outline-danger" type="button" hidden>
                            <?php echo KunenaIcons::cancel(); ?>
                            <span><?php echo Text::_('COM_KUNENA_UPLOADED_LABEL_REMOVE_ALL_BUTTON') ?></span>
                        </button>
                        <?php if ($privateFiles) : ?>
                            <button id="set-secure-all" class="btn btn-outline-primary" type="button" hidden>
                                <?php echo KunenaIcons::secure(); ?>
                                <span><?php echo Text::_('COM_KUNENA_UPLOADED_LABEL_SET_SECURE_ALL_BUTTON') ?></span>
                            </button>
                        <?php endif; ?>
                        <div class="clearfix"></div>
                        <br />
                        <div id="progress" class="progress" hidden>
                            <div id="progress-bar" class="progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>

                        <!-- The container for the uploaded files -->
                        <div id="files" class="files"></div>
                        <?php if ($mayUpload) : ?>
                        <div id="dropzone">
                            <div class="dropzone">
                                <div class="default message">
                                    <span id="klabel_info_drop_browse">
                                        <?php echo Text::_('COM_KUNENA_UPLOADED_LABEL_DRAG_AND_DROP_OR_BROWSE') ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($this->scheduleField) : ?>
        <h2>
            <?php echo Text::_('COM_KUNENA_POST_SCHEDULE'); ?>
        </h2>
        <div class="shadow-lg p-3 mb-5 rounded">
            <div class="form-group row" id="kpost-schedule">
                <div class="controls">
                    <label class="form-label" for="kscheduled_time"><?php echo Text::_('COM_KUNENA_POST_SCHEDULE_LABEL'); ?></label>
                    <input type="datetime-local" class="form-control" name="scheduled_time" id="kscheduled_time" value="<?php echo $this->escape($this->scheduledTime); ?>" aria-describedby="kscheduled_time_help" />
                    <div id="kscheduled_time_help" class="form-text"><?php echo Text::sprintf('COM_KUNENA_POST_SCHEDULE_DESC', $this->escape($this->scheduleTimezone)); ?></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($this->canSubscribe) : ?>
        <h2>
            <?php echo Text::_('COM_KUNENA_POST_SUBSCRIBE'); ?>
        </h2>
        <div class="shadow-lg p-3 mb-5 rounded">
            <div class="form-group row" id="kpost-subscribe">
                <div class="controls">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="subscribeMe" id="subscribeMe" value="1" <?php if ($this->subscriptionsChecked) {
                                                                                                                                        echo 'checked="checked"';
                                                                                                                                    } ?>>
                        <label class="form-check-label" for="subscribeMe"><?php echo Text::_('COM_KUNENA_POST_NOTIFIED'); ?></label>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php // For the author only (the save makes a post anonymous for its author only): a moderator who edited the post of a member saw the
    // box, ticked it, and the post was saved with the name of the member. ?>
    <?php
    // A new topic has the box also when only another category allows it: edit.js shows it when that category is chosen (it was not in the
    // page, so the member had no choice there).
    $allowAnonymous = $this->message->getCategory()->allowsAnonymous();
    ?>
    <?php if ($this->message->userid && (int) $this->message->userid === (int) $this->me->userid && ($allowAnonymous || $this->anonymousCategories)) : ?>
        <div id="kanonymous-section"<?php echo $allowAnonymous ? '' : ' hidden'; ?>>
        <h2>
            <?php echo Text::_('COM_KUNENA_POST_AS_ANONYMOUS'); ?>
        </h2>
        <div class="shadow-lg p-3 mb-5 rounded">
            <div class="form-group row" id="kanynomous-check">
                <div class="controls">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="kanonymous" name="anonymous" value="1" <?php echo $allowAnonymous && $this->postAnonymous ? 'checked="checked"' : ''; ?> />
                        <label class="form-check-label" for="kanonymous"><?php echo Text::_('COM_KUNENA_POST_AS_ANONYMOUS_DESC'); ?></label>
                    </div>
                </div>
            </div>
        </div>
        </div>
    <?php endif; ?>
    <div class="form-group row">
        <div class="col-md-10 center">
            <button id="form_submit_button" type="submit" class="btn btn-outline-success btn-md form-validate" disabled>
                <?php echo KunenaIcons::save() . ' ' . Text::_('COM_KUNENA_SUBMIT'); ?>
            </button>

            <?php if (!empty($this->config->enableDrafts) && $this->me->exists()) : ?>
                <button id="form_draft_button" type="submit" name="savedraft" value="1" formnovalidate class="btn btn-outline-secondary btn-md">
                    <?php echo KunenaIcons::save() . ' ' . Text::_('COM_KUNENA_DRAFT_SAVE'); ?>
                </button>
            <?php endif; ?>

            <button id="form_cancel_button" type="button" class="btn btn-outline-primary btn-md">
                <?php echo KunenaIcons::delete(); ?>
                <?php echo ' ' . Text::_('COM_KUNENA_CANCEL') . ' '; ?>
            </button>
        </div>
    </div>

    <div id="kattach-list">
        <?php if ($this->message->exists() && $this->message->getNbAttachments()->totalPrivate > 0) : ?>
            <input id="attachment_private" type="hidden" name="attachment_private" value="<?php echo implode(',', array_keys($this->message->getAttachments(false, 'private'))); ?>" />
        <?php endif; ?>
    </div>
    <div id="poll_options">
        <!-- Placeholder for polls options if inserted in message -->
        <?php // The poll of a post which was refused, or of a draft: the dialog of the editor reads and writes these fields. ?>
        <?php $savedOptions = array_filter((array) ($this->savedFields['poll_options'] ?? []), is_string(...)); ?>
        <?php // A title without options: the poll was removed, and the edit was refused or kept as a draft. Without these fields the next save kept the poll. ?>
        <?php if ($savedOptions || (($this->unsentFields || !empty($this->savedFields['poll_removed'])) && $this->message->exists() && isset($this->savedFields['poll_title']))) : ?>
            <input type="hidden" name="poll_title" value="<?php echo $this->escape((string) ($this->savedFields['poll_title'] ?? '')); ?>" />
            <input type="hidden" name="poll_time_to_live" value="<?php echo $this->escape((string) (($this->savedFields['poll_time_to_live'] ?? '') ?: '')); ?>" />
            <?php foreach ($savedOptions as $key => $option) : ?>
                <input type="hidden" name="polloptionsID[<?php echo $this->escape((string) $key); ?>]" value="<?php echo $this->escape($option); ?>" />
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</form>
<?php
if ($this->config->showHistory && $this->topic->exists()) {
    echo $this->subRequest('Topic/Form/History', new Input(['id' => $this->topic->id]));
}
