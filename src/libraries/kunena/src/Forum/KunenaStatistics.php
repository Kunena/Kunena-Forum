<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum;

\defined('_JEXEC') or die();

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;

/**
 * Class KunenaForumStatistics
 *
 * @since   Kunena 6.0
 */
class KunenaStatistics
{
    /**
     * @var     KunenaStatistics|null
     * @since   Kunena 6.0
     */
    protected static mixed $_instance = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $lastUserId = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $memberCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $sectionCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $categoryCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $topicCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $messageCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $todayTopicCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $yesterdayTopicCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $todayReplyCount = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $yesterdayReplyCount = null;

    /**
     * @var     array|KunenaTopic[]
     * @since   Kunena 6.0
     */
    public mixed $topTopics = null;

    /**
     * @var     array|null  The top posters, null before they are loaded.
     * @since   Kunena 6.0
     */
    public mixed $topPosters = null;

    /**
     * @var     array|null  The top profiles, null before they are loaded.
     * @since   Kunena 6.0
     */
    public mixed $topProfiles = null;

    /**
     * @var     array|null  The top polls, null before they are loaded.
     * @since   Kunena 6.0
     */
    public mixed $topPolls = null;

    /**
     * @var     array|null  The top thanks, null before they are loaded.
     * @since   Kunena 6.0
     */
    public mixed $topThanks = null;

    /**
     * @since   Kunena 6.0
     */
    public array $top = [];

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $showGenStats = true;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $showPopUserStats = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $showPopSubjectStats = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $showPopPollStats = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $showPopThankYouStats = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $showStats = true;

    /**
     * @var     DatabaseDriver|null
     * @since   Kunena 6.0
     */
    protected mixed $_db = null;

    /**
     * @var     KunenaConfig|null
     * @since   Kunena 6.0
     */
    protected mixed $_config = null;

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function __construct()
    {
        $this->_db     = Factory::getContainer()->get('DatabaseDriver');
        $this->_config = KunenaConfig::getInstance();

        $this->showStats            = (bool) $this->_config->showStats;
        $this->showGenStats         = (bool) $this->_config->showGenStats;
        $this->showPopUserStats     = (bool) $this->_config->showPopUserStats;
        $this->showPopSubjectStats  = (bool) $this->_config->showPopSubjectStats;
        // Not of what is off in the configuration: the page had the links to the polls, and who got the most thank-yous, from before.
        $this->showPopPollStats     = $this->_config->showPopPollStats && $this->_config->pollEnabled;
        $this->showPopThankYouStats = $this->_config->showPopThankYouStats && $this->_config->showThankYou;
    }

    /**
     * @since   Kunena 6.0
     */
    public static function getInstance(): ?self
    {
        self::$_instance ??= new self();

        return self::$_instance;
    }

    /**
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function getTotalEmoticons(): ?int
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query
            ->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_smileys'));
        $db->setQuery($query);

        $smilies = null;

        try {
            $smilies = $db->loadResult();
        } catch (RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $smilies !== null ? (int) $smilies : null;
    }

    /**
     * @param   bool  $force  force
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadAll($force = false): void
    {
        $this->top = [];
        $this->loadGeneral($force);
        $this->loadTopicStats($force);
        $this->loadUserStats($force);
    }

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadCategoryCount(): array
    {
        if ($this->sectionCount === null) {
            $this->sectionCount  = 0;
            $this->categoryCount = 0;
            $categories          = KunenaCategoryHelper::getCategories(false, false, 'none');

            foreach ($categories as $category) {
                if ($category->published != 1) {
                    continue;
                }

                if ($category->isSection()) {
                    $this->sectionCount++;
                } else {
                    $this->categoryCount++;
                    $this->topicCount += $category->numTopics;
                    $this->messageCount += $category->numPosts;
                }
            }
        }

        return [
            'sections'   => $this->sectionCount,
            'categories' => $this->categoryCount,
            'topics'     => $this->topicCount,
            'messages'   => $this->messageCount,
        ];
    }

    /**
     * @param   bool  $force  force
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadGeneral($force = false): void
    {
        if (!$this->showStats && !$force) {
            return;
        }

        $this->loadMemberCount();
        $this->loadLastUserId();
        $this->loadCategoryCount();
        $this->loadLastDays();
    }

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadLastDays(): void
    {
        if ($this->todayTopicCount === null) {
            // The days of the site: they start at midnight in the time zone of the site. They started at midnight of the server
            // (UTC), so east of UTC the topics of the evening were counted for the next day, and west of it the ones of the morning
            // for the day before.
            $zone           = new DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC') ?: 'UTC');
            $todaystart     = (new DateTimeImmutable('today', $zone))->getTimestamp();
            $yesterdaystart = (new DateTimeImmutable('yesterday', $zone))->getTimestamp();

            // The first post of a topic, not the post without a parent: when that one was deleted, the topic goes on with its first reply (which keeps
            // its parent), and was counted as a reply.
            $isTopic = 'COALESCE(' . $this->_db->quoteName('t.first_post_id') . ' = ' . $this->_db->quoteName('m.id') . ', ' . $this->_db->quoteName('m.parent') . ' = 0)';

            $query = $this->_db->createQuery();
            $query->select(
                'SUM(' . $this->_db->quoteName('m.time') . ' >= ' .
                    $this->_db->quote($todaystart) . ' AND ' . $isTopic . ' = 1) AS ' .
                    $this->_db->quote('todayTopicCount') . ',
				SUM(' . $this->_db->quoteName('m.time') . ' >= ' . $this->_db->quote($todaystart) . ' AND ' .
                    $isTopic . ' = 0) AS ' . $this->_db->quote('todayReplyCount') . ',
				SUM(' . $this->_db->quoteName('m.time') . ' >= ' . $this->_db->quote($yesterdaystart) . ' AND ' .
                    $this->_db->quoteName('m.time') . ' < ' . $this->_db->quote($todaystart) . '  AND ' .
                    $isTopic . ' = 1 ) AS ' . $this->_db->quote('yesterdayTopicCount') . ',
				SUM(' . $this->_db->quoteName('m.time') . ' >= ' . $this->_db->quote($yesterdaystart) . '  AND ' .
                    $this->_db->quoteName('m.time') . '< ' . $this->_db->quote($todaystart) . '  AND ' .
                    $isTopic . ' = 0) AS ' . $this->_db->quote('yesterdayReplyCount'),
            )
                ->from($this->_db->quoteName('#__kunena_messages', 'm'))
                ->leftJoin($this->_db->quoteName('#__kunena_topics', 't') . ' ON ' . $this->_db->quoteName('t.id') . ' = ' . $this->_db->quoteName('m.thread'))
                ->where(
                    $this->_db->quoteName('m.time') . ' >= ' . $this->_db->quote($yesterdaystart) . ' AND ' .
                        $this->_db->quoteName('m.hold') . ' = 0',
                )
                // The categories of the totals (loadCategoryCount()): the posts of today in a category which was unpublished were counted
                // here and not there, so the page had more topics today than topics.
                ->where(
                    $this->_db->quoteName('m.catid') . ' IN (SELECT ' . $this->_db->quoteName('id') . ' FROM ' . $this->_db->quoteName('#__kunena_categories')
                        . ' WHERE ' . $this->_db->quoteName('published') . ' = 1 AND ' . $this->_db->quoteName('parentid') . ' > 0)',
                );
            $this->_db->setQuery($query);

            $counts = null;

            try {
                $counts = $this->_db->loadObject();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            if ($counts) {
                $this->todayTopicCount     = (int) $counts->todayTopicCount;
                $this->todayReplyCount     = (int) $counts->todayReplyCount;
                $this->yesterdayTopicCount = (int) $counts->yesterdayTopicCount;
                $this->yesterdayReplyCount = (int) $counts->yesterdayReplyCount;
            } else {
                $this->todayTopicCount     = 0;
                $this->todayReplyCount     = 0;
                $this->yesterdayTopicCount = 0;
                $this->yesterdayReplyCount = 0;
            }
        }
    }

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadLastUserId(): void
    {
        $this->lastUserId ??= KunenaUserHelper::getLastId();
    }

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadMemberCount(): void
    {
        $this->memberCount ??= KunenaUserHelper::getTotalCount(true);
    }

    /**
     * @param   bool  $override  override
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadTopicStats($override = false): void
    {
        if ($this->showPopSubjectStats || $override) {
            $this->top[] = $this->loadTopTopics();

            if (!end($this->top)) {
                array_pop($this->top);
            }
        }

        if ($this->showPopPollStats || $override) {
            $this->top[] = $this->loadTopPolls();

            if (!end($this->top)) {
                array_pop($this->top);
            }
        }
    }

    /**
     * @param   int  $limit  limit
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadTopPolls($limit = 0): array
    {
        $limit = $limit ?: $this->_config->popPollsCount;

        if ($this->topPolls === null || \count($this->topPolls) < $limit) {
            // Only the polls of the published topics which the visitor may read: the list was cut to its length before the topics
            // he may not read were left out, so a poll of a hidden category took a place (fewer polls, or none).
            $categories = array_map(intval(...), array_keys(KunenaAccess::getInstance()->getAllowedCategories()));

            if ($categories === []) {
                return [];
            }

            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query
                ->select(
                    $this->_db->quoteName('poll.threadid', 'id') . ', SUM(' .
                        $this->_db->quoteName('opt.votes') . ') AS ' . $this->_db->quoteName('count'),
                )
                ->from($db->quoteName('#__kunena_polls_options', 'opt'))
                ->innerJoin(
                    $db->quoteName('#__kunena_polls', 'poll') . ' ON ' .
                        $this->_db->quoteName('poll.id') . ' = ' . $this->_db->quoteName('opt.pollid'),
                )
                ->innerJoin(
                    $db->quoteName('#__kunena_topics', 'topic') . ' ON ' .
                        $this->_db->quoteName('topic.id') . ' = ' . $this->_db->quoteName('poll.threadid'),
                )
                ->where($this->_db->quoteName('topic.hold') . ' = 0')
                ->whereIn($this->_db->quoteName('topic.category_id'), $categories)
                ->group($this->_db->quoteName('pollid'))
                ->having($this->_db->quoteName('count') . ' > 0')
                ->order($this->_db->quoteName('count') . ' DESC');
            // In the categories where the users see their own topics only, the topics of the others are left out before the list is
            // cut, as the hidden categories: they were left out after it, so they took the places of polls which the visitor reads.
            $own = KunenaCategoryHelper::getOwnTopicsOnlyWhere(null, $this->_db->quoteName('topic.category_id'), $this->_db->quoteName('topic.first_post_userid'));

            if ($own) {
                $query->where($own);
            }

            // The polls of the language of the page and of all languages, as the top topics.
            if (KunenaMultilanguage::isEnabled()) {
                $query->whereIn($this->_db->quoteName('topic.language'), [KunenaMultilanguage::ALL, KunenaMultilanguage::getCurrent()], ParameterType::STRING);
            }

            $query->setLimit($limit);
            $this->_db->setQuery($query);

            $polls = [];

            try {
                $polls = (array) $this->_db->loadObjectList('id');
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            // Codestyler fixes: use real dir
            $this->topPolls = KunenaTopicHelper::getTopics(array_keys($polls));

            $top = reset($this->topPolls);

            if (!$top) {
                return [];
            }

            $top->title      = Text::_('COM_KUNENA_LIB_STAT_TOP_POLLS');
            $top->titleName  = Text::_('COM_KUNENA_POLL_STATS_NAME');
            $top->titleCount = Text::_('COM_KUNENA_USRL_VOTES');
            $top->count      = $polls[$top->id]->count;

            foreach ($this->topPolls as &$item) {
                $item          = clone $item;
                $item->count   = $polls[$item->id]->count;
                $item->link    = HTMLHelper::_('link', $item->getUri(), KunenaParser::parseText($item->subject), null, null, '');
                $item->percent = round(100 * $item->count / $top->count);
            }
        }

        return \array_slice($this->topPolls, 0, $limit);
    }

    /**
     * @param   int  $limit  limit
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadTopPosters($limit = 0): array
    {
        $limit = $limit ?: $this->_config->popUserCount;

        if ($this->topPosters === null || \count($this->topPosters) < $limit) {
            $this->topPosters = KunenaUserHelper::getTopPosters($limit);

            $top = reset($this->topPosters);

            if (!$top) {
                return [];
            }

            $top->title      = Text::_('COM_KUNENA_LIB_STAT_TOP_POSTERS');
            $top->titleName  = Text::_('COM_KUNENA_USERNAME');
            $top->titleCount = Text::_('COM_KUNENA_USRL_POSTS');

            // Load the users of the list together, not one by one.
            KunenaUserHelper::loadUsers(array_map(intval(...), array_column($this->topPosters, 'id')));

            foreach ($this->topPosters as &$item) {
                $item           = clone $item;
                $item->username = KunenaUserHelper::get($item->id)->getName();
                $item->link     = KunenaUserHelper::get($item->id)->getLink(null, null, '');
                $item->percent  = round(100 * $item->count / $top->count);
            }
        }

        return \array_slice($this->topPosters, 0, $limit);
    }

    /**
     * @param   int  $limit  limit
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadTopProfiles($limit = 0): array
    {
        $limit = $limit ?: $this->_config->popUserCount;

        if ($this->topProfiles === null || \count($this->topProfiles) < $limit) {
            $this->topProfiles = KunenaFactory::getProfile()->getTopHits($limit);

            $top = reset($this->topProfiles);

            if (!$top) {
                return [];
            }

            $top->title      = Text::_('COM_KUNENA_LIB_STAT_TOP_PROFILES');
            $top->titleName  = Text::_('COM_KUNENA_USERNAME');
            $top->titleCount = Text::_('COM_KUNENA_USRL_HITS');

            // Load the users of the list together, not one by one.
            KunenaUserHelper::loadUsers(array_map(intval(...), array_column($this->topProfiles, 'id')));

            foreach ($this->topProfiles as &$item) {
                $item           = clone $item;
                $item->username = KunenaUserHelper::get($item->id)->getName();
                $item->link     = KunenaUserHelper::get($item->id)->getLink(null, null, '');
                $item->percent  = round(100 * $item->count / $top->count);
            }
        }

        return \array_slice($this->topProfiles, 0, $limit);
    }

    /**
     * @param   int  $limit  limit
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadTopThankyous($limit = 0): array
    {
        $limit = $limit ?: $this->_config->popThanksCount;

        if ($this->topThanks === null || \count($this->topThanks) < $limit) {
            $query = $this->_db->createQuery();
            $query
                ->select(
                    [
                        $this->_db->quoteName('t.targetuserid'),
                        $this->_db->quoteName('id'),
                    ],
                )
                ->select('COUNT(' . $this->_db->quoteName('t.targetuserid') . ') AS ' . $this->_db->quoteName('count'))
                ->from($this->_db->quoteName('#__kunena_thankyou', 't'))
                ->innerJoin(
                    $this->_db->quoteName('#__users', 'u') . ' ON ' .
                        $this->_db->quoteName('u.id') . ' = ' . $this->_db->quoteName('t.targetuserid'),
                )
                // // Not a user who is blocked in Joomla, as the top posters (a blocked spammer stayed in the list with a link to his profile).
                ->where($this->_db->quoteName('u.block') . ' = 0')
                ->group($this->_db->quoteName('t.targetuserid'));
            $query->order($this->_db->quoteName('count') . ' DESC');

            if (KunenaFactory::getConfig()->superAdminUserlist && ($filter = Access::getUsersByGroup(8))) {
                $query->where($this->_db->quoteName('u.id') . ' NOT IN (' . implode(',', array_map(intval(...), $filter)) . ')');
            }

            $query->setLimit($limit);
            $this->_db->setQuery($query);

            $this->topThanks = [];

            try {
                $this->topThanks = (array) $this->_db->loadObjectList();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            $top = reset($this->topThanks);

            if (!$top) {
                return [];
            }

            $top->title      = Text::_('COM_KUNENA_LIB_STAT_TOP_THANKS');
            $top->titleName  = Text::_('COM_KUNENA_USERNAME');
            $top->titleCount = Text::_('COM_KUNENA_STAT_THANKS_YOU_RECEIVED');

            // Load the users of the list together, not one by one.
            KunenaUserHelper::loadUsers(array_map(intval(...), array_column($this->topThanks, 'id')));

            foreach ($this->topThanks as &$item) {
                $item           = clone $item;
                $item->username = KunenaUserHelper::get($item->id)->getName();
                $item->link     = KunenaUserHelper::get($item->id)->getLink(null, null, '');
                $item->percent  = round(100 * $item->count / $top->count);
            }
        }

        return \array_slice($this->topThanks, 0, $limit);
    }

    /**
     * @param   int  $limit  limit
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function loadTopTopics($limit = 0): array
    {
        $limit           = $limit ?: $this->_config->popSubjectCount;

        if ($this->topTopics === null || \count($this->topTopics) < $limit) {
            $params              = ['orderby' => 'posts DESC'];
            [, $this->topTopics] = KunenaTopicHelper::getLatestTopics(false, 0, $limit, $params);

            $top = reset($this->topTopics);

            if (!$top) {
                return [];
            }

            $top->title      = Text::_('COM_KUNENA_LIB_STAT_TOP_TOPICS');
            $top->titleName  = Text::_('COM_KUNENA_GEN_SUBJECT');
            $top->titleCount = Text::_('COM_KUNENA_USRL_POSTS');

            foreach ($this->topTopics as &$item) {
                $item          = clone $item;
                $item->count   = $item->posts;
                $item->link    = HTMLHelper::_('link', $item->getUri(), KunenaParser::parseText($item->subject), null, null, '');
                $item->percent = round(100 * $item->count / $top->posts);
            }
        }

        return \array_slice($this->topTopics, 0, $limit);
    }

    /**
     * @param   bool  $override  override
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loadUserStats($override = false): void
    {
        if ($this->showPopUserStats || $override) {
            $this->top[] = $this->loadTopPosters();

            if (!end($this->top)) {
                array_pop($this->top);
            }

            $this->top[] = $this->loadTopProfiles();

            if (!end($this->top)) {
                array_pop($this->top);
            }
        }

        if ($this->showPopThankYouStats || $override) {
            $this->top[] = $this->loadTopThankyous();

            if (!end($this->top)) {
                array_pop($this->top);
            }
        }
    }
}
