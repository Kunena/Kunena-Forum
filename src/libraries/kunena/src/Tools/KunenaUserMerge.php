<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Tools
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Tools;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Email\KunenaMailQueue;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageReporters;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Throwable;

/**
 * Moves everything of one user in the forum to another one (tool "Merge users"): his messages, topics, attachments,
 * thank-yous, votes, bookmarks, subscriptions... The first account stays (blocked when asked); its logs and the history of
 * its bans stay with it, as a record of what happened.
 *
 * The caller checks who may do it (KunenaAccountActionPolicy: never an administrator as the account which is merged).
 *
 * @since   Kunena 8.0
 */
class KunenaUserMerge
{
    /**
     * The columns which name a user, in a table where the user can be changed freely: table => columns.
     *
     * @since   Kunena 8.0
     */
    public const COLUMNS = [
        '#__kunena_announcement'     => ['created_by'],
        '#__kunena_attachments'      => ['userid'],
        '#__kunena_drafts'           => ['user_id'],
        '#__kunena_karma'            => ['userid', 'target_userid'],
        '#__kunena_messages'         => ['userid', 'modified_by'],
        '#__kunena_messages_history' => ['edited_by'],
        '#__kunena_private'          => ['author_id'],
        '#__kunena_thankyou'         => ['targetuserid'],
        '#__kunena_topics'           => ['first_post_userid', 'last_post_userid'],
        '#__kunena_warnings'         => ['user_id'],
    ];

    /**
     * The columns which name a user in a key with another column: table => [user column, other column]. A row of the first
     * user is dropped when the second one has a row for the same item already.
     *
     * @since   Kunena 8.0
     */
    public const KEYED = [
        ['#__kunena_bookmarks', 'user_id', 'message_id'],
        ['#__kunena_digest', 'user_id', 'message_id'],
        ['#__kunena_polls_users', 'userid', 'pollid'],
        ['#__kunena_private_user_map', 'user_id', 'private_id'],
        ['#__kunena_rate', 'userid', 'topic_id'],
        ['#__kunena_reactions', 'user_id', 'message_id'],
        ['#__kunena_thankyou', 'userid', 'postid'],
        ['#__kunena_thankyou_rewards', 'user_id', 'message_id'],
        ['#__kunena_user_categories', 'user_id', 'category_id'],
        ['#__kunena_user_follow', 'user_id', 'followed_id'],
        ['#__kunena_user_follow', 'followed_id', 'user_id'],
        ['#__kunena_user_ignore', 'user_id', 'ignored_id'],
        ['#__kunena_user_ignore', 'ignored_id', 'user_id'],
        ['#__kunena_user_read', 'user_id', 'topic_id'],
        ['#__kunena_user_topics', 'user_id', 'topic_id'],
    ];

    /**
     * The same for the tables of the plugin "Kunena - Inbox", which are there only when it is installed.
     *
     * @since   Kunena 8.0
     */
    public const PLUGIN_COLUMNS = [
        '#__kunena_inbox'             => ['user_id', 'sender_id'],
        '#__kunena_inbox_attachments' => ['user_id'],
    ];

    /**
     * The keyed columns of the tables of that plugin (as KEYED).
     *
     * @since   Kunena 8.0
     */
    public const PLUGIN_KEYED = [
        ['#__kunena_inbox_blocks', 'user_id', 'blocked_id'],
        ['#__kunena_inbox_blocks', 'blocked_id', 'user_id'],
    ];

    /**
     * The rows which name the same user twice after the merge, and make no sense: table => [column, column].
     *
     * @since   Kunena 8.0
     */
    public const SELF_ROWS = [
        ['#__kunena_karma', 'userid', 'target_userid'],
        ['#__kunena_thankyou', 'userid', 'targetuserid'],
        ['#__kunena_user_follow', 'user_id', 'followed_id'],
        ['#__kunena_user_ignore', 'user_id', 'ignored_id'],
    ];

    /**
     * Can the first user be merged into the second one?
     *
     * @param   int  $from  The user who is merged.
     * @param   int  $into  The user who gets everything.
     *
     * @return  string|null  The language key of the error, null when it can.
     *
     * @since   Kunena 8.0
     */
    public static function check(int $from, int $into): ?string
    {
        if ($from <= 0 || $into <= 0) {
            return 'COM_KUNENA_TOOLS_MERGE_ERROR_CHOOSE';
        }

        if ($from === $into) {
            return 'COM_KUNENA_TOOLS_MERGE_ERROR_SAME';
        }

        return null;
    }

    /**
     * The numbers of rows of the first user, by table (what the merge moves).
     *
     * @param   int  $from  The user.
     *
     * @return  array<string, int>
     *
     * @since   Kunena 8.0
     */
    public static function count(int $from): array
    {
        $db     = Factory::getContainer()->get(DatabaseInterface::class);
        $counts = [];

        foreach (self::allColumns() as [$table, $column]) {
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName($table))
                ->where($db->quoteName($column) . ' = :id')
                ->bind(':id', $from, ParameterType::INTEGER);

            try {
                $total = (int) $db->setQuery($query)->loadResult();
            } catch (Throwable) {
                $total = 0;
            }

            if ($total) {
                $counts[$table] = ($counts[$table] ?? 0) + $total;
            }
        }

        return $counts;
    }

    /**
     * Moves everything of the first user to the second one, in one transaction.
     *
     * @param   int  $from  The user who is merged.
     * @param   int  $into  The user who gets everything.
     *
     * @return  array<string, int>  By table, the rows moved.
     *
     * @since   Kunena 8.0
     *
     * @throws  Throwable  The merge failed: nothing was changed.
     */
    public static function merge(int $from, int $into): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $moved = [];

        // The topics of the first user, for the recount of their users.
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('topic_id'))
            ->from($db->quoteName('#__kunena_user_topics'))
            ->where($db->quoteName('user_id') . ' = :id')
            ->bind(':id', $from, ParameterType::INTEGER);
        $topics = array_map(intval(...), (array) $db->setQuery($query)->loadColumn());

        // The topics which the first user rated: a rating of his on a topic which the second one rated too is dropped, and the
        // rating stored with the topic kept it.
        $rated = KunenaRateHelper::topicsRatedBy($from);

        // The karma of the first user goes to the second one: the rows of the votes keep only the time of a vote (not plus or minus),
        // so no recount gives the counter back, and the points of the merged user were lost.
        $query = $db->createQuery()
            ->select($db->quoteName('karma'))
            ->from($db->quoteName('#__kunena_users'))
            ->where($db->quoteName('userid') . ' = :id')
            ->bind(':id', $from, ParameterType::INTEGER);
        $karma = (int) $db->setQuery($query)->loadResult();

        // The private messages, the notifications, the files and the blocks of the plugin Inbox: they stayed with the merged account,
        // where nobody can read them once it is blocked. Without the plugin there are no such tables.
        $tables   = array_flip(array_map(strtolower(...), (array) $db->getTableList()));
        $exists   = static fn (string $table): bool => isset($tables[strtolower($db->replacePrefix($table))]);
        $keyed    = array_merge(self::KEYED, array_filter(self::PLUGIN_KEYED, static fn (array $row): bool => $exists($row[0])));
        $columns  = self::COLUMNS + array_filter(self::PLUGIN_COLUMNS, $exists, ARRAY_FILTER_USE_KEY);
        $selfRows = $exists('#__kunena_inbox_blocks') ? array_merge(self::SELF_ROWS, [['#__kunena_inbox_blocks', 'user_id', 'blocked_id']]) : self::SELF_ROWS;

        // An account which never opened the forum has no row of Kunena yet: the karma stayed with the merged account, and a moderator was none in his profile.
        $target = KunenaUserHelper::get($into);

        if (!$target->exists()) {
            $target->save();
        }

        $db->transactionStart();

        try {
            if ($karma !== 0) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__kunena_users'))
                    ->set($db->quoteName('karma') . ' = ' . $db->quoteName('karma') . ' + :karma')
                    ->where($db->quoteName('userid') . ' = :id')
                    ->bind(':karma', $karma, ParameterType::INTEGER)
                    ->bind(':id', $into, ParameterType::INTEGER);
                $db->setQuery($query)->execute();

                // Moved, not copied: the merged account is kept and kept its points, so they counted twice (and once more with each
                // merge of it). Only when the other account got them: without its row of Kunena they stay where they are.
                if ($db->getAffectedRows() > 0) {
                    $query = $db->createQuery()
                        ->update($db->quoteName('#__kunena_users'))
                        ->set($db->quoteName('karma') . ' = 0')
                        ->where($db->quoteName('userid') . ' = :id')
                        ->bind(':id', $from, ParameterType::INTEGER);
                    $db->setQuery($query)->execute();
                }
            }

            foreach ($keyed as [$table, $column, $other]) {
                $moved[$table] = ($moved[$table] ?? 0) + self::moveKeyed($db, $table, $column, $other, $from, $into);
            }

            foreach ($columns as $table => $names) {
                foreach ($names as $column) {
                    $moved[$table] = ($moved[$table] ?? 0) + self::update($db, $table, $column, $from, $into);
                }
            }

            foreach ($selfRows as [$table, $first, $second]) {
                $query = $db->createQuery()
                    ->delete($db->quoteName($table))
                    ->where($db->quoteName($first) . ' = ' . $db->quoteName($second));
                $db->setQuery($query)->execute();
            }

            // The reports of the plugin Reports keep their reporters in a list: with both accounts in it one person counted as two, and held
            // a post alone.
            KunenaMessageReporters::merge($from, $into);

            // And the e-mails which are still to be sent.
            KunenaMailQueue::merge($from, KunenaUserHelper::get($into));

            // The reactions of the user on his own messages (one of the two reacted to a post of the other): nobody reacts to his own
            // post (KunenaMessageReactions::mayReact()), so neither the button nor the task could take them away, and they counted.
            $db->setQuery(
                'DELETE ' . $db->quoteName('r') . ' FROM ' . $db->quoteName('#__kunena_reactions', 'r')
                . ' INNER JOIN ' . $db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('r.message_id')
                . ' WHERE ' . $db->quoteName('r.user_id') . ' = ' . (int) $into . ' AND ' . $db->quoteName('m.userid') . ' = ' . (int) $into,
            )->execute();

            // The name of the author kept on his messages, cut to the size of the column as the save of a post does (a longer one undid the merge).
            $name  = mb_strcut((string) KunenaUserHelper::get($into)->getName('', false), 0, 255, 'UTF-8');
            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_messages'))
                ->set($db->quoteName('name') . ' = :name')
                ->where($db->quoteName('userid') . ' = :id')
                ->bind(':name', $name)
                ->bind(':id', $into, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            // And on his topics, for their first and their last post: they kept the name of the merged account, so the topic manager
            // found them under it, and the lists showed it once the other account was deleted.
            foreach (['first_post_userid' => 'first_post_guest_name', 'last_post_userid' => 'last_post_guest_name'] as $key => $column) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__kunena_topics'))
                    ->set($db->quoteName($column) . ' = :name')
                    ->where($db->quoteName($key) . ' = :id')
                    ->bind(':name', $name)
                    ->bind(':id', $into, ParameterType::INTEGER);
                $db->setQuery($query)->execute();
            }

            $query = $db->createQuery()
                ->delete($db->quoteName('#__kunena_sessions'))
                ->where($db->quoteName('userid') . ' = :id')
                ->bind(':id', $from, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            $db->transactionCommit();
        } catch (Throwable $e) {
            $db->transactionRollback();

            throw $e;
        }

        // The counters: the posts of the users, the thank-yous, the users of the topics.
        try {
            if ($topics !== []) {
                KunenaTopicUserHelper::recount($topics);
            }

            KunenaUserHelper::recount();
            KunenaMessageThankyouHelper::recount();
            KunenaRateHelper::recountTopics($rated);
            self::updateModerators([$from, $into]);
            KunenaCacheHelper::clear();
        } catch (Throwable) {
            // The rows are moved; the recount of the tools fixes the counters.
        }

        return array_filter($moved);
    }

    /**
     * The role of a moderator goes along with the merge, and "Moderator" of the profile follows it: it stayed "No", so the next save of the
     * user in the backend took the role away.
     *
     * @param   int[]  $userids  The users.
     *
     * @since   Kunena 8.0
     */
    private static function updateModerators(array $userids): void
    {
        $access = KunenaAccess::getInstance();
        $access->clearCache();

        foreach ($userids as $userid) {
            $user      = KunenaUserHelper::get($userid, true);
            $moderator = (int) !empty($access->getModeratorStatus($user));

            if ($user->exists() && (int) $user->moderator !== $moderator) {
                $user->moderator = $moderator;
                $user->save();
            }
        }
    }

    /**
     * All the columns which name a user: [table, column].
     *
     * @since   Kunena 8.0
     */
    public static function allColumns(): array
    {
        $columns = [];

        foreach (self::COLUMNS + self::PLUGIN_COLUMNS as $table => $names) {
            foreach ($names as $name) {
                $columns[] = [$table, $name];
            }
        }

        foreach (array_merge(self::KEYED, self::PLUGIN_KEYED) as [$table, $column]) {
            $columns[] = [$table, $column];
        }

        return $columns;
    }

    /**
     * Updates a column from one user to another.
     *
     * @param   DatabaseInterface  $db      The database.
     * @param   string             $table   The table.
     * @param   string             $column  The column.
     * @param   int                $from    The first user.
     * @param   int                $into    The second user.
     *
     * @return  int  The rows changed.
     *
     * @since   Kunena 8.0
     */
    private static function update(DatabaseInterface $db, string $table, string $column, int $from, int $into): int
    {
        $query = $db->createQuery()
            ->update($db->quoteName($table))
            ->set($db->quoteName($column) . ' = :into')
            ->where($db->quoteName($column) . ' = :from')
            ->bind(':into', $into, ParameterType::INTEGER)
            ->bind(':from', $from, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * Moves the rows of a keyed table: a row of the first user is dropped when the second one already has a row for
     * its item, the others are moved.
     *
     * @param   DatabaseInterface  $db      The database.
     * @param   string             $table   The table.
     * @param   string             $column  The column of the user.
     * @param   string             $other   The other column of the key.
     * @param   int                $from    The first user.
     * @param   int                $into    The second user.
     *
     * @return  int  The rows moved.
     *
     * @since   Kunena 8.0
     */
    private static function moveKeyed(DatabaseInterface $db, string $table, string $column, string $other, int $from, int $into): int
    {
        $query = $db->createQuery()
            ->select($db->quoteName($other))
            ->from($db->quoteName($table))
            ->where($db->quoteName($column) . ' = :into')
            ->bind(':into', $into, ParameterType::INTEGER);
        $taken = array_map(intval(...), (array) $db->setQuery($query)->loadColumn());

        // A vote of the first user in a poll where the second one voted too is dropped below: it is taken off its option too.
        // The option kept the vote, so the person behind both accounts stayed counted twice in the result of the poll. (The
        // row of a voter has his last vote only: of several votes in one poll the last one is taken off.)
        if ($table === '#__kunena_polls_users' && $taken) {
            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_polls_options', 'o'))
                ->innerJoin($db->quoteName('#__kunena_polls_users', 'f') . ' ON ' . $db->quoteName('f.pollid') . ' = ' . $db->quoteName('o.pollid') . ' AND ' . $db->quoteName('f.lastvote') . ' = ' . $db->quoteName('o.id'))
                ->innerJoin($db->quoteName('#__kunena_polls_users', 'i') . ' ON ' . $db->quoteName('i.pollid') . ' = ' . $db->quoteName('f.pollid'))
                ->set($db->quoteName('o.votes') . ' = ' . $db->quoteName('o.votes') . ' - 1')
                ->where($db->quoteName('f.userid') . ' = :from')
                ->where($db->quoteName('i.userid') . ' = :into')
                ->where($db->quoteName('o.votes') . ' > 0')
                ->bind(':from', $from, ParameterType::INTEGER)
                ->bind(':into', $into, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }

        // The row of the second user keeps what the first one had in it: the subscription, the favorite and the role of the
        // moderator. The row of the first user was dropped, so a subscription of a topic in which the second user had posted (or of a
        // category which he had marked read) was lost.
        $keep = ['#__kunena_user_topics' => ['subscribed', 'favorite'], '#__kunena_user_categories' => ['subscribed', 'role']][$table] ?? [];

        if ($keep && $taken) {
            $query = $db->createQuery()
                ->update($db->quoteName($table, 'i'))
                ->innerJoin($db->quoteName($table, 'f') . ' ON ' . $db->quoteName('f.' . $other) . ' = ' . $db->quoteName('i.' . $other))
                ->where($db->quoteName('f.' . $column) . ' = :from')
                ->where($db->quoteName('i.' . $column) . ' = :into')
                ->bind(':from', $from, ParameterType::INTEGER)
                ->bind(':into', $into, ParameterType::INTEGER);

            foreach ($keep as $value) {
                $greatest = 'GREATEST(' . $db->quoteName('i.' . $value) . ', ' . $db->quoteName('f.' . $value) . ')';

                // A subscription which waits for its e-mail (1) wins over one which had it (2, "first new post only"), as in a merge of
                // topics: the larger number stopped the e-mails of the topic.
                if ($value === 'subscribed') {
                    $greatest = 'IF(1 IN (' . $db->quoteName('i.subscribed') . ', ' . $db->quoteName('f.subscribed') . "), 1, $greatest)";
                }

                $query->set($db->quoteName('i.' . $value) . " = $greatest");
            }

            $db->setQuery($query)->execute();
        }

        foreach (array_chunk($taken, 500) as $chunk) {
            $query = $db->createQuery()
                ->delete($db->quoteName($table))
                ->where($db->quoteName($column) . ' = :from')
                ->whereIn($db->quoteName($other), $chunk)
                ->bind(':from', $from, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }

        return self::update($db, $table, $column, $from, $into);
    }
}
