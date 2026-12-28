<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Topic\Item;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Event\KunenaPrepareEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageBookmarks;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageFinder;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHistory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageReactions;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\KunenaPrivate\Message\KunenaPrivateMessageFinder;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\Seo\KunenaStructuredData;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Layout\Widget\WidgetModule;
use RuntimeException;

/**
 * Class ComponentTopicControllerItemDisplay
 *
 * @since   Kunena 4.0
 */
class TopicItemDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * @var     KunenaCategory
     * @since   Kunena 6.0
     */
    public mixed $category = null;

    /**
     * @var     KunenaTopic
     * @since   Kunena 6.0
     */
    public mixed $topic = null;

    /**
     * @var     KunenaPagination
     * @since   Kunena 6.0
     */
    public mixed $pagination = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $headerText = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Topic/Item';

    public mixed $allowed = null;

    public mixed $cache = null;

    public mixed $catParams = null;

    public mixed $categorylist = null;

    public $message;

    public mixed $messages = null;

    /**
     * The first message of the topic when it is shown on top of a page which does not have it (the template option
     * "Show the first post on every page"), else null.
     *
     * @var     KunenaMessage|null
     * @since   Kunena 8.0
     */
    public mixed $stickyFirst = null;

    public mixed $threaded = null;

    public mixed $userTopic = null;

    public mixed $quickReply = null;

    public mixed $image = null;

    public mixed $params = null;

    public mixed $pmHasBody = null;

    /**
     * Prepare topic display.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $catid  = $this->input->getInt('catid');
        $id     = $this->input->getInt('id');
        $mesid  = $this->input->getInt('mesid');
        $start  = $this->input->getInt('limitstart', 0);
        $limit  = $this->input->getInt('limit', 0);
        $Itemid = $this->input->getInt('Itemid');
        $format = $this->input->getInt('format');

        if (!$Itemid && $format != 'feed' && $this->config->sefRedirect) {
            try {
                $itemid = KunenaRoute::fixMissingItemID();

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'topic',
                    'catid'  => $catid,
                    'id'     => $id,
                    'Itemid' => $itemid,
                ];

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage());
            }
        }

        if ($limit < 1 || $limit > 100) {
            $limit = $this->config->messagesPerPage;
        }

        // A topic of another forum of the site goes to that forum.
        KunenaCategoryHelper::redirectToForum((int) $catid, 'index.php?option=com_kunena&view=topic&catid=' . (int) $catid . '&id=' . (int) $id . ($mesid ? '&mesid=' . $mesid : ''));

        $this->me = KunenaUserHelper::getMyself();

        $this->allowed = md5(serialize(KunenaAccess::getInstance()->getAllowedCategories()));
        $options       = ['defaultgroup' => 'com_kunena'];
        $this->cache   = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', $options);

        /*
        if ($cache->start("{$this->ktemplate->name}.common.jump.{$allowed}", 'com_kunena.template'))
         {
         return;
         }*/

        // The forum jump: the sections and the categories which the user may read, loaded when it is used (Kunenaforum::jumplist()).
        // Nothing is chosen ("Forum top" shows): the first category of the forum was chosen, so "Go" jumped there.
        $this->catParams    = ['sections' => 1, 'catid' => 0, 'preselect' => false];
        $this->categorylist = HTMLHelper::_(
            'kunenaforum.jumplist',
            0,
            'class="form-select" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_FORUM_TOP') . '" size="1" aria-label="' . Text::_('COM_KUNENA_CATEGORY') . '"'
        );

        // Load topic and message.
        if ($mesid) {
            // If message was set, use it to find the current topic.
            $this->message = KunenaMessageHelper::get($mesid);
            $this->topic   = $this->message->getTopic();
        } else {
            // Note that redirect loops throw RuntimeException because we added \Kunena\Forum\Libraries\Forum\Topic\Topic::getTopic() call!
            $this->topic   = KunenaTopicHelper::get($id)->getTopic();

            // The first and the last post are both needed: load them with one query.
            KunenaMessageHelper::getMessages([$this->topic->first_post_id, $this->topic->last_post_id]);
            $this->message = KunenaMessageHelper::get($this->topic->first_post_id);
        }

        // Load also category (prefer the URI variable if available). A category of the address which the user may not read, or
        // which is gone (an old link to a topic which was moved since: a bookmark, an e-mail), leads to the topic in its own
        // category: the page was an error (404 or 403) for a topic which the user may read.
        $oldCategory = false;

        if ($catid && $catid != $this->topic->category_id) {
            $this->category = KunenaCategoryHelper::get($catid);

            if (!$this->category->isAuthorised('read')) {
                $this->category = $this->topic->getCategory();
                $oldCategory    = true;
            }
        } else {
            $this->category = $this->topic->getCategory();
        }

        // Access check.
        $this->message->tryAuthorise();

        // Check if we need to redirect (category or topic mismatch, or resolve permanent URL).
        if ($this->primary) {
            $channels = $this->category->getChannels();

            // Also when the topic of the address is not the topic of the message (the message was split into another topic since):
            // the other topic was shown under the address of the old one, and the links of its pages went to the old topic.
            // And a link of a message without its topic (mesid only): the page was shown under that address, and the links of its
            // pages had no topic (they gave a 404).
            if (
                $oldCategory
                || ($mesid && !$id)
                || $this->message->thread != $this->topic->id
                || ($mesid && $id && $id != $this->topic->id)
                || ($this->topic->category_id != $this->category->id && !isset($channels[$this->topic->category_id]))
            ) {
                $this->app->redirect($this->message->getUrl(null, false));
            }
        }

        // Load messages from the current page and set the pagination.
        // The states which the user may see in the category of the topic: the category of the address may be one which shows
        // the topic as a channel, and its moderator got the unapproved replies in the count (pages without messages).
        $topicCategory = $this->topic->getCategory();
        $hold          = KunenaAccess::getInstance()->getAllowedHold($this->me, $topicCategory->id, false);
        $finder        = new KunenaMessageFinder();
        $finder->where('thread', '=', $this->topic->id);

        // A user sees his own messages which wait for approval, as the rights of a message allow (a reply held for review, a scheduled
        // reply with its notice): only the author of a topic which waits for approval saw them, the author of a reply in a published
        // topic was sent to the topic and did not find his reply, nor its button to edit it.
        if ($this->me->exists() && (int) $this->me->userid > 0 && !$this->me->isModerator($topicCategory)) {
            $finder->filterByHoldOrOwnUnapproved($hold, $this->me);
        } else {
            $finder->filterByHold($hold);
        }

        // The page of the message starts at its page: the place of the message was the start, so a page began with it (posts 13 to
        // 22 of a page of 10), the posts before it on its page were seen nowhere, and the pagination called it another page.
        if ($mesid) {
            $start = $limit > 0 ? intdiv($this->topic->getPostLocation($mesid), $limit) * $limit : 0;
        }
        $this->pagination = new KunenaPagination($finder->count(), $start, $limit);
        $this->pagination->setUri($this->getPaginationUri());

        // The messages of the same second in the order of their ids: without it the database chose their order for each page, and
        // at the end of a page one of them was shown twice and the other on no page.
        $direction      = $this->me->getMessageOrdering() == 'asc' ? 1 : -1;
        $this->messages = $finder
            ->order('time', $direction)
            ->order('id', $direction)
            ->start($this->pagination->limitstart)
            ->limit($this->pagination->limit)
            ->find();

        // The links of the messages and the number of replies need the position of these messages: load them together.
        KunenaMessageHelper::getMessages([$this->topic->last_post_id]);
        KunenaMessageHelper::loadLocation(array_merge(array_keys($this->messages), [(int) $this->topic->last_post_id]));

        // The bans of the authors, for the button "ban" of each message (MessageItemActionsDisplay): in one query, not one for each.
        if (!empty($this->config->quickBan) && $this->me->exists() && $this->me->isModerator($this->category)) {
            KunenaBan::loadByUserids(array_map(static fn ($message) => (int) $message->userid, $this->messages));
        }

        $this->prepareMessages($mesid);
        $doc = $this->app->getDocument();

        // The messages which the page shows, with the first post which stays at the top of every page (stickyFirst): it lost its private part
        // on the second page.
        $shown = $this->messages + ($this->stickyFirst ? [(int) $this->stickyFirst->id => $this->stickyFirst] : []);

        if ($this->me->exists()) {
            $pmFinder = new KunenaPrivateMessageFinder();
            $pmFinder->filterByMessageIds(array_keys($shown))->order('id');

            // The moderators of the category of the topic: the category of the address can be one of which it is a channel.
            if (!$this->me->isModerator($this->topic->getCategory())) {
                $pmFinder->filterByUser($this->me);
            }

            $pms = $pmFinder->find();

            foreach ($pms as $pm) {
                $registry = new Registry($pm->params);
                $posts    = $registry->get('receivers.posts');

                foreach ((array) $posts as $post) {
                    // The private message may be attached to a post on another page.
                    if (!isset($shown[$post])) {
                        continue;
                    }

                    if (!isset($shown[$post]->pm)) {
                        $shown[$post]->pm = [];
                    }

                    $shown[$post]->pm[$pm->id] = $pm;
                }
            }
        }

        if ($this->topic->unread) {
            $doc->setMetaData('robots', 'noindex, follow');
        }

        // Run events.
        $params = new Registry();
        $params->set('ksource', 'kunena');
        $params->set('kunena_view', 'topic');
        $params->set('kunena_layout', 'default');

        PluginHelper::importPlugin('kunena');
        // The Joomla content plugins of the target topic_top (the system plugin of Kunena) run on the modules at the top of the topic (kunena_topictitle).
        WidgetModule::prepareWith('kunena_topictitle', 'topic_top');
        WidgetModule::prepareWith('kunena_poll', 'topic_poll');

        // Between the messages: kunena_msg_<n> (and kunena_msg_row_<n> of the layout sets of Agora).
        WidgetModule::prepareWith('kunena_msg_*', 'topic_messages');

        // In the profile of the author of a message: kunena_topicprofile(more), kunena_profile_default(_<rank or user>),
        // kunena_profile_horizontal(_<rank or user>).
        WidgetModule::prepareWith('kunena_topicprofile', 'topic_profiles');
        WidgetModule::prepareWith('kunena_topicprofilemore', 'topic_profiles');
        WidgetModule::prepareWith('kunena_profile_*', 'topic_profiles');
        $prepareEvent = new KunenaPrepareEvent('onKunenaPrepare', [
            'context' => 'kunena.topic',
            'subject' => $this->topic,
            'params'  => $params,
            'page'    => 0,
        ]);
        $this->app->getDispatcher()->dispatch('onKunenaPrepare', $prepareEvent);
        foreach ($shown as $message) {
            $prepareEvent = new KunenaPrepareEvent('onKunenaPrepare', [
                'context' => 'kunena.messages',
                'subject' => $message,
                'params'  => $params,
                'page'    => 0,
            ]);
            $this->app->getDispatcher()->dispatch('onKunenaPrepare', $prepareEvent);
        }
        // Get user data, captcha & quick reply.
        $this->userTopic  = $this->topic->getUserTopic();
        $this->quickReply = $this->topic->isAuthorised('reply') && $this->me->exists() && $this->config->quickReply;

        // The subject as text: it is the description of the page when the first post has no text, which Joomla escapes.
        // displayField() escapes it already, and parseText() escaped it again ("Q&A" was "Q&amp;amp;A" in the description).
        $this->headerText = (string) $this->topic->subject;

        // The structured data is for the search engines, which read the forum as a guest: nothing of a topic which a guest may
        // not read (a category of some groups, a topic which waits for approval or was deleted).
        if ($this->isReadableByGuests()) {
            $this->setStructuredData($this->getStructuredData(KunenaMessageHelper::get($this->topic->first_post_id)));
        }
    }

    /**
     * The structured data (schema.org DiscussionForumPosting) of the topic, for the JSON-LD block in the head of the page: the
     * first message as the posting, the replies of this page as its comments (KunenaStructuredData::discussionForumPosting()).
     *
     * @param   KunenaMessage  $first  The first message of the topic.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getStructuredData(KunenaMessage $first): array
    {
        // The thank yous of the first message are loaded with the messages of the page which has it, or which shows it on top.
        $loaded = $this->messages[(int) $first->id] ?? ((int) ($this->stickyFirst->id ?? 0) === (int) $first->id ? $this->stickyFirst : null);
        $likes  = (bool) $this->config->showThankYou;

        // The image is an image of the message itself: Google takes no avatar nor default image for a post. A guest reads no reply
        // where the replies are hidden for guests (the teaser): the page shows a note in their place.
        return KunenaStructuredData::discussionForumPosting($this->topic, $first, $this->messages ?: [], [
            'image'       => $this->contentImage(),
            'hideReplies' => $this->topic->getCategory()->hidesRepliesForGuests(),
            'likes'       => $likes,
            'firstLikes'  => $likes && $loaded ? \count((array) $loaded->thankyou) : null,
        ]);
    }

    /**
     * Whether a guest may read the topic: the metadata of the page (the structured data, the description and the image of the
     * shares) is only given for what a guest may read.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function isReadableByGuests(): bool
    {
        return !$this->topic->hold && $this->topic->isAuthorised('read', KunenaUserHelper::get(0));
    }

    /**
     * An address with the scheme and the host of the site: the routes of Joomla are relative.
     *
     * @param   string  $url  An address, relative or absolute.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function absoluteUrl(string $url): string
    {
        return KunenaStructuredData::absoluteUrl($url);
    }

    /**
     * The image of the topic, for Open Graph and X: the image of its first message (contentImage()), else the avatar of its author
     * or the image of the forum.
     *
     * @return  string  An absolute address.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function topicImage(): string
    {
        return $this->contentImage() ?: (string) $this->docImage();
    }

    /**
     * The image of the first message of the topic, for Open Graph, X and the structured data: the first image attached to it which
     * everybody may see, else its first [img] outside its hidden parts (not when the images are hidden for guests), else ''.
     *
     * @return  string  An absolute address, or ''.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function contentImage(): string
    {
        // An image of a hidden part of the message is no image of the page: every visitor and the search engines read the head.
        $text    = (string) $this->topic->first_post_message;
        $message = KunenaParser::removeBlocks($text, ['confidential', 'hide', 'private']);

        if ($this->topic->attachments > 0) {
            // The files which are put into a hidden part only, by their number or (an old post) by their name.
            $hidden = array_diff(KunenaMessage::getAttachmentIdsInText($text), KunenaMessage::getAttachmentIdsInText($message));

            foreach (KunenaAttachmentHelper::getByMessage($this->topic->first_post_id) as $attach) {
                $name = (string) ($attach->filename_real ?: $attach->filename);

                if (\in_array((int) $attach->id, $hidden, true) || ($name !== '' && str_contains($text, $name) && !str_contains($message, $name))) {
                    continue;
                }

                // A protected file (private, or for some groups) is no image for the visitors of a shared link.
                if (
                    !$attach->isImage() || (int) $attach->protected > KunenaAttachment::PROTECTION_PUBLIC
                    || !is_file(JPATH_SITE . '/' . $attach->folder . '/' . $attach->filename)
                ) {
                    continue;
                }

                return $this->absoluteUrl($attach->getUrl(false, true, false));
            }
        }

        // The first image: the address ends at its own [/img] (".*" took everything up to the last [/img] of the message).
        // With "Show Images for Guests" off the message shows a guest a note in place of the image: the head gives him no address of it.
        if (
            preg_match('#\[img(?:[\s=][^\]]*)?\]\s*(https?://[^\s\[\]"<>]+)\s*\[/img\]#iu', $message, $match)
            && $this->config->showImgForGuest
        ) {
            return $match[1];
        }

        return '';
    }

    /**
     * Prepare messages for display.
     *
     * @param   int  $mesid  Selected message Id.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareMessages($mesid)
    {
        // The first message of the topic, when it is shown on top of the page: it is loaded with the messages of the page.
        $first = $this->getStickyFirst();
        $batch = $first ? $this->messages + [(int) $first->id => $first] : $this->messages;

        // Get thank yous for all messages in the page
        $thankyous = KunenaMessageThankyouHelper::getByMessage($batch);

        // The reactions of all the messages of the page, and the ones of the user, in two queries.
        KunenaMessageReactions::load(array_map(static fn ($message): int => (int) $message->id, $batch), (int) $this->me->userid);

        // The bookmarks of the user on the messages of the page, in one query.
        KunenaMessageBookmarks::load(array_map(static fn ($message): int => (int) $message->id, $batch), (int) $this->me->userid);

        // The numbers of the earlier versions of the messages of the page (the link to the edit history), in one query.
        if ((int) ($this->config->editHistory ?? KunenaMessageHistory::MODERATORS) !== KunenaMessageHistory::OFF) {
            KunenaMessageHistory::load(array_map(static fn ($message): int => (int) $message->id, $batch));
        }

        // First collect ids and users.
        $layout         = $this->me->getTopicLayout($this->layout);
        $threaded       = ($layout == 'indented' || $layout == 'threaded');
        $userlist       = [];
        $this->threaded = [];
        $location       = $this->pagination->limitstart;
        // The number of a message is its place in the topic: newest first, the page counts down from the number of the messages (the
        // newest reply was #1 on the first page, and the pinned first post was #1 too).
        $descending     = $this->me->getMessageOrdering() != 'asc';
        $total          = (int) $this->pagination->total;

        foreach ($this->messages as $message) {
            $message->replynum = $descending ? $total - $location++ : ++$location;

            if ($threaded) {
                // Threaded ordering
                if (isset($this->messages[$message->parent])) {
                    $this->threaded[$message->parent][] = $message->id;
                } else {
                    $this->threaded[0][] = $message->id;
                }
            }

            $userlist[(int) $message->userid]      = (int) $message->userid;
            $userlist[(int) $message->modified_by] = (int) $message->modified_by;

            // The users who are mentioned are loaded with the others, not one by one while the message is shown.
            foreach ($message::getMentionedUserIds((string) $message->message) as $mentionedId) {
                $userlist[$mentionedId] = $mentionedId;
            }

            $thankyou_list     = $thankyous[$message->id]->getList();
            $message->thankyou = [];

            if (!empty($thankyou_list)) {
                $message->thankyou = $thankyou_list;
            }
        }

        if (!isset($mesid)) {
            $mesidTmp = '';
        } else {
            $mesidTmp = $mesid;
        }

        if (!isset($this->messages[$mesidTmp]) && !empty($this->messages)) {
            $this->message = reset($this->messages);
        }

        // A page without a message which the user may see has no tree.
        if ($threaded && $this->messages) {
            if (!isset($this->messages[$this->topic->first_post_id])) {
                $this->messages = $this->getThreadedOrdering(0, ['edge']);
            } else {
                $this->messages = $this->getThreadedOrdering();
            }
        }

        if ($first) {
            $firstId                             = (int) $first->id;
            $first->replynum                     = 1;
            $first->thankyou                     = isset($thankyous[$firstId]) ? (array) $thankyous[$firstId]->getList() : [];
            $userlist[(int) $first->userid]      = (int) $first->userid;
            $userlist[(int) $first->modified_by] = (int) $first->modified_by;
        }

        // Prefetch all users/avatars to avoid user by user queries during template iterations
        KunenaUserHelper::loadUsers($userlist);

        // Prefetch attachments.
        KunenaAttachmentHelper::getByMessage($batch);

        // Prefetch the other users of the IP addresses, for the viewers who see the addresses.
        $category = $this->topic->getCategory();

        if ($category->isAuthorised('admin') || ($category->isAuthorised('moderate') && !$this->config->hideIp)) {
            KunenaMessageHelper::getUsersByIp(
                Factory::getContainer()->get(DatabaseInterface::class),
                array_map(static fn ($message) => (string) $message->ip, $batch)
            );
        }

        $this->stickyFirst = $first;
    }

    /**
     * The first message of the topic, to be shown on top of the pages which do not have it themselves.
     *
     * @return  KunenaMessage|null
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getStickyFirst(): ?KunenaMessage
    {
        $firstId = (int) $this->topic->first_post_id;

        if (!$firstId || !KunenaFactory::getTemplate()->params->get('stickyFirstPost', 0) || isset($this->messages[$firstId])) {
            return null;
        }

        $first = KunenaMessageHelper::get($firstId);

        return $first->exists() && $first->isAuthorised('read') ? $first : null;
    }

    /**
     * The address of the page links: the current address without the message, which would open the page of that message again.
     *
     * @return  Uri
     *
     * @since   Kunena 8.0
     */
    protected function getPaginationUri(): Uri
    {
        $uri = clone KunenaRoute::$current;
        $uri->delVar('mesid');

        return $uri;
    }

    /**
     * Change ordering of the displayed messages and apply threading.
     *
     * @param   int    $parent  Parent Id.
     * @param   array  $indent  Indent for the current object.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function getThreadedOrdering($parent = 0, $indent = [])
    {
        $list = [];

        if (empty($this->threaded[$parent])) {
            return $list;
        }

        if (\count($indent) == 1 && $this->topic->getTotal() > $this->pagination->limitstart + $this->pagination->limit) {
            $last = -1;
        } else {
            $last = end($this->threaded[$parent]);
        }

        foreach ($this->threaded[$parent] as $mesid) {
            $message = $this->messages[$mesid];
            $skip    = $message->id != $this->topic->first_post_id
                && $message->parent != $this->topic->first_post_id && !isset($this->messages[$message->parent]);

            if ($mesid != $last) {
                // Default sibling edge
                $indent[] = 'crossedge';
            } else {
                // Last sibling edge
                $indent[] = 'lastedge';
            }

            end($indent);
            $key = key($indent);

            if ($skip) {
                $indent[] = 'gap';
            }

            $list[$mesid]         = $this->messages[$mesid];
            $list[$mesid]->indent = $indent;

            if (empty($this->threaded[$mesid])) {
                // No children node: the first post of the topic alone, or a reply without replies.
                $list[$mesid]->indent[] = ($mesid == $this->topic->first_post_id) ? 'single' : 'leaf';
            } else {
                // Has children node: the first post of the topic, or a reply with replies.
                $list[$mesid]->indent[] = ($mesid == $this->topic->first_post_id) ? 'root' : 'node';
            }

            if (!empty($this->threaded[$mesid])) {
                // Fix edges
                if ($mesid != $last) {
                    $indent[$key] = 'edge';
                } else {
                    $indent[$key] = 'empty';
                }

                if ($skip) {
                    $indent[$key + 1] = 'empty';
                }

                $list += $this->getThreadedOrdering($mesid, $indent);
            }

            if ($skip) {
                array_pop($indent);
            }

            array_pop($indent);
        }

        return $list;
    }

    /**
     * The values of the Open Graph and X card tags of the topic (KunenaSocialMeta::tags()). A topic which a guest may not read
     * gets its title and its address only: the sites which read the tags of a shared link read them as a guest.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getSocialMetaData(): array
    {
        // The subject as text: Joomla escapes the meta tags (the HTML of displayField() showed "Q&amp;A" in a share).
        $page = [
            'type'     => 'article',
            'url'      => KunenaSocialMeta::pageUrl(),
            'title'    => (string) $this->topic->subject,
            'siteName' => (string) ($this->app->get('sitename') ?: $this->config->boardTitle),
        ];

        if (!$this->isReadableByGuests()) {
            return $page;
        }

        $content = $this->contentImage();
        $image   = $content ?: (string) $this->docImage();
        $author  = $this->topic->getFirstPostAuthor();
        $profile = $this->config->pubProfile ? $author->getURL(false) : false;
        $first   = KunenaMessageHelper::get($this->topic->first_post_id);

        [$width, $height] = KunenaSocialMeta::imageSize($image);

        return $page + [
            'description'   => KunenaStructuredData::plainText((string) $this->topic->first_post_message),
            'image'         => $image,
            'imageWidth'    => $width,
            'imageHeight'   => $height,
            'largeImage'    => $content !== '',
            'publishedTime' => $this->topic->getFirstPostTime()->toISO8601(),
            'modifiedTime'  => empty($first->modified_time) ? '' : (new KunenaDate($first->modified_time))->toISO8601(),
            'section'       => (string) $this->topic->getCategory()->name,
            'author'        => $profile ? $this->absoluteUrl((string) $profile) : '',
        ];
    }

    /**
     * Prepare document.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function docImage()
    {
        if (is_file(JPATH_SITE . '/media/kunena/avatars/' . KunenaFactory::getUser($this->topic->getAuthor()->userid)->avatar)) {
            $image = Uri::root() . 'media/kunena/avatars/' . KunenaFactory::getUser($this->topic->getAuthor()->userid)->avatar;
        } elseif ($this->topic->getAuthor()->avatar == null) {
            if (is_file(JPATH_SITE . '/' . $this->config->emailHeader)) {
                $image = Uri::base() . $this->config->emailHeader;
            } else {
                $image = Uri::base() . 'media/kunena/email/hero-wide.png';
            }
        } else {
            $image = $this->topic->getAuthor()->getAvatarURL('Profile', '200');
        }

        return $image;
    }

    /**
     * After render update topic data for the user.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function after()
    {
        parent::after();

        $this->topic->hit();

        $this->topic->markRead();

        // Check if subscriptions have been sent and reset the value.
        if ($this->topic->isAuthorised('subscribe') && $this->userTopic->subscribed == 2) {
            $this->userTopic->subscribed = 1;
            $this->userTopic->save();
        }
    }

    /**
     * Prepare document.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
    {
        $this->image = '';
        $doc         = $this->app->getDocument();
        $this->setSocialMetaData($this->getSocialMetaData());

        $robots = $this->app->get('robots');

        if ($robots == 'noindex, follow') {
            $this->setMetaData('robots', 'noindex, follow');
        } elseif ($robots == 'index, nofollow') {
            $this->setMetaData('robots', 'index, nofollow');
        } elseif ($robots == 'noindex, nofollow') {
            $this->setMetaData('robots', 'noindex, nofollow');
        } else {
            $this->setMetaData('robots', 'index, follow');
        }

        $page       = (int) $this->pagination->pagesCurrent;
        $total      = (int) $this->pagination->pagesTotal;
        $headerText = $this->headerText . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');

        $pagdata = $this->pagination->getData();

        if ($pagdata->previous->link) {
            $pagdata->previous->link = str_replace('?limitstart=0', '', $pagdata->previous->link);
            $doc->addHeadLink($pagdata->previous->link, 'prev');
        }

        if ($pagdata->next->link) {
            $doc->addHeadLink($pagdata->next->link, 'next');
        }

        if ($page > 1) {
            // In the category of the topic, as the first page: a topic which was opened under another one (a channel) had two originals.
            $canonicalUri = clone $this->topic->getUri();
            $canonicalUri->setVar('limitstart', ($page - 1) * $this->pagination->limit);
            $this->setCanonicalLink($doc, KunenaRoute::_($canonicalUri));
        } else {
            $this->setCanonicalLink($doc, KunenaSocialMeta::canonicalUrl($this->topic->getUrl()));
        }

        $menu_item = $this->app->getMenu()->getActive();

        if ($menu_item) {
            $this->params = $menu_item->getParams();
            $subject      = $this->topic->subject;

            // Each page of a long topic its own title (as the pages of a category): "Subject - Pages 2".
            $this->setTitle($subject . ($total > 1 && $page > 1 ? ' - ' . Text::_('COM_KUNENA_PAGES') . " {$page}" : ''));

            // The lines are joined afterwards: Markdown needs them (a quote took the whole post with it, and code was no code any more).
            $firstPost = (string) $this->topic->first_post_message;

            if ($total > 1 && $page > 1) {
                $small = trim((string) preg_replace('/\s+/u', ' ', (string) KunenaParser::stripBBCode($firstPost, 130, false)));

                if (empty($small)) {
                    $small = $headerText;
                }

                $this->setDescription($small . " - " . Text::_('COM_KUNENA_PAGES') . " {$page}");
            } else {
                $small = trim((string) preg_replace('/\s+/u', ' ', (string) KunenaParser::stripBBCode($firstPost, 160, false)));

                if (empty($small)) {
                    $small = $headerText;
                }

                $this->setDescription($small);
            }
        }
    }
}
