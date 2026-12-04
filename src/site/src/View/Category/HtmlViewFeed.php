<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Views
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

\defined('_JEXEC') or die();

use Joomla\CMS\Date\Date;
use Joomla\CMS\Document\Feed\FeedImage;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Html\KunenaGuestMedia;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\View\KunenaView;

/**
 * Category View
 *
 * @since   Kunena 6.0
 */
class KunenaViewCategory extends KunenaView
{
    /**
     * @param   string|null  $tpl  tpl
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayDefault($tpl = null)
    {
        if (!$this->config->enableRss) {
            throw new Exception(Text::_('COM_KUNENA_RSS_DISABLED'), 404);
        }

        KunenaParser::$relative = false;

        $this->category = $this->fromModel('Category');

        try {
            $this->category->tryAuthorise('read');
        } catch (Exception $e) {
            throw new KunenaException($e->getMessage(), 404);
        }

        $this->topics = $this->fromModel('Topics');

        $title = Text::_('COM_KUNENA_THREADS_IN_FORUM') . ': ' . $this->category->name;
        $this->setTitle($title);

        $metaDesc = $this->document->getDescription() . '. ' . $this->escape("{$this->category->name} - {$this->config->boardTitle}");
        $this->document->setDescription($metaDesc);

        // Create image for feed
        $image                 = new FeedImage();
        $image->title          = $this->document->getTitle();
        $image->url            = $this->ktemplate->getImagePath('icons/rss.png');
        $image->description    = $this->document->getDescription();
        $this->document->image = $image;

        foreach ($this->topics as $topic) {
            if ($this->config->rssType == 'topic') {
                // The name as text: the description is escaped below (parseText(), parseBBCode()), the feed had &amp; for a &.
                $description = Text::sprintf('COM_KUNENA_RSS_TOPICS_CONTAINS_MESSAGES', $topic->posts) . ' - ' . Text::sprintf('COM_KUNENA_RSS_LAST_AUTHOR', KunenaFactory::getUser($topic->last_post_userid)->getName($topic->last_post_guest_name, false));
            } elseif (!KunenaUserHelper::getMyself()->userid && $topic->getCategory()->hidesRepliesForGuests() && $topic->last_post_id != $topic->first_post_id) {
                // The replies are hidden from the guests (like the feed of the topics).
                $description = Text::_('COM_KUNENA_TEASER_TEXT');
            } else {
                $description = $topic->last_post_message;
            }

            $date        = new Date($topic->last_post_time);
            $userid      = $topic->last_post_userid;
            $username    = KunenaFactory::getUser($userid)->getName($topic->last_post_guest_name);

            $title    = $topic->subject;
            $category = $topic->getCategory();
            $url      = $topic->getUrl($category, true, 'last');

            $this->createItem($title, $url, $description, $category->name, $date, $userid, $username);
        }
    }

    /**
     * @param   string   $title        title
     * @param   string   $url          url
     * @param   string   $description  description
     * @param   string   $category     category
     * @param   integer  $date         date
     * @param   integer  $userid       userid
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
        if ($this->config->rssAuthorInTitle) {
            // We want author in item titles
            $title .= ' - ' . Text::_('COM_KUNENA_RSS_BY') . ': ' . $username;
        }

        if ((int) $this->config->rssWordCount === -1) {
            $description = '';
        } else {
            // The text of [private] is shown to nobody: without HTML the feed gives the stored text.
            $description = KunenaParser::removeBlocks((string) $description, ['confidential', 'hide', 'private']);
            $description = preg_replace('/\[spoiler\](.*?)\[\/spoiler\]/s', '', $description);
            $description = preg_replace('/\[code\](.*?)\[\/code]/s', '', $description);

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
        $item->title       = $title;
        $item->link        = $url;
        $item->description = $description;
        $item->date        = $date->toSql();
        $item->author      = $username;

        // The users of the feed are kept by Kunena once loaded: no query for each item.
        if ($this->config->rssAuthorFormat != 'name') {
            $item->authorEmail = (string) KunenaUserHelper::get((int) $userid)->email;
        }

        $item->category = $category;

        // Finally add item to feed
        $this->document->addItem($item);
    }
}
