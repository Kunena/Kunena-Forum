<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Cache
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Cache;

\defined('_JEXEC') or die();

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Document\FeedDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;

/**
 * The items of a feed (the texts of the posts as HTML) for the time of the option "Caching Interval" of the RSS feeds.
 *
 * The list of the posts is read for each request, only the items made of it are kept. The key is what they are made of: a post which
 * was changed, deleted or moved to a hidden category is never shown from a copy, however it was changed. The copies are in the group
 * of KunenaLayoutCache, which any save of a Kunena object empties (a user with a new name, a setting).
 *
 * @since   Kunena 8.0
 */
abstract class KunenaFeedCache
{
    /**
     * What an item of a topic is made of (not its hits: each visit would make the feed again).
     *
     * @param   KunenaTopic  $topic  The topic.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public static function topic(KunenaTopic $topic): array
    {
        $category = $topic->getCategory();

        return [
            $topic->id,
            $topic->subject,
            $topic->posts,
            $topic->first_post_id,
            $topic->first_post_time,
            $topic->first_post_userid,
            $topic->first_post_guest_name,
            $topic->first_post_message,
            $topic->last_post_id,
            $topic->last_post_time,
            $topic->last_post_userid,
            $topic->last_post_guest_name,
            $topic->last_post_message,
            $category->id,
            $category->name,
            $category->hidesRepliesForGuests(),
        ];
    }

    /**
     * Adds the items to the feed: those of the cache, else the ones which $build adds, which are kept.
     *
     * @param   FeedDocument  $document  The feed.
     * @param   array         $content   What the items are made of: the kind of the feed and the texts, dates, names... of its posts.
     * @param   callable      $build     Adds the items to the feed.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function items(FeedDocument $document, array $content, callable $build): void
    {
        $config  = KunenaConfig::getInstance();
        $seconds = (int) $config->rssCache;

        if (!$config->cache || $seconds < 1) {
            $build();

            return;
        }

        // The setting is in seconds, the cache of Joomla counts in minutes.
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController(
            'output',
            ['defaultgroup' => KunenaLayoutCache::GROUP, 'caching' => true, 'lifetime' => (int) ceil($seconds / 60)]
        );

        $key   = KunenaLayoutCache::key('Feed', [
            md5(serialize($content)),
            // The addresses in the items: of this host, with the menu item of the page.
            Uri::root(),
            (int) Factory::getApplication()->getMenu()?->getActive()?->id,
            $config->rssAllowHtml,
            $config->rssWordCount,
            $config->rssAuthorInTitle,
            $config->rssAuthorFormat,
            $config->rssType,
        ]);
        $items = $cache->get($key);

        if (\is_array($items)) {
            foreach ($items as $values) {
                $item = new FeedItem();

                foreach ($values as $name => $value) {
                    $item->$name = $value;
                }

                $document->addItem($item);
            }

            return;
        }

        $before = \count($document->items);
        $build();
        $items = \array_slice($document->items, $before);

        if ($items) {
            $cache->store(array_map('get_object_vars', $items), $key);
        }
    }
}
