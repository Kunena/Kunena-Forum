<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controllers;

\defined('_JEXEC') or die();

use DateTimeZone;
use Exception;
use Joomla\CMS\Captcha\Captcha;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaCheckSpamEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Forum\KunenaFloodPolicy;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageSchedule;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicTags;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\Topic\TopicAttachmentsTrait;
use Kunena\Forum\Site\Controllers\Topic\TopicDraftsTrait;
use Kunena\Forum\Site\Controllers\Topic\TopicFormDataTrait;
use Kunena\Forum\Site\Controllers\Topic\TopicModerationTrait;
use Kunena\Forum\Site\Controllers\Topic\TopicPrivatePartTrait;
use Kunena\Forum\Site\Controllers\Topic\TopicReaderTrait;
use Kunena\Forum\Site\Controllers\Topic\TopicTextChecksTrait;
use RuntimeException;

/**
 * Kunena Topic Controller: the form of a message (post, edit). The other tasks are in the traits of the folder Topic.
 *
 * @property int catid
 * @property int id
 * @property int mesid
 * @property int return
 *
 * @since   Kunena 2.0
 */
class TopicController extends KunenaController
{
    use TopicAttachmentsTrait;
    use TopicDraftsTrait;
    use TopicFormDataTrait;
    use TopicModerationTrait;
    use TopicPrivatePartTrait;
    use TopicReaderTrait;
    use TopicTextChecksTrait;

    /**
     * The tasks which change the forum: refused in read-only mode (KunenaController::execute()).
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $readOnlyRefusedTasks = [
        'setrate', 'upload', 'setinline', 'setprivate', 'removeinlineonattachment', 'removeattachments', 'thankyou',
        'unthankyou', 'subscribe', 'favorite', 'sticky', 'unsticky', 'solved', 'answer', 'lock', 'unlock', 'delete', 'undelete',
        'permdelete', 'approve', 'move', 'report', 'resetvotes', 'vote', 'react', 'bookmark', 'post', 'edit', 'savedraft',
        'deletedraft',
    ];

    /**
     * The link of an e-mail, signed for its recipient, needs no login (the one-click unsubscribe of a mail program has none).
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $regOnlyGuestTasks = ['unsubscribemail'];

    public mixed $catid = null;

    public mixed $return = null;

    public $id;

    public mixed $mesid = null;

    /**
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->catid  = $this->app->getInput()->getInt('catid', 0);
        $this->return = $this->app->getInput()->getInt('return', $this->catid);

        // A list in the request (catid[]=1) is no category.
        $this->catid  = \is_array($this->catid) ? 0 : $this->catid;
        $this->return = \is_array($this->return) ? 0 : $this->return;
        $this->id     = $this->app->getInput()->getInt('id', 0);
        $this->mesid  = $this->app->getInput()->getInt('mesid', 0);
    }

    /**
     * The files which the form sends with the post: attachments[id] with attachment[id] (without it the file is taken out).
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    private function postedFiles(): array
    {
        $input = $this->app->getInput();

        return ArrayHelper::toInteger(array_keys(array_intersect_key($input->get('attachments', [], 'array'), $input->get('attachment', [], 'array'))));
    }

    /**
     * The files of the form which are marked private (attachment_private: the ids with commas). Nothing else knows it before the post is saved: in
     * the form of a post which was refused, and in a draft, they were normal files again, and everybody could read them after the post.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    private function postedPrivateFiles(): array
    {
        $ids = $this->app->getInput()->get('attachment_private', [], 'array');
        $ids = \is_string($ids[0] ?? null) ? explode(',', $ids[0]) : [];

        return array_values(array_intersect($this->postedFiles(), ArrayHelper::toInteger($ids)));
    }

    /**
     * The tags and the language of the topic, as the form sends them. The tags are null for a form without them.
     *
     * @since   Kunena 8.0
     */
    private function postedTopicFields(): array
    {
        $post = $this->app->getInput()->post;

        return [
            'topic_tags'     => $post->getInt('topic_tags_present', 0) ? ArrayHelper::toInteger($post->get('topic_tags', [], 'array')) : null,
            'topic_language' => $post->getString('topic_language', ''),
        ];
    }

    /**
     * The form of the reply for a quick reply which is refused, empty for the page the user came from.
     *
     * @since   Kunena 8.0
     */
    private string $refusedReplyUrl = '';

    /**
     * Back to the page the user came from, a refused quick reply to the form of the reply.
     *
     * @param   string|null  $default  The address without a page to go back to.
     * @param   string|null  $anchor   The anchor.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function setRedirectBack($default = null, $anchor = null): void
    {
        if ($this->refusedReplyUrl !== '') {
            $this->setRedirect($this->refusedReplyUrl);

            return;
        }

        parent::setRedirectBack($default, $anchor);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function post()
    {
        // Not in read-only mode: the forms are hidden, but the rights of the task (tryAuthorise()) do not look at the mode, and a
        // request with a token was saved.
        if ($this->refusedInReadOnlyMode()) {
            return;
        }

        $this->id = $this->app->getInput()->getInt('parentid', 0);

        // A refused quick reply, or its draft, opens the form of the reply, which shows what was written: the box of the topic page came
        // back empty.
        if ($this->id && $this->app->getInput()->post->getInt('quickreply', 0)) {
            $parent                = KunenaMessageHelper::get($this->id);
            $this->refusedReplyUrl = $parent->exists() && $parent->isAuthorised('reply')
                ? KunenaRoute::_("index.php?option=com_kunena&view=topic&layout=reply&catid={$parent->catid}&id={$parent->thread}&mesid={$parent->id}", false)
                : '';
        }

        // The editor has a second submit button which keeps the message as a draft instead of posting it.
        if ($this->app->getInput()->post->getInt('savedraft', 0)) {
            $this->savedraft();

            return;
        }

        // The title of the poll as it is written, as the subject and the options: "List<string>" lost what looks like a tag.
        $fields = [
            'catid'             => $this->catid,
            'name'              => $this->app->getInput()->getString('authorname', $this->me->getName('', false)),
            'email'             => $this->app->getInput()->getString('email', null),
            'subject'           => $this->postedText('subject'),
            'message'           => $this->postedText('message'),
            'icon_id'           => $this->app->getInput()->getInt('topic_emoticon', null),
            'anonymous'         => $this->app->getInput()->getInt('anonymous', 0),
            'poll_title'        => $this->postedText('poll_title'),
            'poll_options'      => $this->app->getInput()->post->get('polloptionsID', [], 'array'),
            'poll_time_to_live' => $this->app->getInput()->getString('poll_time_to_live', 0),
            'subscribe'         => $this->app->getInput()->getInt('subscribeMe', 0),
            'private'           => (string) $this->app->getInput()->getRaw('message_private'),
            'rating'            => 0,
            'params'            => '',
            'quote'             => 0,
            'scheduled_time'    => $this->id && $this->me->exists() ? $this->app->getInput()->post->getString('scheduled_time', '') : '',
        ];

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$this->catid) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ACTION_NO_CATEGORY_SELECTED'), 'error');
            $this->setRedirectBack();

            return;
        }

        // With the topic of the post (0 for a new topic): the form of another topic does not take them (a quick reply refused by the
        // flood protection filled the next reply form, also of another topic, with its text, its subject and its private part).
        $this->app->setUserState('com_kunena.postfields', $fields + ['_topic' => $this->id ? (int) KunenaMessageHelper::get($this->id)->thread : 0, 'files' => $this->postedFiles(), 'private_files' => $this->postedPrivateFiles()] + $this->postedTopicFields());

        // A scheduled reply: the date is read in the time zone of the user (as the dates are shown to him), and is in the future.
        $scheduledTime = 0;

        if ($fields['scheduled_time'] !== '') {
            $timezone      = (string) $this->app->getIdentity()->getParam('timezone', $this->app->get('offset', 'UTC'));
            $scheduledTime = KunenaMessageSchedule::parse($fields['scheduled_time'], $timezone, Factory::getDate()->toUnix());

            if ($scheduledTime < 0) {
                $error = $scheduledTime === KunenaMessageSchedule::PAST ? 'COM_KUNENA_POST_SCHEDULE_ERROR_PAST' : 'COM_KUNENA_POST_SCHEDULE_ERROR_INVALID';
                $this->app->enqueueMessage(Text::_($error), 'error');
                $this->setRedirectBack();

                return;
            }

            // Not anonymous: an anonymous reply has no author, and the task which publishes the scheduled replies checks the author
            // (banned, blocked, deleted). It found none, took the date away and left the reply waiting for good, and no moderator
            // was told about it.
            if ($scheduledTime > 0 && $fields['anonymous']) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SCHEDULE_ERROR_ANONYMOUS'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // A text which is too long is refused here (the save refuses it too), before it is parsed: that takes many times its size.
        try {
            KunenaMessage::checkLength($fields['message']);
            KunenaMessage::checkLength($this->privatePart($fields['private']));
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // The subject of the topic before this post: only a reply has one (it is put back when the reply waits for approval).
        $topicSubject = '';

        if (!$this->id) {
            // Create topic
            $category = KunenaCategoryHelper::get($this->catid);

            try {
                $category->tryAuthorise('topic.create');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            // Not with the topic icons turned off (the forms offer none), as a reply and an edit: the icon sent was saved.
            if (!$this->config->topicIcons || !$this->isTopicIconOfForm($category, $fields['icon_id'])) {
                $fields['icon_id'] = null;
            }

            [$topic, $message] = $category->newTopic($fields);

            // On a multilingual site a topic has a language: that of its category when the category has one, else the
            // chosen one (or all languages).
            if (KunenaMultilanguage::isEnabled()) {
                // The template decides if the language is chosen (pick), the one of the page (hide) or the one of the category.
                $mode = KunenaFactory::getTemplate()->params->get('topicLanguage', 'pick');

                if ($mode === 'hide') {
                    $chosen = KunenaMultilanguage::getCurrent();
                } elseif ($mode === 'category') {
                    $chosen = $category->language ?: KunenaMultilanguage::ALL;
                } else {
                    $chosen = $this->app->getInput()->post->getString('topic_language', KunenaMultilanguage::ALL);
                }

                if ($category->language && $category->language !== KunenaMultilanguage::ALL) {
                    $chosen = $category->language;
                } elseif (!\in_array($chosen, array_keys(KunenaMultilanguage::getLanguages()), true)) {
                    $chosen = KunenaMultilanguage::ALL;
                }

                $topic->language = $chosen;
            }
        } else {
            // Reply topic
            $parent       = KunenaMessageHelper::get($this->id);
            $topicSubject = (string) $parent->getTopic()->subject;

            try {
                $parent->tryAuthorise('reply');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            // "Let users edit the subject" set to No: a reply has the subject of the message it answers (newReply()), the form has
            // no field for it. The posted subject was taken all the same.
            if (!$this->config->allowChangeSubject && !$this->me->isModerator($parent->getCategory())) {
                unset($fields['subject']);
            }

            [$topic, $message] = $parent->newReply($fields);
            $category          = $topic->getCategory();

            if (!$this->isTopicIconOfForm($category, $fields['icon_id'])) {
                $fields['icon_id'] = null;
            }
        }

        if ($this->me->canDoCaptcha()) {
            $app    = Factory::getApplication();
            $plugin = $app->get('captcha', '0');

            if (!\in_array($plugin, [0, '0', '', null], true)) {
                if (PluginHelper::isEnabled('captcha', $plugin)) {
                    try {
                        $captcha = Captcha::getInstance((string) $plugin, ['namespace' => 'kunena_captcha']);

                        if (!$captcha->checkAnswer($app->getInput()->post->getString('captcha', ''))) {
                            // The captcha of Joomla (and others) says false without a message of its own: the form came back
                            // without a word of why.
                            $app->enqueueMessage(Text::_('COM_KUNENA_POST_ERROR_CAPTCHA'), 'error');
                            $this->setRedirectBack();

                            return;
                        }
                    } catch (RuntimeException $e) {
                        $app->enqueueMessage($e->getMessage(), 'error');
                        $this->setRedirectBack();

                        return;
                    }
                }
            }
        }

        $isNew = !$topic->exists();

        // Redirect to full reply instead.
        if ($this->app->getInput()->getString('fullreply')) {
            if (isset($parent)) {
                $fullUrl = "index.php?option=com_kunena&view=topic&layout=reply&catid={$this->catid}&id={$parent->getTopic()->id}&mesid={$parent->id}";
            } else {
                // There is no topic to reply to: open the form for a new topic.
                $fullUrl = "index.php?option=com_kunena&view=topic&layout=create&catid={$this->catid}";
            }

            $this->setRedirect(KunenaRoute::_($fullUrl, false));

            return;
        }

        $dateNowUnix = Factory::getDate()->toUnix();

        // Flood protection: the time between two consecutive posts, for a new topic and for a reply (Kunena 7.1). It was checked
        // for a new topic only, so the replies could be posted as fast as a script sends them.
        if ($this->config->floodProtection && !$this->me->isModerator($category)) {
            $wait = KunenaFloodPolicy::secondsToWait($dateNowUnix, (int) $this->config->floodProtection, $this->getLastPostTimes());

            if ($wait > 0) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_POST_TOPIC_FLOOD', $wait), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // A new topic may not take the subject of an existing topic (SEO): only the topics the user can see count.
        if ($this->config->uniqueTopicSubject && !$this->id) {
            $own = KunenaCategoryHelper::getOwnTopicsOnlyWhere($this->me, 'a.category_id', 'a.first_post_userid');

            if (KunenaTopicHelper::subjectExists($this->db, trim((string) $fields['subject']), (array) $this->me->getAllowedCategories(), $own)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_ERROR_SUBJECT_EXISTS'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // A second send of the same post by the same poster within a minute is ignored (a double click). Only the text was compared:
        // another user who replied the same ("Thanks!") within the minute lost his reply. For a guest, also his name.
        $duplicatetimewindow = $dateNowUnix - 60;
        // The last topic of the category itself, in any language: getLastTopic() is the one which the page shows.
        $lastTopic           = KunenaTopicHelper::get((int) $topic->getCategory()->last_topic_id);
        $duplicate           = $lastTopic->subject == $topic->subject && $lastTopic->last_post_time >= $duplicatetimewindow
            && $lastTopic->category_id == $topic->category_id && $lastTopic->last_post_id == $topic->last_post_id
            && $lastTopic->id == $topic->id && $lastTopic->last_post_message == $message->message
            && (int) $lastTopic->last_post_userid === (int) $this->me->userid
            && ($this->me->userid || (string) $lastTopic->last_post_guest_name === (string) $message->name);
        $sent                = $duplicate ? KunenaMessageHelper::get((int) $lastTopic->last_post_id) : null;
        // The same text as the answer to another post is another reply, with its own private part.
        $duplicate           = $sent instanceof KunenaMessage && $this->answersTheSame($sent, $message);

        // The request before it was stopped after the post was saved, and its private part is not there: it is added, after the checks of its text.
        $unfinished = $duplicate && $this->lacksPrivatePart($sent, $fields['private']) ? $sent : null;

        if ($duplicate && !$unfinished) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_DUPLICATE_IGNORED'), 'error');

            // The text is posted: the next form of a reply in this topic had it again, in the place of its quote.
            $this->app->setUserState('com_kunena.postfields', null);
            $this->setRedirect(KunenaRoute::_("index.php?option=com_kunena&view=topic&catid={$category->id}&id={$lastTopic->id}&mesid={$lastTopic->last_post_id}", false));

            return;
        }

        // Set topic icon if permitted
        if ($this->config->topicIcons && isset($fields['icon_id']) && $topic->isAuthorised('edit', null, false)) {
            $topic->setIcon((int) $fields['icon_id']);
        }

        // Check for guest user if the IP, username or email are blacklisted
        if ($category->allowAnonymous && !$this->me->userid) {
            if ($this->checkIfBlacklisted($message)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGES_ERROR_BLACKLISTED'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // Remove IP address
        if (!$this->config->ipTracking) {
            $message->ip = '';
        }

        // Asked in a form from before the category became one where the users see only their own topics (or of an override): not posted with the
        // name of the member.
        if ($this->refusesAnonymous($category, (bool) $fields['anonymous'])) {
            return;
        }

        // If requested: Make message to be anonymous
        if ($fields['anonymous'] && $category->allowsAnonymous()) {
            $message->makeAnonymous();
        }

        // If configured: Hold posts from guests
        if (!$this->me->userid && $this->config->holdGuestPosts) {
            $message->hold = 1;
        }

        // If configured: Hold posts from users
        if ($this->me->userid && !$this->me->isModerator($category) && $this->me->posts < $this->config->holdNewUsersPosts) {
            $message->hold = 1;
        }

        // Prevent user abort from this point in order to maintain data integrity.
        @ignore_user_abort(true);

        // Mark attachments to be added or deleted.
        $attachments = $this->app->getInput()->get('attachments', [], 'array');
        $attachment  = $this->app->getInput()->get('attachment', [], 'array');
        $message->addAttachments(array_keys(array_intersect_key($attachments, $attachment)));
        $message->removeAttachments(array_keys(array_diff_key($attachments, $attachment)));

        // The browser may give back the text without the list of the uploads (back and forward): take the own uploads it names.
        $message->addAttachmentsFromText(ArrayHelper::toInteger(array_keys($attachments)));

        // Upload new attachments
        foreach ($_FILES as $key => $file) {
            $intkey = 0;

            if (preg_match('/\D*(\d+)/', $key, $matches)) {
                $intkey = (int) $matches[1];
            }

            if ($file['error'] != UPLOAD_ERR_NO_FILE) {
                $message->uploadAttachment($intkey, $key, $this->catid);
            }
        }

        // Not the subject of the message which is answered: nobody could reply in a topic with an address in its title from before the option.
        if ($this->config->urlSubjectTopic && (!isset($parent) || self::isOtherSubject((string) $message->subject, (string) $parent->subject))) {
            $url_subject = $this->checkURLInSubject($message->subject);

            if ($url_subject) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGES_ERROR_URL_IN_SUBJECT'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        if (!$this->me->checkUserAllowedLinksImages()) {
            $message->message = $this->removeLinksInMessage($message->message);

            // Also in the private part, which the rules of the text did not look at: a new user sent any link to the author of the
            // post he replied to.
            if (trim($fields['private']) !== '') {
                $fields['private'] = $this->removeLinksInMessage($fields['private']);
            }

            if ((string) $message->message === '' && trim($fields['private']) === '' && !$this->hasPrivateFile($message)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGE_EMPTY_LINKS_IMAGES_REMOVED_NOT_ALLOWED'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        $private = $this->privatePart($fields['private']);

        // Make sure that message has visible content (text, images or objects) to be shown.
        $html = KunenaParser::parseBBCode($message->message);

        if (!self::isVisible($html)) {
            // A private file is something too, as in edit(): the private part stays without its text.
            if (trim($private) !== '' || $this->hasPrivateFile($message)) {
                // Allow empty message if private message part has been filled up by setting a timestamp to avoid the identical message error.
                $date             = new Date();
                $message->message = trim((string) $message->message) !== '' ? $message->message : "[PRIVATE={$message->userid}{$date->getTimestamp()}]";
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // In the HTML: the plain text leaves out the address of a link with formatted text ([url=...][b]...[/b][/url]), and any number
        // of such links passed. With the links of the private part: any number of them was sent to its receiver.
        $maxlinks = $this->checkMaxLinks($html . ' ' . KunenaParser::parseBBCode($private), $topic);

        if (!$maxlinks) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_SPAM_LINK_PROTECTION'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Spam check of the plugins: the post is rejected or held for a moderator
        $spamCheck = $message->dispatchSpamCheck($topic, $category, $this->me, $isNew, KunenaUserHelper::getUserIp(), $private);

        if ($spamCheck->getVerdict() === KunenaCheckSpamEvent::REJECT) {
            $reason = $spamCheck->getReason();
            $this->app->enqueueMessage($reason !== '' ? htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') : Text::_('COM_KUNENA_POST_ERROR_SPAM_REJECTED'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($spamCheck->getVerdict() === KunenaCheckSpamEvent::HOLD) {
            $message->hold = 1;
        }

        if ($unfinished instanceof KunenaMessage) {
            $this->finishPrivatePart($unfinished, $private);

            return;
        }

        // A reply which waits for approval (or for its time) does not rename its topic: the post was hidden, and its new title was in all the lists.
        if (($message->hold || $scheduledTime > 0) && !$isNew && !$topic->hold) {
            $topic->subject = $topicSubject;
        }

        // A scheduled reply waits unapproved for its time. When one of the rules above holds it for review, the task does not publish it.
        if ($scheduledTime > 0) {
            $message->scheduled_review = $message->hold == 1 ? 1 : 0;
            $message->hold             = 1;
            $message->scheduled_time   = $scheduledTime;
        }

        // Activity integration
        $activity = KunenaFactory::getActivityIntegration();

        if ($message->hold == 0) {
            if (!$topic->exists()) {
                $activity->onBeforePost($message);
            } else {
                $activity->onBeforeReply($message);
            }
        } else {
            $activity->onBeforeHold($message);
        }

        // Save message
        try {
            // A save which the database refused gives false (no exception): the page said the message was posted (or saved), and
            // the subscribers got the mail of a post which is not there.
            if (!$message->save()) {
                throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
            }

            // Remembered for the flood protection: a message of an anonymous post keeps no user and no IP address.
            $this->app->setUserState('com_kunena.lastposttime', $dateNowUnix);
        } catch (Exception $e) {
            $unfinished = KunenaMessageHelper::get($message->duplicateOf());

            if ($this->answersTheSame($unfinished, $message) && $this->lacksPrivatePart($unfinished, $private)) {
                $this->finishPrivatePart($unfinished, $private);

                return;
            }

            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // The uploads which the saved message took are active now. They were marked before the checks of the post: a refused post
        // left them active without a message, and the scheduled task, which removes the pending uploads (status 0), never did.
        foreach ($message->getAttachmentsToAdd() as $attachmentToAdd) {
            if ((int) $attachmentToAdd->mesid !== (int) $message->id || $attachmentToAdd->status) {
                continue;
            }

            $attachmentToAdd->status = 1;

            try {
                $attachmentToAdd->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        // The tags of a new topic.
        if ($isNew && KunenaTopicTags::isEnabled()) {
            KunenaTopicTags::save((int) $topic->id, $this->app->getInput()->post->get('topic_tags', [], 'array'));
        }

        // Save IP address of user. Not the empty address of an anonymous post (it is removed so that nobody can tell the author):
        // it replaced the address which the profile had kept.
        if ($this->config->ipTracking && $message->ip) {
            $this->me->ip = $message->ip;
            $this->me->save();
        }

        // Not an anonymous post: the entry has the user and his IP address.
        if ((int) $message->userid && $this->me->isModerator($category) && $this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_ACTION,
                $isNew ? KunenaLog::LOG_TOPIC_CREATE : KunenaLog::LOG_POST_CREATE,
                ['mesid' => $message->id, 'parentid' => $this->id],
                $category,
                $topic,
            );
        }

        // Message has been sent, we can now clear saved form
        $posted = $this->app->getUserState('com_kunena.postfields');
        $this->app->setUserState('com_kunena.postfields', null);

        // Create Poll
        $poll_title   = $fields['poll_title'];
        // Without the options whose text is empty: a poll of empty options was made without an option.
        $poll_options = array_filter((array) $fields['poll_options'], static fn ($option): bool => trim((string) $option) !== '');

        // A poll is created, never changed here: the poll of the topic is edited with the first post (poll.edit). A reply which sent
        // the fields of a poll wrote them over the poll of the topic and its votes, with the right to create a poll only.
        $pollAllowed = $poll_options !== [] && trim($poll_title) !== '' && !(int) $topic->poll_id;

        if ($pollAllowed) {
            try {
                // The new topic of a guest, and the one which a member posts anonymously, has no owner: he may not change it afterwards, but the poll
                // belongs to this form, which offered it. It was refused, and lost.
                if ($isNew && (!$this->me->userid || ($fields['anonymous'] && $category->allowsAnonymous()))) {
                    $category->tryAuthorise('topic.poll.create');
                } else {
                    $topic->tryAuthorise('poll.create');
                }
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $pollAllowed = false;
            }
        }

        if ($pollAllowed) {
            $poll        = $topic->getPoll();
            $poll->title = $poll_title;

            if (!empty($fields['poll_time_to_live'])) {
                $poll->polltimetolive = $this->pollEndDate((string) $fields['poll_time_to_live'], (string) $poll->polltimetolive) ?? $poll->polltimetolive;
            }

            $poll->setOptions($poll_options);
            $pollCreated = true;

            try {
                $poll->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $pollCreated = false;
            }

            $topic->poll_id = $poll->id;

            try {
                $topic->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $pollCreated = false;
            }

            if ($pollCreated) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_CREATED'), 'success');
            }
        }

        // Removed orphaned attachments (one has added on the form and removed after before to submit)
        $this->removeOrphanedAttachments();

        // Post Private message
        try {
            $this->postPrivate($message, $private);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            // The post is there. The form comes back with the private text: sent again, it is added to the post.
            $this->app->setUserState('com_kunena.postfields', $posted);
            $this->setRedirectBack();

            return; // -- abort
        }

        // A scheduled reply notifies the subscribers when it is published (the moderators now when it is held for review).
        $scheduledOnly = $scheduledTime > 0 && !$message->scheduled_review;

        if (!$scheduledOnly) {
            $message->processNotification();
        }

        // The users who are mentioned in the message get an e-mail.
        $message->sendMentionNotifications();

        // Now try adding any new subscriptions if asked for by the poster
        $usertopic = $topic->getUserTopic();

        // Where the user may subscribe (as the box of the form is shown): a request subscribed with the subscriptions turned off, and a
        // guest got the error of the table.
        if ($fields['subscribe'] && !$usertopic->subscribed && $topic->isAuthorised('subscribe')) {
            try {
                $topic->subscribe(1);

                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUBSCRIBED_TOPIC'), 'success');

                // Activity integration
                $activity = KunenaFactory::getActivityIntegration();
                $activity->onAfterSubscribe($topic, 1);
            } catch (Exception $e) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_SUBSCRIBED_TOPIC') . ' ' . $e->getMessage(), 'error');
            }
        }

        if ($scheduledOnly) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_POST_SUCCESS_SCHEDULED', KunenaDate::getInstance($scheduledTime)->toKunena('datetime')), 'success');
        } elseif ($message->hold == 1) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCES_REVIEW'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_POSTED'), 'success');
        }

        // A message which was posted from a draft is not a draft anymore.
        if ($draftId = $this->app->getInput()->post->getInt('draftid', 0)) {
            KunenaDraftHelper::delete($draftId, $this->me->userid);
        }

        $category = KunenaCategoryHelper::get($this->return);

        if ($message->isAuthorised('read', null, false) && $this->id) {
            $this->setRedirect($message->getUrl($category, false));
        } elseif ($topic->isAuthorised('read')) {
            $this->setRedirect($topic->getUrl($category, false));
        } else {
            $this->setRedirect($category->getUrl(null, false));
        }
    }

    /**
     * The times of the last post of the poster, from every place where it is known (KunenaFloodPolicy takes the latest): the
     * messages of the user (of the IP address for a guest), and the session, for a post which keeps no user and no address.
     *
     * @since   Kunena 7.1
     */
    protected function getLastPostTimes(): array
    {
        $times  = [(int) $this->app->getUserState('com_kunena.lastposttime', 0)];
        $userid = (int) $this->me->userid;
        $ip     = KunenaUserHelper::getUserIp();

        if ($userid > 0 || $ip !== '') {
            $query = $this->db->createQuery()
                ->select('MAX(' . $this->db->quoteName('time') . ')')
                ->from($this->db->quoteName('#__kunena_messages'));

            if ($userid > 0) {
                $query->where($this->db->quoteName('userid') . ' = :userid')
                    ->bind(':userid', $userid, ParameterType::INTEGER);
            } else {
                $query->where($this->db->quoteName('userid') . ' = 0')
                    ->where($this->db->quoteName('ip') . ' = :ip')
                    ->bind(':ip', $ip);
            }

            $this->db->setQuery($query);

            try {
                $times[] = (int) $this->db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $times;
    }

    /**
     * Whether two texts are the same: the browser sends the ends of the lines its own way.
     *
     * @param   string  $text   A text.
     * @param   string  $other  The other text.
     *
     * @since   Kunena 8.0
     */
    protected static function isSameText(string $text, string $other): bool
    {
        return trim(str_replace("\r\n", "\n", $text)) === trim(str_replace("\r\n", "\n", $other));
    }

    /**
     * Refuses an anonymous post in a category which allows them, but where the users see only their own topics.
     *
     * @param   KunenaCategory  $category   The category of the post.
     * @param   bool            $anonymous  The member asked for it.
     *
     * @return  boolean  True when it was refused, with its message.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function refusesAnonymous(KunenaCategory $category, bool $anonymous): bool
    {
        if (!$anonymous || !$this->me->exists() || !$category->allowAnonymous || $category->allowsAnonymous()) {
            return false;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN'), 'error');
        $this->setRedirectBack();

        return true;
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function edit()
    {
        // Not in read-only mode: the forms are hidden, but the rights of the task (tryAuthorise()) do not look at the mode, and a
        // request with a token was saved.
        if ($this->refusedInReadOnlyMode()) {
            return;
        }

        // The editor has a second submit button which keeps the changes as a draft instead of saving them.
        if ($this->app->getInput()->post->getInt('savedraft', 0)) {
            $this->savedraft();

            return;
        }

        $this->id = $this->app->getInput()->getInt('mesid', 0);

        $message = KunenaMessageHelper::get($this->id);
        $topic   = $message->getTopic();

        // The private part is read from the field of the editors (message_private, as post() reads it): it was always empty here,
        // so an edit which kept only the private part was refused, or put the message in the trash. The reason is empty when the form
        // has no field of it (editMarkup off): the reason of the last edit (of a moderator) was saved again with the next edit of the
        // author, also in its history.
        $fields = [
            'name'              => $this->app->getInput()->getString('authorname', $message->name),
            'email'             => $this->app->getInput()->getString('email', $message->email),
            'subject'           => $this->postedText('subject'),
            'message'           => $this->postedText('message'),
            'modified_reason'   => $this->postedText('modified_reason'),
            'icon_id'           => $this->app->getInput()->getInt('topic_emoticon', $topic->icon_id),
            'anonymous'         => $this->app->getInput()->getInt('anonymous', 0),
            'poll_title'        => $this->app->getInput()->get('poll_title', null, 'raw') === null ? null : $this->postedText('poll_title'),
            'poll_options'      => $this->app->getInput()->get('polloptionsID', [], 'array'),
            'poll_time_to_live' => $this->app->getInput()->getString('poll_time_to_live', 0),
            'subscribe'         => $this->app->getInput()->getInt('subscribeMe', 0),
            'private'           => (string) $this->input->getRaw('message_private'),
            'params'            => '',
            'mesid'             => $this->id,
        ];

        // A request without a valid token may come from another site: nothing of it is kept for the edit form, so a
        // forged request cannot put its own values in the form of the user (as in post()).
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Kept for the form, as in post(): an edit refused by a rule of the text (a link in the subject, too many links) went back
        // to the form with the saved text, and what the user typed was lost. The fields name their message (mesid): the form of
        // the edit of another message does not take them.
        $this->app->setUserState('com_kunena.postfields', $fields + ['files' => $this->postedFiles(), 'private_files' => $this->postedPrivateFiles()] + $this->postedTopicFields());

        try {
            $message->tryAuthorise('edit');

            // As in post(): before the text is parsed.
            KunenaMessage::checkLength($fields['message'], \strlen((string) $message->message));

            if ($this->privatePart($fields['private']) !== '') {
                KunenaMessage::checkLength($fields['private'], \strlen((string) $this->savedPrivatePart($message)->body));
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // Load language file from the template.
        KunenaFactory::getTemplate()->loadLanguage();

        // "Let users edit the subject" set to No: the form shows the subject in a disabled field (or a hidden one), the post keeps it.
        // The posted subject was taken all the same, also for the topic when the post is its first one.
        if (!$this->config->allowChangeSubject && !$this->me->isModerator($message->getCategory())) {
            $fields['subject'] = (string) $message->subject;
        }

        // The subject of the topic which the edit gives (as below): it may not be the subject of another topic either, when the
        // subjects are unique. The rule was for a new topic only, and its subject was changed to the one of another topic after.
        $newSubject = trim((string) $fields['subject']);

        // The starter of the topic, taken before the message is made anonymous below: an anonymous message has user 0, as has a
        // topic which a guest or an anonymous user started, so the author of a reply who made it anonymous in his edit was
        // "the starter" of such a topic and renamed it (0 == 0). A guest starts no topic he may rename (as in newReply()).
        $startedTopic = (int) $message->userid > 0 && (int) $topic->first_post_userid === (int) $message->userid;
        $renames      = $newSubject !== trim((string) $message->subject)
            && ($topic->first_post_id == $message->id
            || ($this->config->allowChangeSubject && $startedTopic) || $this->me->isModerator($topic->getCategory()));

        if ($this->config->uniqueTopicSubject && $renames && mb_strtolower($newSubject) !== mb_strtolower(trim((string) $topic->subject))) {
            $own = KunenaCategoryHelper::getOwnTopicsOnlyWhere($this->me, 'a.category_id', 'a.first_post_userid');

            if (KunenaTopicHelper::subjectExists($this->db, $newSubject, (array) $this->me->getAllowedCategories(), $own)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_ERROR_SUBJECT_EXISTS'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // A scheduled reply is not made anonymous, as post() refuses it: the task which publishes it checks its author, found none,
        // took the date away and left the reply waiting for good, and no moderator was told.
        if (
            $fields['anonymous'] && $message->hold == 1 && $message->scheduled_time > 0
            && $message->getCategory()->allowsAnonymous() && (int) $message->userid === (int) $this->me->userid
        ) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SCHEDULE_ERROR_ANONYMOUS'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ((int) $message->userid === (int) $this->me->userid && $this->refusesAnonymous($message->getCategory(), (bool) $fields['anonymous'])) {
            return;
        }

        // Update message contents (the old text: a user who was mentioned before does not get a second e-mail)
        $oldMessageText = (string) $message->message;
        $oldSubject     = (string) $message->subject;
        // The mark comes back below when only a private text is left. A form without the field of the private part keeps it.
        if ($this->input->getRaw('message_private') !== null) {
            $fields['message'] = self::withoutPrivateMark((string) $fields['message']);
        }

        $message->edit($fields);

        // If requested by its author: make the message anonymous. A moderator who edited the post of a member made it anonymous.
        $madeAnonymous = $fields['anonymous'] && $message->getCategory()->allowsAnonymous() && (int) $message->userid === (int) $this->me->userid;

        if ($madeAnonymous) {
            $message->makeAnonymous();
        }

        // Prevent user abort from this point in order to maintain data integrity.
        @ignore_user_abort(true);

        // Mark attachments to be added or deleted.
        $attachments = $this->app->getInput()->get('attachments', [], 'array');
        $attachment  = $this->app->getInput()->get('attachment', [], 'array');

        $addList    = array_keys(array_intersect_key($attachments, $attachment));
        $addList    = ArrayHelper::toInteger($addList);
        $removeList = array_keys(array_diff_key($attachments, $attachment));
        $removeList = ArrayHelper::toInteger($removeList);

        $message->addAttachments($addList);
        $message->removeAttachments($removeList);

        // The browser may give back the text without the list of the uploads (back and forward): take the own uploads it names.
        $message->addAttachmentsFromText(ArrayHelper::toInteger(array_keys($attachments)));

        // Upload new attachments
        foreach ($_FILES as $key => $file) {
            $intkey = 0;

            if (preg_match('/\D*(\d+)/', $key, $matches)) {
                $intkey = (int) $matches[1];
            }

            if ($file['error'] != UPLOAD_ERR_NO_FILE) {
                $message->uploadAttachment($intkey, $key, $this->catid);
            }
        }

        // Only a subject which was changed: the author of an older post with an address in its title could not repair his text.
        $url_subject = self::isOtherSubject((string) $message->subject, $oldSubject) && $this->checkURLInSubject($message->subject);

        if ($url_subject && $this->config->urlSubjectTopic) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGES_ERROR_URL_IN_SUBJECT'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$this->me->checkUserAllowedLinksImages()) {
            $message->message = $this->removeLinksInMessage($message->message);

            // Also in the private part, which the rules of the text did not look at: a new user sent any link to the author of the
            // post he replied to.
            if (trim($fields['private']) !== '') {
                $fields['private'] = $this->removeLinksInMessage($fields['private']);
            }

            if ($message->message === '' && trim($fields['private']) === '' && !$this->hasPrivateFile($message)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGE_EMPTY_LINKS_IMAGES_REMOVED_NOT_ALLOWED'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        $private = $this->privatePart($fields['private']);

        // If user removed all the text and message doesn't contain images or objects, delete the message instead.
        $html = KunenaParser::parseBBCode($message->message);

        // A text which was not changed is not emptied: a video shows nothing with "Video" off in the template, and a new subject deleted the post.
        $visible = self::isVisible($html)
            || (!$removeList && trim($oldMessageText) !== '' && self::isSameText((string) $message->message, $oldMessageText));

        // Emptying the text deletes the message: only for a user who may delete it (userDeleteMessage, or a moderator). Only the
        // setting "when there are no replies" refused here, so with "never" or "all except the first message" a user deleted his
        // message, or the first message of his topic, by emptying its text.
        // A private file is something too: the private part stays without its text.
        $hasPrivate = trim((string) $fields['private']) !== '' || $this->postedPrivateFiles();

        // A post in the trash is not deleted again: it said "deleted" and was in the moderation log once more.
        if (!$visible && !$hasPrivate && ((int) $message->hold >= KunenaForum::DELETED || !$message->isAuthorised('delete'))) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$visible) {
            if ($hasPrivate) {
                // Allow empty message if private message part has been filled up.
                $message->message = trim((string) $message->message) !== '' ? $message->message : "[PRIVATE={$message->userid}]";
            } else {
                // Reload message (we don't want to change it).
                $message->load();

                $deleted = false;

                try {
                    $deleted = $message->publish(KunenaForum::DELETED);
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }

                if ($deleted) {
                    // As the delete button: in the log, and not back to a message which the user can no longer see ("no access").
                    if ($this->config->logModeration) {
                        $category = $topic->getCategory();
                        KunenaLog::log(
                            $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                            KunenaLog::LOG_POST_DELETE,
                            ['mesid' => $message->id],
                            $category,
                            $topic,
                        );
                    }

                    $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_DELETE'), 'success');
                    $this->app->setUserState('com_kunena.postfields', null);
                }

                $this->setRedirect($this->urlAfterDelete($message));

                return;
            }
        }

        // The icon and the subject of the topic after the empty text: an edit which deletes the message keeps nothing else of the
        // edit, and the delete saved the topic (the same object) with the new subject and icon. The icon only if permitted.
        if (!$this->isTopicIconOfForm($topic->getCategory(), $fields['icon_id'])) {
            $fields['icon_id'] = null;
        }

        if ($this->config->topicIcons && isset($fields['icon_id']) && $topic->isAuthorised('edit', null)) {
            $topic->setIcon((int) $fields['icon_id']);
        }

        // The edit sets the subject of the topic only when the subject of the message was changed, also for the first post: a reply
        // keeps the subject the topic had when it was written, and the fix of a typo in an old reply renamed the topic back; a topic
        // which a moderator renamed (the moderate form renames the topic, not its first post) got its old subject back when the
        // author fixed a typo in the first post.
        $subjectChanged = trim((string) $message->subject) !== trim($oldSubject);

        // Not while the message waits for approval in a topic which stays public: the new title was in all the lists before a moderator
        // saw it. The topic gets the subject of its first message when that is approved (KunenaMessage::update()).
        $waits = $message->hold && !$topic->hold && ($topic->first_post_id != $message->id || $topic->posts > 1);

        // A moderator of the category too (as the post of a reply takes it): only the global moderators were.
        if (!$waits && $subjectChanged && ($topic->first_post_id == $message->id || ($this->config->allowChangeSubject && $startedTopic) || $this->me->isModerator($topic->getCategory()))) {
            $topic->subject = $fields['subject'];
        }

        // In the HTML: the plain text leaves out the address of a link with formatted text ([url=...][b]...[/b][/url]), and any number
        // of such links passed. With the links of the private part: any number of them was sent to its receiver.
        $maxlinks = $this->checkMaxLinks($html . ' ' . KunenaParser::parseBBCode($private), $topic);

        if (!$maxlinks) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_SPAM_LINK_PROTECTION'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Activity integration
        $activity = KunenaFactory::getActivityIntegration();
        $activity->onBeforeEdit($message);

        // Asked before the save: a first post which goes back to its approval (or is made anonymous by its author) is not the first post of the
        // topic, or not of its author, afterwards. The changes of the poll and of the tags of the same form were lost.
        $isFirstPost = (int) $topic->first_post_id === (int) $message->id;
        $mayTag      = $this->me->userid == $topic->first_post_userid || $this->me->isModerator($topic->getCategory());
        $pollRefusal = [];

        foreach ($isFirstPost && $fields['poll_title'] !== null ? ['poll.create', 'poll.edit', 'poll.delete'] : [] as $action) {
            try {
                $topic->tryAuthorise($action);
            } catch (Exception $e) {
                $pollRefusal[$action] = $e;
            }
        }

        // Save message
        try {
            // A save which the database refused gives false (no exception): the page said the message was posted (or saved), and
            // the subscribers got the mail of a post which is not there.
            if (!$message->save()) {
                throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // Saved: the fields are not for a form any more.
        $posted = $this->app->getUserState('com_kunena.postfields');
        $this->app->setUserState('com_kunena.postfields', null);

        // The uploads which the saved message took are active now. They were marked before the checks of the post: a refused post
        // left them active without a message, and the scheduled task, which removes the pending uploads (status 0), never did.
        foreach ($message->getAttachmentsToAdd() as $attachmentToAdd) {
            if ((int) $attachmentToAdd->mesid !== (int) $message->id || $attachmentToAdd->status) {
                continue;
            }

            $attachmentToAdd->status = 1;

            try {
                $attachmentToAdd->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        // The mentions of the saved text (after the message was made anonymous: the e-mail names the author of the message). They were
        // sent before the checks of the edit: a refused edit still notified the users, and the corrected one notified them again.
        $message->sendMentionNotifications($oldMessageText, false);

        $isMine = $this->me->userid == $message->userid;

        // The tags of the topic are changed with its first message, by the author of the topic or a moderator.
        if (
            KunenaTopicTags::isEnabled() && $isFirstPost
            && $this->app->getInput()->post->getInt('topic_tags_present', 0)
            && $mayTag
        ) {
            KunenaTopicTags::save((int) $topic->id, $this->app->getInput()->post->get('topic_tags', [], 'array'));
        }

        // Not the edit which made the message anonymous: its author was not "mine" any more, so the moderation log told the moderators of
        // the category his name with the topic. His history does not name him either.
        if ($this->config->logModeration && !$madeAnonymous) {
            KunenaLog::log(
                $isMine ? KunenaLog::TYPE_ACTION : KunenaLog::TYPE_MODERATION,
                KunenaLog::LOG_POST_EDIT,
                ['mesid' => $message->id, 'reason' => $fields['modified_reason']],
                $topic->getCategory(),
                $topic,
                !$isMine ? $message->getAuthor() : null,
            );
        }

        $subscribe = $this->app->getInput()->getInt('subscribeMe');

        // Loaded again: the save of the message has counted the posts of the user in the topic anew (a message which was made
        // anonymous is no longer his), and the save below writes all the values of the row.
        $usertopic = KunenaTopicUserHelper::get($topic, null, true);

        if ($topic->isAuthorised('subscribe')) {
            if ($subscribe) {
                $usertopic->subscribed = 1;
            } else {
                $usertopic->subscribed = 0;
            }

            $usertopic->save();
        }

        // The poll of the topic is changed with its first post only. The edit form of a reply had the button of the poll too, with an
        // empty dialog: its OK button sent an empty title, which removed the poll of the topic, and a filled dialog replaced the poll
        // and its votes.
        $poll_title = $isFirstPost ? $fields['poll_title'] : null;

        if ($poll_title !== null) {
            // Save changes into poll. Without the options whose text is empty: a poll whose options were all emptied was kept with
            // none (all its options and votes deleted); it is removed now, as a poll without options is.
            $poll_options = array_filter((array) $fields['poll_options'], static fn ($option): bool => trim((string) $option) !== '');
            $poll         = $topic->getPoll();

            // Not empty(): the title "0" deleted the poll with its votes.
            if ($poll_options !== [] && trim($poll_title) !== '') {
                $poll->title = $poll_title;

                if ($fields['poll_time_to_live'] === '') {
                    // The field of the end was cleared (a form without it sends nothing, the default 0): no end. The old end
                    // was kept, so the poll still closed on it.
                    $poll->polltimetolive = '1000-01-01 00:00:00';
                } elseif (!empty($fields['poll_time_to_live'])) {
                    $poll->polltimetolive = $this->pollEndDate((string) $fields['poll_time_to_live'], (string) $poll->polltimetolive) ?? $poll->polltimetolive;
                }

                $poll->setOptions($poll_options);

                if (!$topic->poll_id) {
                    // Create a new poll
                    try {
                        isset($pollRefusal['poll.create']) && throw $pollRefusal['poll.create'];
                        $poll->save();
                        $topic->poll_id = $poll->id;
                        $topic->save();
                        $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_CREATED'), 'success');
                    } catch (Exception $e) {
                        $this->app->enqueueMessage($e->getMessage(), 'error');
                    }
                } else {
                    // Edit existing poll, the right poll.edit also refuses a poll with votes when allowUserEditPoll is off
                    try {
                        isset($pollRefusal['poll.edit']) && throw $pollRefusal['poll.edit'];
                        $poll->save();
                        $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_EDITED'), 'success');
                    } catch (KunenaExceptionAuthorise $e) {
                        // The message is saved all the same: the refusal of the poll is a caveat, not a failure
                        $this->app->enqueueMessage($e->getMessage(), 'warning');
                    } catch (Exception $e) {
                        $this->app->enqueueMessage($e->getMessage(), 'error');
                    }
                }
            } elseif ($poll->exists() && (!$poll_options || $poll_title === '')) {
                // Delete poll. Not for a title of spaces with its options: the poll stays as it was.
                try {
                    isset($pollRefusal['poll.edit']) && throw $pollRefusal['poll.edit'];
                    isset($pollRefusal['poll.delete']) && throw $pollRefusal['poll.delete'];
                    $poll->delete();
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_DELETED'), 'success');
                } catch (KunenaExceptionAuthorise $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'warning');
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        // Removed orphaned attachments (one has added on the form and removed after before to submit)
        $this->removeOrphanedAttachments();

        // Edit Private message.
        try {
            $this->editPrivate($message, $private);
        } catch (Exception $e) {
            // The form comes back with the private text.
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->app->setUserState('com_kunena.postfields', $posted);
            $this->setRedirectBack();

            return;
        }

        $activity->onAfterEdit($message);

        $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_EDIT'), 'success');

        // A message which was saved from a draft is not a draft anymore.
        if ($draftId = $this->app->getInput()->post->getInt('draftid', 0)) {
            KunenaDraftHelper::delete($draftId, $this->me->userid);
        }

        // A scheduled reply (not held for review) keeps waiting for its time: it is not for the moderators.
        if ($message->hold == 1 && !($message->scheduled_time > 0 && !$message->scheduled_review)) {
            // If user cannot approve message by himself, send email to moderators.
            if (!$topic->isAuthorised('approve')) {
                $message->processNotification();
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_GEN_MODERATED'), 'success');
        }

        // Redirect edit first message when category is under review and the editor cannot read the topic (its author can)
        if (
            $message->hold == 1 && $message->getCategory()->review && $topic->first_post_id == $message->id && !$this->me->isModerator()
            && !$topic->isAuthorised('read')
        ) {
            $this->setRedirect($message->getCategory()->getUrl($this->return, false));
        } else {
            $this->setRedirect($message->getUrl($this->return, false));
        }
    }

    /**
     * The end of a poll, from the free text field of the poll dialog: a date and time which PHP reads, or a date in the format of
     * the date picker (the end of that day). A text which is no date is no end (and a message says so): it was an error of the
     * date parser, after the topic was saved already.
     *
     * @param   string  $value   The text of the field.
     * @param   string  $stored  The end which the poll has (SQL date, UTC).
     *
     * @return  string|null  The end as SQL date, null for a text which is no date.
     *
     * @since   Kunena 8.0
     */
    protected function pollEndDate(string $value, string $stored = ''): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        // The date which stands for "no end" (1000-01-01), as the poll dialog of CKEditor sends it back for a poll without an end:
        // it was the end of that day, so the poll was closed by any edit of its topic. Not a year typed with two digits (0027).
        if (preg_match('/^(\d{4})-/', $value, $year) && (int) $year[1] < 1970 && (int) $year[1] >= 100) {
            return null;
        }

        // The last year of the database, as a date for "never": its last day ends in the year 10000 (UTC) west of Greenwich, which the database
        // refuses, and the poll was lost.
        if (isset($year[1]) && (int) $year[1] === 9999) {
            return '9999-12-31 00:00:00';
        }

        // The end is a time of the user, as the date of a scheduled reply (else of the site): it was read as UTC, so a poll of a
        // user eight hours behind ended in the afternoon of its last day.
        try {
            $timezone = new DateTimeZone((string) $this->app?->getIdentity()?->getParam('timezone') ?: (string) $this->app?->get('offset') ?: 'UTC');
        } catch (Exception) {
            $timezone = new DateTimeZone('UTC');
        }

        // A day without a time (the date field of the browser sends yyyy-mm-dd) is the end of that day, as a date of the date
        // picker is: PHP reads it as the start of the day, and the poll ended a day early.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            // The day which the dialog showed: the end was not changed, and it keeps its time. It became the end of that day of the
            // user who edits: a moderator in another time zone moved the end, and opened a poll again which had ended.
            if ((int) $stored >= 1970 && (new Date($stored))->setTimezone($timezone)->format('Y-m-d', true) === $value) {
                return $stored;
            }

            $date = KunenaDate::fromPicker($value, '', false);

            if ($date !== null) {
                return (new Date($date . ' 23:59:59', $timezone))->toSql();
            }
        }

        try {
            return (new Date($value, $timezone))->toSql();
        } catch (Exception) {
            $date = KunenaDate::fromPicker($value, '', false);

            if ($date !== null) {
                return (new Date($date . ' 23:59:59', $timezone))->toSql();
            }
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_ERROR_END_DATE'), 'warning');

        return null;
    }

    /**
     * Refuse the task when the forum is in read only mode ("Allow users only to read messages"): a message, and back to the page.
     * The posting, the edit and the moderation ask the rights of the message or the topic, which refuse everything but reading
     * in that mode. A thank you, a reaction, a vote, a bookmark and the answer of a topic did not: their buttons are hidden, but
     * a request with a token still wrote them.
     *
     * @return  boolean  True when the task is refused.
     *
     * @since   Kunena 8.0
     */
    protected function refusedInReadOnlyMode(): bool
    {
        if (!$this->config->readOnly) {
            return false;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_WARNING_READONLY'), 'error');
        $this->setRedirectBack();

        return true;
    }

    /**
     * Is the icon one which the form of a topic may give.
     *
     * @param   KunenaCategory  $category  The category of the topic.
     * @param   int|null        $iconId    The posted icon (null: none).
     *
     * @since   Kunena 8.0
     */
    protected function isTopicIconOfForm(KunenaCategory $category, ?int $iconId): bool
    {
        // The icon of a topic is one which the forms offer (topicicons()): a published icon of the users of the set of icons of the
        // category. Any number was taken: the icon of a system state (500-505: moved, deleted, locked...) or a number larger than
        // the column, a database error.
        if ($iconId === null || $iconId === 0) {
            return true;
        }

        $iconset = (string) $category->iconset;
        /**
         * A file in the folder of Joomla, not an address; the name of the set is checked below, before the file is read (for the
         * taint analysis of Psalm).
         * @noinspection PhpUndefinedClassInspection The taint kinds of Psalm 7 (url_*), which PhpStorm reads as classes.
         * @psalm-taint-escape url_component
         * @psalm-taint-escape url_path
         */
        $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons/' . $iconset . '/topicicons.xml';

        // As KunenaTemplate::getTopicIcon() shows them: without a set of its own, the default one.
        // With the D modifier: without it "$" also matches before a line break at the end of the name.
        if ($iconset === '' || preg_match('/^[\w\-]+$/D', $iconset) !== 1 || !is_file($xmlfile)) {
            $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons/default/topicicons.xml';
        }

        $xml = is_file($xmlfile) ? simplexml_load_string((string) file_get_contents($xmlfile)) : false;

        foreach ($xml ? $xml->icons : [] as $icons) {
            $type = (string) $icons->attributes()->type;

            foreach ($icons->icon as $icon) {
                $attributes = $icon->attributes();

                if ((int) $attributes->id === $iconId && (int) $attributes->published && ((string) $attributes->type ?: $type) === 'user') {
                    return true;
                }
            }
        }

        return false;
    }
}
