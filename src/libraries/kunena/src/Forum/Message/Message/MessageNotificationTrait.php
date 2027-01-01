<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Forum.Message
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Message\Message;

\defined('_JEXEC') or die();

use ArgumentCountError;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Email\KunenaDigest;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Email\KunenaEmailUnsubscribe;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryTranslation;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHistory;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserFollow;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use ValueError;

/**
 * The e-mails about a message: who gets one, their texts and headers, and the sending. A part of the KunenaMessage.
 *
 * @psalm-require-extends KunenaDatabaseObject
 *
 * @since   Kunena 8.0
 */
trait MessageNotificationTrait
{
    /**
     * The users who were told about a message in this request, by the id of the message (an approval loads the message again).
     *
     * @var     array<int, int[]>
     * @since   Kunena 8.0
     */
    private static array $toldUsers = [];

    /**
     * Add the headers which describe the message (X-Forum-*) and the ones which let the mail program thread the e-mails
     * of a topic (Message-ID, In-Reply-To and References), so filters and threads can be made.
     *
     * @param   Mail  $mail  The mail.
     *
     * @since   Kunena 8.0
     */
    protected function addForumHeaders(Mail $mail): void
    {
        // On by default: the option is not in the stored configuration until it has been saved once.
        if (isset($this->_config->emailForumHeaders) && !$this->_config->emailForumHeaders) {
            return;
        }

        $topic    = $this->getTopic();
        $category = $this->getCategory();

        // A header is one line. It is text: the name of the author is not escaped for HTML ("Tom &amp; Jerry"), and a "<" is a part of it
        // (strip_tags() cut the subject "I <3 this forum"). The mailer encodes the value itself when it makes the mail: encoded here, a
        // longer title with other characters than ASCII had line breaks, which addCustomHeader() refuses, and nobody got the mail.
        $clean = static fn ($value): string => MailHelper::cleanLine(trim((string) preg_replace('/\s+/', ' ', (string) $value)));

        $headers = [
            'X-Forum'             => 'kunena',
            'X-Forum-URL'         => Uri::root(),
            'X-Forum-Name'        => $this->_config->boardTitle,
            'X-Forum-Category'    => $category->getOriginalName(),
            'X-Forum-Category-Id' => (int) $category->id,
            'X-Forum-Topic'       => $topic->subject,
            'X-Forum-Topic-Id'    => (int) $topic->id,
            'X-Forum-Post-Id'     => (int) $this->id,
            'X-Forum-Type'        => $this->parent ? 'reply' : 'new-topic',
            'X-Forum-Who'         => $this->getAuthor()->getName($this->name, false),
        ];

        foreach ($headers as $name => $value) {
            $mail->addCustomHeader($name, $clean($value));
        }

        // The threading: the first message of a topic starts the thread, a reply points to the message it answers and to the start.
        $firstPostId     = (int) $topic->first_post_id;
        $mail->MessageID = $this->getEmailMessageId((int) $this->id, (int) $topic->id, $firstPostId);

        if ($this->parent && $firstPostId && (int) $this->id !== $firstPostId) {
            $start  = $this->getEmailMessageId($firstPostId, (int) $topic->id, $firstPostId);
            $parent = $this->getEmailMessageId((int) $this->parent, (int) $topic->id, $firstPostId);

            $mail->addCustomHeader('In-Reply-To', $parent);
            $mail->addCustomHeader('References', $parent === $start ? $start : $start . ' ' . $parent);
        }
    }

    /**
     * The headers of the e-mail of a notification (the unsubscribe headers and the headers of the forum).
     *
     * @param   Mail   $mail         The mail.
     * @param   int    $subscription 1 for a subscriber, 0 for a moderator.
     * @param   int    $recipientId  The user who gets the mail.
     * @param   bool   $follower     The recipient follows the author.
     *
     * @return  string  The address to unsubscribe (empty when the mail has none).
     *
     * @since   Kunena 8.0
     */
    protected function addNotificationHeaders(Mail $mail, int $subscription, int $recipientId, bool $follower): string
    {
        // Subscribers can unsubscribe from the email itself: a reply is a topic subscription, a new topic a category subscription.
        $unsubscribeUrl = '';

        if ($subscription && $recipientId > 0) {
            // A reply also goes to the subscribers of the category (categorySubscriptions "post"): one who did not subscribe to the
            // topic gets the link of the category (the link of the topic unsubscribed him from nothing, the e-mails kept coming).
            $topicSubscriber = $this->parent && KunenaTopicUserHelper::get((int) $this->thread, $recipientId)->subscribed;
            $type            = $topicSubscriber ? KunenaEmailUnsubscribe::TOPIC : KunenaEmailUnsubscribe::CATEGORY;
            $id              = $topicSubscriber ? (int) $this->thread : (int) $this->catid;

            if ($follower) {
                // The recipient gets this e-mail because he follows the author.
                $type = KunenaEmailUnsubscribe::FOLLOW;
                $id   = (int) $this->userid;
            }

            $unsubscribeUrl = KunenaEmailUnsubscribe::getUrl($type, $id, $recipientId);

            // One-click unsubscribe of mail programs (RFC 8058).
            $mail->addCustomHeader('List-Unsubscribe', '<' . KunenaEmailUnsubscribe::getPostUrl($type, $id, $recipientId) . '>');
            $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }

        $this->addForumHeaders($mail);

        return $unsubscribeUrl;
    }

    /**
     * @param   Mail    $mail          mail
     * @param   int     $subscription  subscription
     * @param   string  $subject       subject
     * @param   string  $url           url
     * @param   bool    $once          once
     * @param   int     $recipientId   The user who gets the mail.
     * @param   bool    $follower      The recipient follows the author.
     * @param   bool    $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function attachEmailBody(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId = 0, bool $follower = false, bool $approvedAuthor = false): void
    {
        if ($approvedAuthor) {
            // The author did not subscribe to this e-mail: nothing to unsubscribe from.
            $this->addForumHeaders($mail);
            $unsubscribeUrl = '';
        } else {
            $unsubscribeUrl = $this->addNotificationHeaders($mail, $subscription, $recipientId, $follower);
        }

        $layout = KunenaLayout::factory('Email/Subscription')->debug(false)
            ->set('mail', $mail)
            ->set('message', $this)
            ->set('messageUrl', $url)
            ->set('once', $once)
            ->set('unsubscribeUrl', $unsubscribeUrl)
            ->set('approved', $approvedAuthor);

        try {
            $msg = trim($layout->render($subscription || $approvedAuthor ? 'default' : 'moderator'));
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        $mail->setBody($msg);
    }

    /**
     * Send the e-mail of a notification to one address: from the mail template of Joomla (the setting of the forum), or from the
     * layout of the template of the forum.
     *
     * @param   Mail    $mail          The mail (the sender is set).
     * @param   int     $subscription  1 for a subscriber, 0 for a moderator.
     * @param   string  $subject       The subject (for the layout).
     * @param   string  $url           The address of the message.
     * @param   bool    $once          Only the first message is mailed.
     * @param   int     $recipientId   The user who gets the mail.
     * @param   bool    $follower      The recipient follows the author.
     * @param   string  $email         The address.
     * @param   string  $language      The language of the recipient.
     * @param   bool    $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @since   Kunena 8.0
     */
    protected function deliverNotification(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId, bool $follower, string $email, string $language, bool $approvedAuthor = false): bool
    {
        $templateId = $subscription || $approvedAuthor ? 'com_kunena.subscription' : 'com_kunena.moderator';

        // The option "UTM Source": the link of the mail says that the visit comes from an e-mail of the forum.
        $url = KunenaEmail::utm($url);

        if (KunenaMailTemplate::isUsed($templateId)) {
            if ($approvedAuthor) {
                // The author did not subscribe to this e-mail: nothing to unsubscribe from.
                $this->addForumHeaders($mail);
                $unsubscribeUrl = '';
            } else {
                $unsubscribeUrl = $this->addNotificationHeaders($mail, $subscription, $recipientId, $follower);
            }

            $data = $this->getMailTemplateData($subscription, $url, $once, $unsubscribeUrl, $approvedAuthor);

            return KunenaMailTemplate::send($templateId, $language, $mail, $data['html'], $data['plain'], ['sitename', 'boardtitle', 'heading', 'subject', 'topic', 'category', 'author', 'url'], $email);
        }

        $this->attachEmailBody($mail, $subscription, $subject, $url, $once, $recipientId, $follower, $approvedAuthor);

        return KunenaEmail::send($mail, [$email]);
    }

    /**
     * Gather necessary data to be able to send the notification mail
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    private function gatherNotificationData(): array
    {
        if ($this->hold > 1) {
            return [[], false, []];
        }

        if ($this->hold == 1) {
            $mailsubs   = 0;
            $mailmods   = $this->_config->mailModerators >= 0;
            $mailadmins = $this->_config->mailAdministrators >= 0;
        } else {
            $mailsubs   = (bool) $this->_config->allowSubscriptions;
            $mailmods   = $this->_config->mailModerators >= 1;
            $mailadmins = $this->_config->mailAdministrators >= 1;
        }

        $once = false;

        // In the mode where the category subscribers get every post, "only the first post" is for the topic subscribers only.
        $markCategorySubscribers = false;

        if ($mailsubs) {
            if (!$this->parent) {
                // New topic: Send email only to category subscribers
                $mailsubs = $this->_config->categorySubscriptions != 'disabled' ? KunenaAccess::CATEGORY_SUBSCRIPTION : 0;
                $once     = $this->_config->categorySubscriptions == 'topic';
            } elseif ($this->_config->categorySubscriptions != 'post') {
                // Existing topic: Send email only to topic subscribers
                $mailsubs = $this->_config->topicSubscriptions != 'disabled' ? KunenaAccess::TOPIC_SUBSCRIPTION : 0;
                $once     = $this->_config->topicSubscriptions == 'first';
            } else {
                // Existing topic: Send email to both category and topic subscribers
                $mailsubs = $this->_config->topicSubscriptions == 'disabled'
                    ? KunenaAccess::CATEGORY_SUBSCRIPTION
                    : KunenaAccess::CATEGORY_SUBSCRIPTION | KunenaAccess::TOPIC_SUBSCRIPTION;

                // The topic subscribers get the first new post only, the category subscribers every post: the recipients who
                // subscribed to the category are marked below, their e-mail does not say that it is the last one.
                $once                    = $this->_config->topicSubscriptions == 'first';
                $markCategorySubscribers = $once;
            }
        }

        // Get all subscribers, moderators and admins who should get the email.
        $emailToList = KunenaAccess::getInstance()->getSubscribers(
            $this->catid,
            $this->thread,
            $mailsubs,
            $mailmods,
            $mailadmins,
            self::notificationExcludeList((int) KunenaUserHelper::getMyself()->userid, (int) $this->userid),
            true,
        );

        if ($markCategorySubscribers && $emailToList) {
            $categorySubscribers = array_map(intval(...), KunenaAccess::getInstance()->loadSubscribers($this->getTopic(), KunenaAccess::CATEGORY_SUBSCRIPTION));

            foreach ($emailToList as $emailTo) {
                if (\in_array((int) $emailTo->id, $categorySubscribers, true)) {
                    $emailTo->categorySubscriber = 1;
                }
            }
        }

        // The followers of the author get an e-mail about a new topic of him (if they may read the category and do not
        // get the e-mail already as subscribers of the category).
        if (!$this->parent && !$this->hold && KunenaUserFollow::isEnabled()) {
            $known    = array_map(static fn ($recipient): int => (int) $recipient->id, $emailToList);
            $category = $this->getCategory();

            foreach (KunenaUserFollow::getRecipients((int) $this->userid, true) as $follower) {
                $followerId = (int) $follower->id;

                // Nor the current user (as the subscribers, notificationExcludeList()): the moderator who approved the topic of a user
                // whom he follows got the e-mail of the topic which he had just approved.
                if (
                    $followerId === (int) $this->userid || \in_array($followerId, $known, true)
                    || $followerId === (int) KunenaUserHelper::getMyself()->userid
                    || !$category->isAuthorised('read', KunenaUserHelper::get($followerId))
                ) {
                    continue;
                }

                $follower->subscription = 1;
                $follower->moderator    = 0;
                $follower->admin        = 0;
                $follower->follower     = 1;
                $emailToList[]          = $follower;
                $known[]                = $followerId;
            }
        }

        // Nobody gets subscription e-mails about the posts of a user whom he ignores (moderators and administrators
        // still get the e-mails they get because of their task).
        $ignoredBy = $emailToList !== [] ? KunenaUserIgnore::getIgnoredBy((int) $this->userid) : [];

        if ($ignoredBy !== []) {
            foreach ($emailToList as $key => $emailTo) {
                if (!\in_array((int) $emailTo->id, $ignoredBy, true)) {
                    continue;
                }

                if ($emailTo->moderator || $emailTo->admin) {
                    $emailTo->subscription = 0;
                } else {
                    unset($emailToList[$key]);
                }
            }

            $emailToList = array_values($emailToList);
        }

        // Only who may read the message: the access of the category does not say it in a category where the users see only their
        // own topics (a follower of such a category would get the topics of the others).
        if ($emailToList && $this->getCategory()->params->get('ownTopicsOnly')) {
            $emailToList = array_values(array_filter(
                $emailToList,
                fn ($emailTo): bool => !empty($emailTo->id) && $this->isAuthorised('read', KunenaUserHelper::get((int) $emailTo->id)),
            ));
        }

        $sentusers = [];

        foreach ($emailToList as $emailTo) {
            if (!$emailTo->email || !MailHelper::isEmailAddress($emailTo->email)) {
                continue;
            }

            // A category subscriber gets the next posts of the topic anyway: his topic subscription is not marked as sent.
            // Nor by the e-mail of a new topic, which goes by the option of the category: its replies have their own.
            if ($this->parent && empty($emailTo->categorySubscriber)) {
                $sentusers[] = $emailTo->id;
            }
        }

        return [$emailToList, $once, $sentusers];
    }

    /**
     * The Message-ID of the e-mail of a message: the first message of a topic has the id of the topic, the other messages
     * have the id of the message, so the e-mail of a reply can point to the e-mail of the message it answers.
     *
     * @param   int   $messageId    The message id.
     * @param   int   $topicId      The topic id.
     * @param   int   $firstPostId  The id of the first message of the topic.
     *
     * @since   Kunena 8.0
     */
    protected function getEmailMessageId(int $messageId, int $topicId, int $firstPostId): string
    {
        $local = $messageId === $firstPostId || !$firstPostId ? 'kunena-topic-' . $topicId : 'kunena-post-' . $messageId;

        return '<' . $local . '@' . $this->getMessageIdDomain() . '>';
    }

    /**
     * The values of the tags of the mail template of a notification: for the html body and for the plain text body.
     *
     * @param   int     $subscription    1 for a subscriber, 0 for a moderator.
     * @param   string  $url             The address of the message.
     * @param   bool    $once            Only the first message is mailed.
     * @param   string  $unsubscribeUrl  The address to unsubscribe (empty when there is none).
     * @param   bool    $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @return  array  html and plain.
     *
     * @since   Kunena 8.0
     */
    protected function getMailTemplateData(int $subscription, string $url, bool $once, string $unsubscribeUrl, bool $approvedAuthor = false): array
    {
        $topic   = $this->getTopic();
        $subject = $this->subject ?: $topic->subject;

        $authorName = $this->getAuthor()->getName('???', false);

        if ($approvedAuthor) {
            $heading = Text::_(self::subscriptionHeadingKey((bool) $this->parent, true));
            $note    = '';
        } elseif ($subscription) {
            $heading = self::formatEmailHeading(Text::_(self::subscriptionHeadingKey((bool) $this->parent, false)), $this->_config->boardTitle, $authorName);
            $note    = Text::_($this->parent ? 'COM_KUNENA_POST_EMAIL_NOTIFICATION2' : 'COM_KUNENA_POST_EMAIL_NOTIFICATION2_CAT');
        } else {
            $heading = self::formatEmailHeading(Text::_(empty($this->modified_time) ? 'COM_KUNENA_POST_EMAIL_MOD1' : 'COM_KUNENA_POST_EMAIL_MOD3'), $this->_config->boardTitle, $authorName);
            $note    = Text::_('COM_KUNENA_POST_EMAIL_MOD2');
        }

        $more   = $once && !$approvedAuthor ? Text::_($this->parent ? 'COM_KUNENA_POST_EMAIL_NOTIFICATION_MORE_READ' : 'COM_KUNENA_POST_EMAIL_NOTIFICATION_MORE_SUBSCRIBE') : '';
        $footer = Text::_('COM_KUNENA_POST_EMAIL_NOTIFICATION3');
        $esc    = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        $common = [
            'sitename'   => Factory::getApplication()->get('sitename'),
            'boardtitle' => $this->_config->boardTitle,
            'heading'    => $heading,
            'subject'    => $subject,
            'topic'      => $topic->subject,
            'category'   => $this->getCategory()->name,
            'author'     => $authorName,
            'url'        => $url,
        ];

        $html = $common + [
            'message'     => $this->_config->mailFull ? '<p style="margin:18px 0 4px;color:#888888">' . $esc(Text::_('COM_KUNENA_MESSAGE')) . ':</p><div style="border-left:3px solid #dddddd;padding:4px 14px;margin:0 0 6px">' . $this->displayField('message', true, 'subscription') . '</div>' : '',
            'more'        => $more ? '<p style="font-size:14px">' . $esc($more) . '</p>' : '',
            'footer'      => $esc($footer) . ($note !== '' ? '<br>' . $esc($note) : ''),
            'unsubscribe' => self::unsubscribeHtml($unsubscribeUrl, Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC'), Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE')),
        ];

        $plain = $common + [
            'message'     => $this->_config->mailFull ? Text::_('COM_KUNENA_MESSAGE') . ":\n" . $this->displayField('message', false) . "\n" : '',
            'more'        => $more ? $more . "\n" : '',
            'footer'      => $footer . ($note !== '' ? "\n" . $note : ''),
            'unsubscribe' => self::unsubscribePlain($unsubscribeUrl, Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC')),
        ];

        return ['html' => $html, 'plain' => $plain];
    }

    /**
     * The tag {UNSUBSCRIBE} of the HTML of a notification: the text and a link which the recipient clicks (nothing when there
     * is no address: a mail which the recipient did not subscribe to).
     *
     * @param   string  $url          The address to unsubscribe (KunenaEmailUnsubscribe::getUrl()).
     * @param   string  $description  The text before the link (COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC).
     * @param   string  $label        The text of the link (COM_KUNENA_EMAIL_UNSUBSCRIBE).
     *
     * @since   Kunena 8.0
     */
    public static function unsubscribeHtml(string $url, string $description, string $label): string
    {
        if ($url === '') {
            return '';
        }

        $esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        return '<p style="font-size:12px;color:#999999">' . $esc($description) . ' <a href="' . $esc($url) . '" style="color:#999999">' . $esc($label) . '</a></p>';
    }

    /**
     * The tag {UNSUBSCRIBE} of the text of a notification: the text, then the address on its own line (which mail programs
     * make a link of).
     *
     * @param   string  $url          The address to unsubscribe.
     * @param   string  $description  The text before the address.
     *
     * @since   Kunena 8.0
     */
    public static function unsubscribePlain(string $url, string $description): string
    {
        return $url === '' ? '' : $description . "\n" . $url;
    }

    /**
     * The heading of a notification email: the translated text with the forum name (%1$s) and the name of the author (%2$s).
     * A text without a placeholder, or with a placeholder which cannot be filled, gets the forum name appended.
     *
     * @param   string  $text        The translated text.
     * @param   string  $boardTitle  The name of the forum.
     * @param   string  $author      The name of the author of the message.
     *
     * @since   Kunena 8.0
     */
    public static function formatEmailHeading(string $text, string $boardTitle, string $author): string
    {
        if (preg_match('/%(\d+\$)?s/', $text)) {
            try {
                return \sprintf($text, $boardTitle, $author);
            } catch (ValueError | ArgumentCountError) {
                // A broken translation must not stop the notification.
            }
        }

        return $text . ' ' . $boardTitle;
    }

    /**
     * The ids of the users which are mentioned in a text: [mention userid=1]name[/mention].
     *
     * @param   string  $text  The text of a message.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function getMentionedUserIds(string $text): array
    {
        if (!preg_match_all('/\[mention userid=(\d+)\]/i', $text, $matches)) {
            return [];
        }

        return array_values(array_unique(array_map(intval(...), $matches[1])));
    }

    /**
     * The text whose mentions tell the mentioned users (e-mail, inbox, popup): without the quotes (withoutQuotes()), and without
     * the blocks which a reader may not see ([hide], [confidential], [private]) nor the code ([code] shows the mention as text).
     * A mention in a block of the moderators told the user that something about him was there, which he could not read.
     *
     * @param   string  $text  The text of a message.
     *
     * @since   Kunena 8.0
     */
    public static function mentionText(string $text): string
    {
        $text = self::withoutQuotes($text);

        foreach (['hide', 'confidential', 'private', 'code'] as $tag) {
            $text = KunenaParser::removeClosedBlocks($text, '/^\[(?:(' . $tag . ')[= \]]|\/(' . $tag . ')\])/i');
        }

        return $text;
    }

    /**
     * A text without its [quote] blocks (also the nested ones): what the author wrote himself.
     *
     * @param   string  $text  The text of a message.
     *
     * @since   Kunena 8.0
     */
    public static function withoutQuotes(string $text): string
    {
        return KunenaParser::removeClosedBlocks($text, '/^\[(?:(quote)[= \]]|\/(quote)\])/i');
    }

    /**
     * The users who get no notification of a message: the current user and the author of the message.
     *
     * @param   int  $currentUserId  The id of the current user (the poster or the approving moderator).
     * @param   int  $authorId       The id of the author of the message.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function notificationExcludeList(int $currentUserId, int $authorId): array
    {
        return array_values(array_unique(array_filter([$currentUserId, $authorId], static fn (int $id): bool => $id > 0)));
    }

    /**
     * The language key of the heading of a notification e-mail for a subscriber, or for the author of an approved message.
     *
     * @param   bool  $isReply         The message is a reply (not the first message of a topic).
     * @param   bool  $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @since   Kunena 8.0
     */
    public static function subscriptionHeadingKey(bool $isReply, bool $approvedAuthor): string
    {
        if ($approvedAuthor) {
            return 'COM_KUNENA_POST_EMAIL_NOTIFICATION_APPROVED_MESSAGE';
        }

        return $isReply ? 'COM_KUNENA_POST_EMAIL_NOTIFICATION1' : 'COM_KUNENA_POST_EMAIL_NOTIFICATION1_CAT';
    }

    /**
     * Whether the author of an approved message gets the e-mail which tells him that his message was approved.
     *
     * @param   int     $authorId       The id of the author (0 for a guest).
     * @param   int     $approverId     The id of the moderator who approves the message.
     * @param   bool    $authorExists   The user of the author exists.
     * @param   bool    $authorBlocked  The user of the author is blocked.
     * @param   string  $authorEmail    The address of the author.
     * @param   bool    $authorMayRead  The author may read the message.
     *
     * @since   Kunena 8.0
     */
    public static function authorGetsApprovalEmail(int $authorId, int $approverId, bool $authorExists, bool $authorBlocked, string $authorEmail, bool $authorMayRead): bool
    {
        return $authorId > 0
            && $authorExists
            && !$authorBlocked
            && MailHelper::isEmailAddress($authorEmail)
            && $authorId !== $approverId
            && $authorMayRead;
    }

    /**
     * Add the author of an approved message to the recipients of the notification, once, flagged as the approved author.
     *
     * @param   array   $emailToList  The recipients.
     * @param   object  $author       The author (userid and email).
     *
     * @since   Kunena 8.0
     */
    public static function addApprovedAuthor(array $emailToList, object $author): array
    {
        $authorId = (int) $author->userid;

        $emailToList = array_values(array_filter($emailToList, static fn ($emailTo): bool => (int) ($emailTo->id ?? 0) !== $authorId));

        $emailToList[] = (object) [
            'id'             => $authorId,
            'email'          => (string) $author->email,
            'subscription'   => 0,
            'moderator'      => 0,
            'admin'          => 0,
            'approvedAuthor' => 1,
        ];

        return $emailToList;
    }

    /**
     * The address part of the Message-ID of the e-mails of the forum: the domain of the site.
     *
     * @since   Kunena 8.0
     */
    protected function getMessageIdDomain(): string
    {
        $host = (string) parse_url(Uri::root(), PHP_URL_HOST);
        $host = strtolower(preg_replace('/[^a-z0-9.-]/i', '', $host));

        // The Message-ID needs a domain with a dot.
        return $host !== '' && str_contains($host, '.') ? $host : ($host ?: 'localhost') . '.localdomain';
    }

    /**
     * Get the substring
     *
     * @param   string   $string  string
     * @param   integer  $start   start
     * @param   integer  $length  length
     *
     * @since   Kunena 5.0.2
     */
    public function getsubstr(string $string, int $start, int $length): string
    {
        $mbString = \extension_loaded('mbstring');

        if ($mbString) {
            return mb_substr($string, $start, $length);
        }

        $title2 = substr($string, $start, $length);

        return preg_replace(
            '/[\x00-\x08\x10\x0B\x0C\x0E-\x19\x7F]' .
                '|[\x00-\x7F][\x80-\xBF]+' .
                '|([\xC0\xC1]|[\xF0-\xFF])[\x80-\xBF]*' .
                '|[\xC2-\xDF]((?![\x80-\xBF])|[\x80-\xBF]{2,})' .
                '|[\xE0-\xEF](([\x80-\xBF](?![\x80-\xBF]))|(?![\x80-\xBF]{2})|[\x80-\xBF]{3,})/S',
            '',
            $title2,
        );
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function notificationCloseConnection(): void
    {
        $app = Factory::getApplication();
        $app->setHeader('Connection', 'close');
    }

    /**
     * Mark a published message as told to its subscribers (the column notified), once.
     *
     * @since   Kunena 8.0
     */
    protected function markNotified(): void
    {
        if ((int) $this->hold !== KunenaForum::PUBLISHED || !empty($this->notified) || !$this->id) {
            return;
        }

        try {
            $this->_db->setQuery(
                $this->_db->createQuery()
                    ->update($this->_db->quoteName('#__kunena_messages'))
                    ->set($this->_db->quoteName('notified') . ' = 1')
                    ->where($this->_db->quoteName('id') . ' = ' . (int) $this->id),
            )->execute();

            $this->notified = 1;
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }
    }

    /**
     * Choose how to handle the notification : store in queue for later in task plugin or send it now
     *
     * @param   null|string  $url       url
     * @param   boolean      $approved  false
     * @param   boolean      $type  Default on false mean to store the notification in queue (in database)
     *
     * @return  boolean|false
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public function processNotification($url = null, $approved = false, $type = false)
    {
        $this->_approved = $approved;

        // A published message: its subscribers are told now, once (see TopicController::approve()).
        $this->markNotified();

        // Gather data to be able to the handle to send the notification
        [$emailToList, $once, $sentusers] = $this->gatherNotificationData();

        self::$toldUsers[(int) $this->id] = array_map(intval(...), array_column((array) $emailToList, 'id'));

        // An inbox stores the notification for the users, and tells which of them do not want the e-mail as well.
        if (!empty($emailToList)) {
            $inboxUsers = [];

            foreach ($emailToList as $emailTo) {
                if (!empty($emailTo->id)) {
                    $inboxUsers[(int) $emailTo->id] = !empty($emailTo->follower) ? 'follow' : ($emailTo->subscription ? 'subscription' : 'moderation');
                }
            }

            foreach (array_unique($inboxUsers) as $inboxType) {
                $noMail = KunenaPrivate::getInstance()->notify($this, $inboxType, array_keys(array_filter($inboxUsers, static fn (string $type): bool => $type === $inboxType)));

                if ($noMail !== []) {
                    $emailToList = array_values(array_filter($emailToList, static fn ($emailTo): bool => !\in_array((int) ($emailTo->id ?? 0), $noMail, true)));
                }
            }
        }

        // Who gets no system e-mails was told in the inbox only: the e-mail of a later post is not his either, his subscription is not marked.
        if (!empty($emailToList)) {
            $all         = array_map(intval(...), array_column($emailToList, 'id'));
            $emailToList = KunenaEmail::withSystemEmails($emailToList);
            $sentusers   = array_values(array_diff((array) $sentusers, array_diff($all, array_map(intval(...), array_column($emailToList, 'id')))));
        }

        // No need to go further if mail settings are not configured
        $joomlaConfig = Factory::getApplication()->getConfig();

        if (!$joomlaConfig->get('mailonline') || !$this->_config->sendEmails) {
            return false;
        }

        // The author of an approved message gets one e-mail which tells him that a moderator approved it.
        if ($approved) {
            $author = KunenaUserHelper::get($this->userid);

            // "Treat as System Email", as for the e-mails of the subscriptions and of the mentions.
            $wantsEmail = empty($this->_config->useSystemEmails) || Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $this->userid)->sendEmail;

            if ($wantsEmail && self::authorGetsApprovalEmail((int) $this->userid, (int) KunenaUserHelper::getMyself()->userid, $author->exists(), $author->isBlocked(), (string) $author->email, $this->isAuthorised('read', $author))) {
                $emailToList = self::addApprovedAuthor($emailToList, $author);
            }
        }

        // The subscribers who chose a daily or weekly digest: the post is collected for their digest, they get no e-mail now.
        // Only when a task of the scheduler sends the digests: without that task they would get no e-mail at all.
        if (!empty($emailToList) && (int) ($this->_config->digestEmails ?? 1) && KunenaDigest::isAvailable()) {
            [$emailToList, $digestUsers] = KunenaDigest::split($emailToList, KunenaDigest::frequencies(array_column($emailToList, 'id')));

            if ($digestUsers) {
                // "E-mail First Update" is about the e-mails: a digest has all the new posts. It had only the first one when another
                // subscriber got an e-mail of it (all of them when nobody did).
                $sentusers = array_values(array_diff(array_map(intval(...), (array) $sentusers), $digestUsers));

                try {
                    KunenaDigest::collect((int) $this->id, $digestUsers, (int) $this->time);
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                }
            }
        }

        // Nobody to notify: do not queue or send an empty notification
        if (empty($emailToList)) {
            return false;
        }

        if (!$url) {
            // The address itself, not escaped for HTML: the mail escapes it where it is HTML. On a site without SEF addresses
            // the link of the mail of an approved post had "&amp;" between its values, and led nowhere.
            $url = KunenaRoute::siteHost() . $this->getPermaUrl(null, false);
        }

        $topic = $this->getTopic();

        $subject     = $this->subject ?: $topic->subject;

        if ($type) {
            // Send the notification now
            $sent = $this->sendNotificationNow($emailToList, $subject, $url, $once, $sentusers);

            if ($sent && $once && $sentusers) {
                $this->markFirstPostSent($sentusers);
            }

            return $sent;
        }

        // Store the notification in queue
        $columns = ['subject', 'messageId', 'url', 'emailListJson', 'categoryName', 'once', 'sentusers'];

        // The title is a TINYTEXT column (255 bytes): an edited message has its title as it was typed, longer than it is saved.
        /** @var list<int|string> $values */
        $values = [$this->_db->quote(mb_strcut((string) $subject, 0, 255, 'UTF-8')), $this->id, $this->_db->quote($url), $this->_db->quote(json_encode($emailToList)), $this->_db->quote($this->getCategory()->name), (int) $once, $this->_db->quote(json_encode($sentusers))];

        $query     = $this->_db->createQuery()
            ->insert($this->_db->quoteName('#__kunena_notifications_mailsqueue'))
            ->columns($this->_db->quoteName($columns))
            ->values(implode(',', $values));

        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return true;
        }

        // The topic subscribers of the first new post are told by this e-mail: marked now, not when the task sends it, or each reply
        // before the task ran was queued for them again (one e-mail for each, every one saying that no more would follow).
        if ($once && $sentusers) {
            $this->markFirstPostSent($sentusers);
        }

        return true;
    }

    /**
     * The mentions of an approved message. A message which was published before (notified: an edit sent it back to review) had its
     * mentions mailed then: only the users which the edit added are told, from the version before the edit (none when the history
     * is off). Every mentioned user got the e-mail again at each approval.
     *
     * @param   bool    $publishedBefore  The message was notified before this approval (read before the approval marks it).
     * @param   string  $url              The address of the message in the e-mail (see sendMentionNotifications()).
     *
     * @return  int  The number of e-mails which were sent.
     *
     * @since   Kunena 8.0
     */
    public function sendApprovalMentionNotifications(bool $publishedBefore, string $url = ''): int
    {
        $old = '';

        if ($publishedBefore) {
            $versions = KunenaMessageHistory::getVersions((int) $this->id);
            $old      = $versions !== [] ? (string) end($versions)->message : (string) $this->message;
        }

        // As a new message only at its first approval: nobody gets the e-mail of a message which was published before, so a subscriber whom
        // the edit mentions was left out for an e-mail which did not come.
        return $this->sendMentionNotifications($old, !$publishedBefore, $url);
    }

    /**
     * Send an e-mail to the users who are mentioned in the message: the ones who are not mentioned in the old text (an edit
     * does not send the e-mail again), are not the author, may read the message and want the e-mail.
     *
     * @param   string  $oldText  The text of the message before an edit (empty for a new message).
     * @param   bool    $isNew    Is it a new message: the users who get the notification of the message anyway do not get a second e-mail.
     * @param   string  $url      The address of the message in the e-mail (empty: its address on the site, with the router of the
     *                            application; the REST API gives the address on the site).
     *
     * @return  int  The number of e-mails which were sent.
     *
     * @since   Kunena 8.0
     */
    public function sendMentionNotifications(string $oldText = '', bool $isNew = true, string $url = ''): int
    {
        if ($this->hold != 0) {
            return 0;
        }

        // A mention inside a quote is the mention of the quoted post: each reply which quoted that post told the user again.
        $userids = array_diff(self::getMentionedUserIds(self::mentionText((string) $this->message)), self::getMentionedUserIds(self::mentionText($oldText)));
        $userids = \array_slice($userids, 0, 10);

        if ($userids === []) {
            return 0;
        }

        // The author of an anonymous post is known in the request of the post (makeAnonymous()): the users who ignore him and he
        // himself are left out as for his other posts (the ignore list of nobody was read). The notifications do not name him.
        $author = $this->_anonymousAuthor ?: (int) $this->userid;

        // Nor those who blocked him in the inbox: it looks for the block of the author of the post, who is nobody in an anonymous one, and the
        // blocked member still reached them that way.
        $private = KunenaPrivate::getInstance();
        $userids = array_filter($userids, static fn (int $userid): bool => !$private->isBlocked($userid, $author));

        if ($userids === []) {
            return 0;
        }

        $emailToList = [];

        // The users who get the e-mail of the new message (subscribers, moderators) do not need a second one.
        $skip = [(int) $this->userid => true, $author => true];

        foreach (KunenaUserIgnore::getIgnoredBy($author) as $ignoring) {
            $skip[(int) $ignoring] = true;
        }

        if ($isNew) {
            [$emailToList] = $this->gatherNotificationData();

            foreach ((array) $emailToList as $emailTo) {
                if (!empty($emailTo->id)) {
                    $skip[(int) $emailTo->id] = true;
                }
            }

            // Those who were told a moment ago: a subscriber who gets the first new post only is no longer on the list, and got a second
            // e-mail about the same post when it mentioned him.
            $skip += array_fill_keys(self::$toldUsers[(int) $this->id] ?? [], true);
            unset(self::$toldUsers[(int) $this->id]);
        }

        // The subscribers with a daily or weekly digest get no e-mail now: they were left out, and read a week later that they were
        // mentioned. They are told in the inbox already.
        $digest = [];

        if ($isNew && $emailToList && (int) ($this->_config->digestEmails ?? 1) && KunenaDigest::isAvailable()) {
            $digest = KunenaDigest::split($emailToList, KunenaDigest::frequencies(array_column($emailToList, 'id')))[1];
            $digest = array_diff($digest, [(int) $this->userid, $author], KunenaUserIgnore::getIgnoredBy($author));
        }

        // The users who are mentioned and may read the message.
        $recipients = [];

        foreach ($userids as $userid) {
            $recipient = KunenaUserHelper::get($userid);

            if (!isset($skip[$userid]) && $recipient->exists() && !$recipient->blocked && !$recipient->isBanned() && $this->isAuthorised('read', $recipient)) {
                $recipients[] = (int) $userid;
            }
        }

        // An inbox stores the notification for them, and tells which of them do not want the e-mail as well.
        // The subscribers with a digest are asked too: one who wants no e-mail, or blocked the author, got the e-mail of the mention.
        $told   = array_values(array_unique([...$recipients, ...array_intersect(array_map(intval(...), $userids), $digest)]));
        $noMail = $told !== [] ? KunenaPrivate::getInstance()->notify($this, 'mention', $told) : [];

        if (empty($this->_config->mentionEmail) || !$this->_config->sendEmails || !Factory::getApplication()->getConfig()->get('mailonline')) {
            return 0;
        }

        $topic      = $this->getTopic();
        $authorName = $this->getAuthor()->getName($this->name, false);
        $url        = $url !== '' ? $url : KunenaRoute::siteHost() . $this->getPermaUrl(null, false);
        $url        = KunenaEmail::utm($url);
        $sender     = !empty($this->_config->emailSenderName) ? MailHelper::cleanAddress($this->_config->emailSenderName) : MailHelper::cleanAddress($this->_config->boardTitle);
        $sent       = 0;

        KunenaFactory::loadLanguage('com_kunena', 'site');

        foreach ($userids as $userid) {
            if ((isset($skip[$userid]) && !\in_array((int) $userid, $digest, true)) || \in_array((int) $userid, $noMail, true)) {
                continue;
            }

            $recipient = KunenaUserHelper::get($userid);

            // A user who is blocked, has no valid address, may not read the message or has switched the e-mail off gets none.
            if (
                !$recipient->exists() || $recipient->blocked || $recipient->isBanned() || !MailHelper::isEmailAddress((string) $recipient->email)
                || KunenaUserHelper::getJoomlaParam($userid, 'kunena_mention_email', 1) == 0
                || !$this->isAuthorised('read', $recipient)
            ) {
                continue;
            }

            // "Treat as System Email": only the users who receive the system e-mails of Joomla, as for the e-mails of the subscriptions.
            if (!empty($this->_config->useSystemEmails) && !Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $userid)->sendEmail) {
                continue;
            }

            // The e-mail is in the language of the user who gets it (as the e-mails of the subscriptions), not in that of the poster.
            $language        = Factory::getApplication()->getLanguage();
            $currentLanguage = $language->getTag();
            $mailLanguage    = KunenaUserHelper::getMailLanguage($recipient);

            if ($mailLanguage !== '' && $mailLanguage !== $currentLanguage) {
                KunenaFactory::loadLanguageMail('com_kunena', 'site', $mailLanguage);
            }

            try {
                $subject = MailHelper::cleanSubject(Text::sprintf('COM_KUNENA_MENTION_EMAIL_SUBJECT', $authorName, $topic->subject));
                $body    = '<p>' . Text::sprintf('COM_KUNENA_MENTION_EMAIL_BODY', htmlspecialchars($authorName, ENT_QUOTES, 'UTF-8'), htmlspecialchars($topic->subject, ENT_QUOTES, 'UTF-8')) . '</p>'
                    . '<p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . Text::_('COM_KUNENA_MENTION_EMAIL_LINK') . '</a></p>';
                $text    = Text::sprintf('COM_KUNENA_MENTION_EMAIL_BODY', $authorName, $topic->subject) . "\n\n" . Text::_('COM_KUNENA_MENTION_EMAIL_LINK') . ":\n" . $url;

                $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                $mail->setSubject($subject);
                $mail->setSender([$this->_config->email, $sender]);

                if (KunenaMailTemplate::isUsed('com_kunena.mention')) {
                    // The mail template of Joomla (Users, Mail Templates).
                    $values = [
                        'sitename' => Factory::getApplication()->get('sitename'),
                        'author'   => $authorName,
                        'topic'    => $topic->subject,
                        'url'      => $url,
                    ];

                    if (KunenaMailTemplate::send('com_kunena.mention', $mailLanguage, $mail, $values, [], ['sitename', 'author', 'topic', 'url'], (string) $recipient->email)) {
                        $sent++;
                    }

                    continue;
                }

                KunenaEmail::setBody($mail, $body, $text);

                if (KunenaEmail::send($mail, [$recipient->email])) {
                    $sent++;
                }
            } catch (Exception) {
                // A mention e-mail which fails must not stop the post.
            } finally {
                if ($mailLanguage !== '' && $mailLanguage !== $currentLanguage) {
                    KunenaFactory::loadLanguageMail('com_kunena', 'site', $currentLanguage);
                }
            }
        }

        return $sent;
    }

    /**
     * May a user of the list of a notification or of a digest, which was made when the message was posted, still get its e-mail? A message which was
     * deleted or moved to a category which the user may not read in the meantime is not for him any more (the e-mail gives its text).
     * Nor for an account which was deleted or blocked since (the privacy tools of Joomla block it and replace its address): the
     * address of the queue is the one he had, and he got the e-mail there.
     *
     * @param   KunenaUser  $user       The user of the list.
     * @param   bool        $moderates  He is on the list as a moderator or an administrator.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function mayGetNotification(KunenaUser $user, bool $moderates): bool
    {
        // An account without a profile of the forum (he never opened it) does not "exist" for Kunena, but it has a user name.
        $hasProfile = $user->exists();

        // Nor who was banned after the post was written: a new post is not mailed to him either (KunenaAccess::loadSubscribers()).
        if ((!$hasProfile && (string) $user->username === '') || $user->blocked || $user->isBanned()) {
            return false;
        }

        // The whole topic may wait for approval again, or be deleted, after the message was posted.
        $hold = max((int) $this->hold, (int) $this->getTopic()->hold);

        // A deleted message (or a message of a deleted topic) is for nobody: the rights of the category let the administrators (or the
        // moderators who see the deleted posts) read it, and each of them on the list got the whole text of the deleted post.
        if ($hold > 1) {
            return false;
        }

        // Without a profile nobody is a moderator for Kunena: a message which waits for approval is refused to him below.
        if (($hasProfile || !$hold) && KunenaAccess::getInstance()->hasAccessType((string) $this->getCategory()->accesstype)) {
            return $this->isAuthorised('read', $user);
        }

        // Nobody knows the rights of the category here (the integration which gives them is not there, or not on the console): the
        // list counts. A message which waits for approval goes to the moderators only.
        return !$hold || ($hasProfile ? $user->isModerator($this->getCategory()) : $moderates);
    }

    /**
     * Send the notification mail
     *
     * @param   array    $emailToList  Contains a list of users to whom the notification will be sent
     * @param   string   $subject  The subject of the notification mail
     * @param   string   $url  The url of the message of the notification mail
     * @param   boolean  $once
     * @param   array    $sentusers
     * @param   callable|null  $onRecipientSent  Callback for each successfully sent recipient
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public function sendNotificationNow($emailToList, $subject, $url, $once, $sentusers, ?callable $onRecipientSent = null): bool
    {
        $mailnamesender = !empty($this->_config->emailSenderName) ? MailHelper::cleanAddress($this->_config->emailSenderName) : MailHelper::cleanAddress($this->_config->boardTitle);

        $app             = Factory::getApplication();
        $lang            = $app->getLanguage();
        $currentLanguage = $lang->getTag();

        KunenaFactory::loadLanguage('com_kunena', 'site');
        KunenaFactory::loadLanguage('com_kunena.libraries', 'admin');

        // The title of now: a moderator can have cleaned it since the message was queued.
        $subject = (string) $this->subject ?: ((string) $this->getTopic()->subject ?: $subject);

        // Send one email per recipient, in their own language.
        $success = true;
        $untold  = [];

        foreach ($emailToList as $recipientIndex => $emailTo) {
            // The address of now: the queue can wait for days, and an e-mail to the old address of a member failed again and again.
            if (!empty($emailTo->id)) {
                $emailTo->email = (string) KunenaUserHelper::get((int) $emailTo->id)->email ?: $emailTo->email;
            }

            if (!$emailTo->email || !MailHelper::isEmailAddress($emailTo->email)) {
                continue;
            }

            // The queue is sent later than the message was posted: who may not get it any more is taken off the list.
            // So is a follower of an author who made the post anonymous meanwhile: the e-mail about a member whom he follows told who wrote it.
            if (
                !empty($emailTo->id)
                && ((!empty($emailTo->follower) && !(int) $this->userid)
                    || !$this->mayGetNotification(KunenaUserHelper::get((int) $emailTo->id), !empty($emailTo->moderator) || !empty($emailTo->admin)))
            ) {
                // The approval does not tell them again: they stay on the list until then. They were taken off it, and nobody told them of a post
                // whose author corrected it (or which was reported) before the task ran.
                if ($this->waitsAgain() && (empty($emailTo->follower) || (int) $this->userid)) {
                    $success = false;

                    continue;
                }

                if ($onRecipientSent !== null) {
                    $onRecipientSent($recipientIndex);
                }

                $untold[] = (int) $emailTo->id;

                continue;
            }

            // Determine subscription type (1 = subscriber, 0 = moderator/admin).
            $subscriptionType = $emailTo->subscription ? 1 : 0;

            // "No more e-mail until you read the topic" is for the topic subscribers: the moderators get every post.
            $firstOnly = $once && $subscriptionType && empty($emailTo->categorySubscriber);

            // Load the recipient's language if it differs from the current one.
            $recipientLanguage = null;

            if (!empty($emailTo->id)) {
                $recipientLanguage = KunenaUserHelper::getMailLanguage(KunenaUserHelper::get((int) $emailTo->id)) ?: null;
            }

            $languageChanged = $recipientLanguage && $recipientLanguage !== $currentLanguage;

            KunenaFactory::loadLanguageMail(
                'com_kunena',
                'site',
                $recipientLanguage,
            );

            KunenaFactory::loadLanguageMail(
                'com_kunena.libraries',
                'admin',
                $recipientLanguage,
            );

            KunenaCategoryTranslation::show($this->getCategory(), $recipientLanguage ?: $currentLanguage);

            try {
                $mailSubject = MailHelper::cleanSubject($subject . " (" . $this->getCategory()->name . ")");

                $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                $mail->setSubject($mailSubject);
                $mail->setSender([$this->_config->email, $mailnamesender]);

                if (!$this->deliverNotification($mail, $subscriptionType, $mailSubject, $url, $firstOnly, (int) ($emailTo->id ?? 0), !empty($emailTo->follower), (string) $emailTo->email, (string) $recipientLanguage, !empty($emailTo->approvedAuthor))) {
                    $success = false;
                } elseif ($onRecipientSent !== null) {
                    $onRecipientSent($recipientIndex);
                }
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            } finally {
                // Restore original language regardless of success or failure: from the folders which the switch loaded (the files
                // of Kunena are not in the language folder of the site, so the load found nothing, the strings stayed in the
                // language of the last recipient, and a mention mail sent after them or the next page was in it), both files.
                if ($languageChanged) {
                    KunenaFactory::loadLanguageMail('com_kunena', 'site', $currentLanguage);
                    KunenaFactory::loadLanguageMail('com_kunena.libraries', 'admin', $currentLanguage);
                }

                // And the category as the page shows it.
                KunenaCategoryTranslation::show($this->getCategory(), $currentLanguage);
            }
        }

        // Who was marked as told when this e-mail was queued and does not get it (the post was deleted or waits for approval again) is told of the
        // next post: he got no e-mail any more until he opened the topic by himself.
        $untold = $once ? array_intersect($untold, array_map(intval(...), (array) $sentusers)) : [];

        if ($untold !== []) {
            $this->markFirstPostSent($untold, false);
        }

        // The subscriptions are marked by processNotification(), not here: when the task sends the queue, a subscriber may have read the
        // topic since the post. He was marked again, and got no e-mail of the next replies.
        return $success;
    }

    /**
     * Does a message whose subscribers were told (or are on the list of the queue) wait for approval again, or its topic?
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function waitsAgain(): bool
    {
        return !empty($this->notified) && max((int) $this->hold, (int) $this->getTopic()->hold) === KunenaForum::UNAPPROVED;
    }

    /**
     * The topic subscribers who get the first new post only are marked as told: no e-mail until they read the topic again.
     *
     * @param   array  $sentusers  The ids of the users.
     * @param   bool   $sent       False to take the mark away again.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function markFirstPostSent(array $sentusers, bool $sent = true): void
    {
        $sentusers = implode(',', array_map(intval(...), $sentusers));
        $query     = $this->_db->createQuery()
            ->update('#__kunena_user_topics')
            ->set('subscribed=' . ($sent ? 2 : 1))
            ->where('topic_id=' . (int) $this->thread)
            ->where("user_id IN ({$sentusers})")
            ->where('subscribed=' . ($sent ? 1 : 2));

        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }
    }
}
