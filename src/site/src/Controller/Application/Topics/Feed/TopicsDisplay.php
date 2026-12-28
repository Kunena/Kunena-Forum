<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Application
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Application\Topics\Feed;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Document\Feed\FeedImage;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Document\FeedDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Cache\KunenaFeedCache;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Html\KunenaGuestMedia;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Model\TopicsModel;

/**
 * CategoryDisplay
 *
 * @since   Kunena 6.0
 */
class TopicsDisplay extends KunenaControllerDisplay
{
    /**
     * @var     mixed
     * @since   Kunena 6.0
     */
    public mixed $messages = null;

    public mixed $topicsModel = null;

    public mixed $me = null;

    public mixed $topics = null;

    /**
     * Return true if layout exists.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function exists()
    {
        return KunenaFactory::getTemplate()->isHmvc();
    }

    /**
     * Prepare the content of the feed.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function before()
    {
        $this->config = KunenaFactory::getConfig();
        $this->checkForumIsOpen();
        $this->document    = Factory::getApplication()->getDocument();
        $this->topicsModel = new TopicsModel();
        $mode              = $this->getInput()->getWord('mode', 'topics');
        $this->me          = KunenaUserHelper::getMyself();

        // The feed is not rendered through a view, which would load the language file of the title and of the message below (it was
        // loaded after that message, so a feed which is turned off answered "COM_KUNENA_RSS_DISABLED").
        KunenaFactory::loadLanguage('com_kunena.views');

        // The address of a feed without "format=feed" (a crawler which drops the query of an address): a page is no feed, and that was an error.
        if (!$this->document instanceof FeedDocument) {
            throw new Exception(Text::_('COM_KUNENA_NO_ACCESS'), 404);
        }

        if (!$this->config->enableRss) {
            throw new Exception(Text::_('COM_KUNENA_RSS_DISABLED'), 404);
        }

        KunenaParser::$relative = false;

        // Joomla writes the generator into the feed as it is, not escaped as the title.
        $this->document->setGenerator(htmlspecialchars(KunenaParser::feedText((string) $this->config->boardTitle), ENT_QUOTES | ENT_XML1, 'UTF-8'));

        // A feed which does not start with the first item says from which one (prepareDocument() adds the name of the forum).
        $start = (int) $this->topicsModel->getState('list.start');

        if ($start > 0) {
            $this->document->setDescription(Text::sprintf('COM_KUNENA_RSS_FROM_ITEM', $start + 1));
        }

        $this->setTitle(Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_DEFAULT'));

        // The link of the feed is the list of the forum (the renderer of Joomla puts the host in front; without a link the feed had
        // the host alone).
        // Escaped: the renderer of RSS writes the address as it is, and an address with a "&" (without the friendly URLs) broke the whole feed.
        $this->document->link = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=' . $mode);

        if ($mode == 'topics') {
            $this->topics = $this->topicsModel->getTopics();
            $this->cachedItems($mode, $this->displayTopicRows(...));
        } elseif ($mode == 'posts') {
            $this->displayPosts();
        } else {
            $this->topics = $this->topicsModel->getTopics();
            $this->cachedItems('replies', $this->displayRecentReplies(...));
        }

        // The description and the image: this runs for the controller of a page only, which the feed is not (as in the feed of a category).
        $this->prepareDocument();
    }

    /**
     * The items of the feed, from the cache when the same ones were made before (the option "Caching Interval").
     *
     * @param   string    $mode   The kind of the feed: topics, posts or replies.
     * @param   callable  $build  Adds the items.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    private function cachedItems(string $mode, callable $build): void
    {
        // The items of a member depend on his rights (the replies, the hidden texts, the addresses): only the feed of the guests, which
        // the feed readers ask for, is kept. Only its first page in its usual length, not one copy for each number in the address.
        if (
            $this->me->exists()
            || (int) $this->topicsModel->getState('list.start') !== 0
            || (int) $this->topicsModel->getState('list.limit') !== (int) $this->config->rssLimit
        ) {
            $build();

            return;
        }

        $content = [$mode];

        foreach ((array) $this->topics as $topic) {
            $content[] = KunenaFeedCache::topic($topic);
        }

        foreach ((array) $this->messages as $message) {
            $content[] = [$message->id, $message->thread, $message->subject, $message->message, $message->time, $message->userid, $message->name];
        }

        KunenaFeedCache::items($this->document, $content, $build);
    }

    /**
     * Prepare document.
     *
     * @return void
     *
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
    {
        // The list of the topics is of the whole forum (it has no category): its title was set by before().
        $metaDesc = KunenaParser::parseText($this->config->boardTitle);
        $current  = trim((string) $this->document->getDescription());
        $this->setDescription($current !== '' ? $current . '. ' . $metaDesc : $metaDesc);

        // Create image for feed
        $image                 = new FeedImage();
        $image->title          = $this->document->getTitle();
        // Addresses with the host, and the image of Kunena, as in the feed of a category (the templates have no icons/rss.png).
        $image->url            = Uri::root() . 'media/kunena/core/images/icons/rss.png';
        $image->link           = Uri::getInstance()->toString(['scheme', 'host', 'port']) . $this->document->link;
        $image->description    = $this->document->getDescription();
        $this->document->image = $image;
    }

    /**
     * Prepare to display the recent replies
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayRecentReplies()
    {
        // Load all the authors with one query instead of one by one.
        KunenaUserHelper::loadUsers(array_map(static fn ($topic) => \is_object($topic) ? $topic->last_post_userid : 0, (array) $this->topics));

        foreach ($this->topics as $topic) {
            $id   = $topic->last_post_id;
            $page = 'last';

            if (!$this->me->userid && $topic->getCategory()->hidesRepliesForGuests() && $id != $topic->first_post_id) {
                $description = Text::_('COM_KUNENA_TEASER_TEXT');
            } else {
                $description = $topic->last_post_message;
            }

            $date     = new Date($topic->last_post_time);
            $userid   = $topic->last_post_userid;
            $username = KunenaFactory::getUser($userid)->getName($topic->last_post_guest_name, false);

            $title    = $topic->subject;
            $category = $topic->getCategory();
            $url      = $topic->getUrl($category, true, $page);

            $this->createItem($title, $url, $description, $category->name, $date, $userid, $username);
        }
    }

    /**
     * Prepare to display the topic rows
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayTopicRows()
    {
        KunenaUserHelper::loadUsers(array_map(static fn ($topic) => \is_object($topic) ? $topic->first_post_userid : 0, (array) $this->topics));

        foreach ($this->topics as $topic) {
            $page        = 'first';
            $description = $topic->first_post_message;
            $date        = new Date($topic->first_post_time);
            $userid      = $topic->first_post_userid;
            $username    = KunenaFactory::getUser($userid)->getName($topic->first_post_guest_name, false);

            $title    = $topic->subject;
            $category = $topic->getCategory();
            $url      = $topic->getUrl($category, true, $page);

            $this->createItem($title, $url, $description, $category->name, $date, $userid, $username);
        }
    }

    /**
     * Prepare to display the posts
     *
     * @param   string|null  $tpl  tpl
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayPosts($tpl = null)
    {
        $this->layout   = 'posts';
        $this->messages = $this->topicsModel->getMessages();
        $this->topics   = $this->topicsModel->getTopics();

        $this->setTitle(Text::_('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_DEFAULT'));

        $this->cachedItems('posts', $this->displayPostRows(...));
    }

    /**
     * Prepare to display the posts rows
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayPostRows()
    {
        KunenaUserHelper::loadUsers(array_map(static fn ($message) => \is_object($message) ? $message->userid : 0, (array) $this->messages));

        foreach ($this->messages as $message) {
            // A message whose topic was not loaded (its topic is gone, or not readable): only that message is left out (all the messages
            // after it were).
            if (!isset($this->topics[$message->thread])) {
                continue;
            }

            $topic    = $this->topics[$message->thread];
            $title    = $message->subject;
            $category = $topic->getCategory();
            $url      = $message->getUrl($category);

            if (!$this->me->userid && $topic->getCategory()->hidesRepliesForGuests() && $message->id != $topic->first_post_id) {
                $description = Text::_('COM_KUNENA_TEASER_TEXT');
            } else {
                $description = $message->message;
            }

            $date     = new Date($message->time);
            $userid   = $message->userid;
            $username = KunenaFactory::getUser($userid)->getName($message->name, false);

            $this->createItem($title, $url, $description, $category->name, $date, $userid, $username);
        }
    }

    /**
     * Create the item for the RSS feed
     *
     * @param   string   $title        title
     * @param   string   $url          url
     * @param   string   $description  description
     * @param   string   $category     category
     * @param   Date     $date         date
     * @param   int      $userid       userid
     * @param   string   $username     username
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function createItem($title, $url, $description, $category, $date, $userid, $username)
    {
        // $username is text (the feed escapes the title and the author; the HTML name showed "Tom &amp; Jerry").
        if ($this->config->rssAuthorInTitle) {
            // We want author in item titles
            $title .= ' - ' . Text::_('COM_KUNENA_BY') . ': ' . $username;
        }

        if ((int) $this->config->rssWordCount === -1) {
            $description = '';
        } else {
            // The text of [private] is shown to nobody: without HTML the feed gives the stored text.
            $description = KunenaParser::removeBlocks((string) $description, ['confidential', 'hide', 'private']);
            // Also with a title or a language, and in capitals: [spoiler=The end]...[/spoiler] was given away.
            $description = KunenaParser::removeBlocks((string) $description, ['spoiler', 'code']);

            if ((bool) $this->config->rssAllowHtml) {
                $description = KunenaParser::parseBBCode($description, null, (int) $this->config->rssWordCount);

                // Joomla puts the base URL (with the folder of the site) in front of the root-relative URLs of the feed
                if (\is_string($description) && $description !== '') {
                    $description = KunenaParser::absoluteUrls($description, Uri::getInstance()->toString(['scheme', 'host', 'port']));
                }
            } else {
                // The stored text: without the images and the files which the parser hides from a guest.
                if (!KunenaUserHelper::getMyself()->exists()) {
                    $description = KunenaGuestMedia::remove((string) $description);
                }

                $description = KunenaParser::parseText($description, (int) $this->config->rssWordCount);
            }
        }

        // Assign values to feed item
        $item              = new FeedItem();
        $item->title       = KunenaParser::feedText($title, true);
        $item->link        = KunenaParser::feedLink((string) $url);
        $item->description = KunenaParser::feedText((string) $description);
        $item->date        = $date->toSql();
        $item->author      = KunenaParser::feedText((string) $username);

        // The address only when the reader may see it (as on the profile: the choice of the member, the option "Show e-mail
        // addresses"): the feed gave the address of every author to every reader.
        if ($this->config->rssAuthorFormat != 'name' && $userid && KunenaUserHelper::getMyself()->canDisplayEmail(KunenaUserHelper::get($userid))) {
            $item->authorEmail = (string) KunenaUserHelper::get((int) $userid)->email;
        }

        $item->category = $category;

        // Finally add item to feed
        $this->document->addItem($item);
    }
}
