<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Forum.Announcement
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Announcement;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Route\KunenaRoute;

/**
 * Class AnnouncementHelper
 *
 * @since   Kunena 1.0
 */
abstract class KunenaAnnouncementHelper
{
    /**
     * @var     KunenaAnnouncement[]
     * @since   Kunena 6.0
     */
    public static mixed $_instances = null;

    /**
     * The rows of the last query, by the filter: the start and the rows.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected static array $rows = [];

    /**
     * Free up memory by cleaning up all cached items.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public static function cleanup(): void
    {
        self::$_instances = [];
    }

    /**
     * Returns the global Announcement object, only creating it if it doesn't already exist.
     *
     * @param   KunenaAnnouncement|int|null  $identifier  Announcement to load - Can be only an integer.
     * @param   bool                         $reload      reload
     *
     * @return  KunenaAnnouncement
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function get($identifier = null, $reload = false)
    {
        if ($identifier instanceof KunenaAnnouncement) {
            return $identifier;
        }

        if (!is_numeric($identifier)) {
            return new KunenaAnnouncement();
        }

        $id = \intval($identifier);

        if (empty(self::$_instances[$id])) {
            self::$_instances[$id] = new KunenaAnnouncement(['id' => $id]);
            self::$_instances[$id]->load();
        } elseif ($reload) {
            self::$_instances[$id]->load();
        }

        return self::$_instances[$id];
    }

    /**
     * Get Announcements
     *
     * @param   int   $start   start
     * @param   int   $limit   limit
     * @param   bool  $filter  filter
     *
     * @return  KunenaAnnouncement[]
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getAnnouncements($start = 0, $limit = 1, $filter = true): array
    {
        $db      = Factory::getContainer()->get('DatabaseDriver');
        $nowDate = $db->quote(Factory::getDate()->toSql());

        if ($filter) {
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__kunena_announcement'))
                ->where($db->quoteName('published') . ' = 1')
                ->Where('(' . $db->quoteName('publish_up') . ' = ' . $db->quote('1000-01-01 00:00:00') . ' OR ' . $db->quoteName('publish_up') . ' <= ' . $nowDate . ')')
                ->Where('(' . $db->quoteName('publish_down') . ' =' . $db->quote('1000-01-01 00:00:00') . ' OR ' . $db->quoteName('publish_down') . ' >= ' . $nowDate . ')')
                ->order($db->quoteName('id') . ' DESC');
        } else {
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__kunena_announcement'))
                ->order($db->quoteName('id') . ' DESC');
        }

        $key = (int) $filter;

        // The rows of an earlier query of this request can answer a smaller one (the list of the announcements and the one
        // of the banner), so the table is not asked twice.
        if (isset(self::$rows[$key]) && $start >= self::$rows[$key]['start'] && $start + $limit <= self::$rows[$key]['start'] + \count(self::$rows[$key]['rows'])) {
            $results = \array_slice(self::$rows[$key]['rows'], $start - self::$rows[$key]['start'], $limit);
        } else {
            $query->setLimit($limit, $start);
            $db->setQuery($query);

            $results = [];

            try {
                $results = (array) $db->loadAssocList();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            self::$rows[$key] = ['start' => $start, 'rows' => $results];
        }

        self::$_instances = [];
        $list             = [];

        foreach ($results as $announcement) {
            if (isset(self::$_instances[$announcement['id']])) {
                continue;
            }

            $instance = new KunenaAnnouncement($announcement);
            $instance->exists(true);
            self::$_instances[$instance->id]  = $instance;
            $list[]                           = $instance;
        }

        unset($results);

        return $list;
    }

    /**
     * The announcement of the banner: the one the admin chose in the list, when it can be seen, else the newest.
     *
     * @return  KunenaAnnouncement|null
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function getBanner(): ?KunenaAnnouncement
    {
        $chosen = (int) KunenaConfig::getInstance()->bannerAnnouncement;
        $items  = self::getAnnouncements(0, $chosen ? 100 : 1);

        if (!$items) {
            return null;
        }

        foreach ($chosen ? $items : [] as $item) {
            if ((int) $item->id === $chosen) {
                return $item;
            }
        }

        return reset($items);
    }

    /**
     * Get Count
     *
     * @param   bool  $filter  filter
     *
     * @return  integer
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getCount($filter = true): int
    {
        $db       = Factory::getContainer()->get('DatabaseDriver');
        $nullDate = $db->quote('1000-01-01 00:00:00');
        $nowDate  = $db->quote(Factory::getDate()->toSql());

        if ($filter) {
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__kunena_announcement'))
                ->where($db->quoteName('published') . ' = 1')
                ->andWhere($db->quoteName('publish_up') . '  = ' . $nullDate . ' OR ' . $db->quoteName('publish_up') . ' <= ' . $nowDate)
                ->andWhere($db->quoteName('publish_down') . ' = ' . $nullDate . ' OR ' . $db->quoteName('publish_down') . ' >= ' . $nowDate)
                ->order('id DESC');
        } else {
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__kunena_announcement'))
                ->order($db->quoteName('id') . ' DESC');
        }

        $db->setQuery($query);

        $total = 0;

        try {
            $total = (int) $db->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $total;
    }

    /**
     * Get uri
     *
     * @param   string  $layout  layout
     *
     * @return  Uri
     *
     * @since   Kunena 6.0
     */
    public static function getUri($layout = null): Uri
    {
        $uri = new Uri('index.php?option=com_kunena&view=announcement');

        if ($layout) {
            $uri->setVar('layout', $layout);
        }

        return $uri;
    }

    /**
     * Get url
     *
     * @param   string|null  $layout  layout
     * @param   bool         $xhtml   xhtml
     *
     * @return string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function getUrl($layout = null, $xhtml = true): string
    {
        $uri = self::getUri($layout);

        return KunenaRoute::_($uri, $xhtml);
    }

    /**
     * Can the announcement be seen now (it is published and inside its dates)?
     *
     * @param   int  $id  The id of the announcement.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function isVisible(int $id): bool
    {
        foreach (self::getAnnouncements(0, 100) as $item) {
            if ((int) $item->id === $id) {
                return true;
            }
        }

        return false;
    }
}
