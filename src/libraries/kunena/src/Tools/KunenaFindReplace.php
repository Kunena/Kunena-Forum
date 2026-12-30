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
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHistory;
use Kunena\Forum\Libraries\User\KunenaUser;
use Throwable;

/**
 * Find and replace a text in all the messages (tool "Find and replace"): a domain which changed, http:// images which must
 * be https://, an internal link after a migration. Plain text, not a pattern; each change goes to the history of the
 * message first, so an edit can be undone from there.
 *
 * @since   Kunena 8.0
 */
class KunenaFindReplace
{
    /**
     * The shortest text which can be searched.
     *
     * @since   Kunena 8.0
     */
    public const MIN_LENGTH = 3;

    /**
     * At most this many messages are changed in one run (the tool is run again for the rest).
     *
     * @since   Kunena 8.0
     */
    public const BATCH = 300;

    /**
     * So many messages are read at a time to find the text.
     *
     * @since   Kunena 8.0
     */
    private const int SLICE = 1000;

    /**
     * At most this many matches are shown.
     *
     * @since   Kunena 8.0
     */
    public const PREVIEW = 50;

    /**
     * The options from a request. "after": the next batch starts after the last message of the one before (see applyOnSite()).
     *
     * @param   array<string, mixed>  $input  The request.
     *
     * @return  array{search: string, replace: string, subjects: bool, case: bool, after: int}
     *
     * @since   Kunena 8.0
     */
    public static function options(array $input): array
    {
        return [
            'search'   => (string) ($input['search'] ?? ''),
            'replace'  => (string) ($input['replace'] ?? ''),
            'subjects' => !empty($input['subjects']),
            'case'     => !empty($input['case']),
            'after'    => max(0, (int) ($input['after'] ?? 0)),
        ];
    }

    /**
     * Can the text be searched?
     *
     * @param   array<string, mixed>  $options  The options.
     *
     * @return  string|null  The language key of the error, null when it can.
     *
     * @since   Kunena 8.0
     */
    public static function check(array $options): ?string
    {
        if (mb_strlen(trim($options['search'])) < self::MIN_LENGTH) {
            return 'COM_KUNENA_TOOLS_REPLACE_ERROR_SHORT';
        }

        if ($options['search'] === $options['replace']) {
            return 'COM_KUNENA_TOOLS_REPLACE_ERROR_SAME';
        }

        return null;
    }

    /**
     * Replaces the text.
     *
     * @param   string  $text     The text.
     * @param   string  $search   What to find.
     * @param   string  $replace  What it becomes.
     * @param   bool    $case     Is the case of the letters taken into account?
     *
     * @return  array{0: string, 1: int}  The new text and the number of replacements.
     *
     * @since   Kunena 8.0
     */
    public static function replace(string $text, string $search, string $replace, bool $case): array
    {
        if ($search === '') {
            return [$text, 0];
        }

        $count = 0;

        if ($case) {
            $new = str_replace($search, $replace, $text, $count);
        } else {
            $new = preg_replace('/' . preg_quote($search, '/') . '/iu', str_replace(['\\', '$'], ['\\\\', '\\$'], $replace), $text, -1, $count) ?? $text;
        }

        return [$new, $count];
    }

    /**
     * A short part of the text around the first match.
     *
     * @param   string  $text    The text.
     * @param   string  $search  What to find.
     * @param   bool    $case    Is the case taken into account?
     * @param   int     $around  The characters before and after.
     *
     * @since   Kunena 8.0
     */
    public static function snippet(string $text, string $search, bool $case, int $around = 60): string
    {
        $pos = $case ? mb_strpos($text, $search) : mb_stripos($text, $search);

        if ($pos === false) {
            return mb_substr($text, 0, 2 * $around);
        }

        $start = max(0, $pos - $around);
        $part  = mb_substr($text, $start, mb_strlen($search) + 2 * $around);

        return ($start > 0 ? '…' : '') . $part . ($start + mb_strlen($part) < mb_strlen($text) ? '…' : '');
    }

    /**
     * The messages which contain the text: the first ones with a preview, and their number.
     *
     * @param   array<string, mixed>  $options  The options.
     *
     * @return  array{total: int, items: array}
     *
     * @since   Kunena 8.0
     */
    public static function findOnSite(array $options): array
    {
        $ids   = self::matchingIds($options);
        $items = [];

        foreach (\array_slice($ids, 0, self::PREVIEW) as $id) {
            $row = self::row($id);

            if (!$row) {
                continue;
            }

            [, $count]      = self::replace((string) $row['message'], $options['search'], $options['replace'], $options['case']);
            [$subject, $sc] = $options['subjects'] ? self::replace((string) $row['subject'], $options['search'], $options['replace'], $options['case']) : [$row['subject'], 0];

            // The same part of the text before and after: the change applied to the part shown.
            $before = self::snippet((string) $row['message'], $options['search'], $options['case']);

            $items[] = [
                'id'         => (int) $row['id'],
                'thread'     => (int) $row['thread'],
                'catid'      => (int) $row['catid'],
                'subject'    => (string) $row['subject'],
                'newSubject' => (string) $subject,
                'before'     => $before,
                'after'      => self::replace($before, $options['search'], $options['replace'], $options['case'])[0],
                'count'      => $count + $sc,
            ];
        }

        return ['total' => \count($ids), 'items' => $items];
    }

    /**
     * Replaces the text in the messages, at most BATCH of them: the old text goes to the history of each message first.
     *
     * @param   array<string, mixed>  $options  The options.
     * @param   KunenaUser            $editor   Who changes them.
     *
     * @return  array{changed: int, empty: int, failed: int, left: int, last: int}  The messages kept because they would be empty, and the last
     *          message of the batch: the next one starts after it.
     *
     * @since   Kunena 8.0
     */
    public static function applyOnSite(array $options, KunenaUser $editor): array
    {
        $db      = Factory::getContainer()->get('DatabaseDriver');
        $ids     = self::matchingIds($options);
        $batch   = \array_slice($ids, 0, self::BATCH);
        $topics  = [];
        $titled  = [];
        $done    = [];
        $changed = 0;
        $empty   = 0;
        $failed  = 0;
        $now     = time();
        $reason  = 'Find and replace';

        foreach ($batch as $id) {
            $row = self::row($id);

            if (!$row) {
                continue;
            }

            [$text, $count]     = self::replace((string) $row['message'], $options['search'], $options['replace'], $options['case']);
            [$subject, $count2] = $options['subjects'] ? self::replace((string) $row['subject'], $options['search'], $options['replace'], $options['case']) : [(string) $row['subject'], 0];

            if ($text === (string) $row['message'] && $subject === (string) $row['subject']) {
                continue;
            }

            // Not a message which would lose its whole text or subject (a post which is only the text, replaced by nothing): the
            // forum refuses to save such a message, so nobody could approve it, move it to the trash or restore it any more.
            if (($count && trim($text) === '') || ($count2 && trim($subject) === '')) {
                $empty++;

                continue;
            }

            // One message whole or not at all: its version, its text and its subject. A subject which became too long for its column
            // was refused after the text was changed and the version recorded: the message had the new text with the old subject,
            // no editor, and its topic was not updated.
            $db->transactionStart();

            try {
                $message                  = KunenaMessageHelper::get($id);
                $message->subject         = $subject;
                $message->message         = $text;
                $message->modified_time   = $now;
                $message->modified_reason = $reason;
                KunenaMessageHistory::record($message, ['subject' => (string) $row['subject'], 'message' => (string) $row['message']], $editor);

                $editorId = (int) $editor->userid;
                $query    = $db->createQuery()
                    ->update($db->quoteName('#__kunena_messages_text'))
                    ->set($db->quoteName('message') . ' = :message')
                    ->where($db->quoteName('mesid') . ' = :id')
                    ->bind(':message', $text)
                    ->bind(':id', $id, ParameterType::INTEGER);
                $db->setQuery($query)->execute();

                $query = $db->createQuery()
                    ->update($db->quoteName('#__kunena_messages'))
                    ->set($db->quoteName('subject') . ' = :subject')
                    ->set($db->quoteName('modified_by') . ' = :by')
                    ->set($db->quoteName('modified_time') . ' = :time')
                    ->set($db->quoteName('modified_reason') . ' = :reason')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':subject', $subject)
                    ->bind(':by', $editorId, ParameterType::INTEGER)
                    ->bind(':time', $now, ParameterType::INTEGER)
                    ->bind(':reason', $reason)
                    ->bind(':id', $id, ParameterType::INTEGER);
                $db->setQuery($query)->execute();
                $db->transactionCommit();

                $changed++;
                $done[]                       = $id;
                $topics[(int) $row['thread']] = (int) $row['thread'];

                if ($subject !== (string) $row['subject']) {
                    $titled[] = $id;
                }
            } catch (Throwable) {
                $db->transactionRollback();
                KunenaMessageHelper::cleanup();
                // The others are still changed, and the page tells how many were not: it said nothing, and the text stayed in those posts.
                $failed++;
            }
        }

        // The topics of the changed messages keep the text of their first and last post, and the title (see replaceTitles): the
        // lists, the feeds and the topic page showed the old text (a spam link which was replaced), and the subjects were compared
        // without the case and the accents ("kunena" was "Kunena"), in every topic of the forum.
        if ($topics !== []) {
            $list    = implode(',', $topics);
            $queries = [
                'UPDATE #__kunena_topics AS t INNER JOIN #__kunena_messages_text AS x ON x.mesid = t.first_post_id SET t.first_post_message = x.message WHERE t.id IN (' . $list . ')',
                'UPDATE #__kunena_topics AS t INNER JOIN #__kunena_messages_text AS x ON x.mesid = t.last_post_id SET t.last_post_message = x.message WHERE t.id IN (' . $list . ')',
            ];

            foreach ($queries as $query) {
                try {
                    $db->setQuery($query)->execute();
                } catch (Throwable) {
                    // The messages are changed.
                }
            }
        }

        self::replaceTitles($titled, $options);

        // The search of the site (Smart Search) has the new text too: it still found the old one, and showed it in its results.
        try {
            KunenaMessageHelper::indexAgain($done);
        } catch (Throwable) {
            // The messages are changed: the index of the search can be made again in Smart Search.
        }

        KunenaCacheHelper::clear();

        // The messages after this batch: a replacement which contains the text still matches ("example.com" by
        // "www.example.com"), so the next batch took the same messages again (www.www.) and never reached the others.
        return ['changed' => $changed, 'empty' => $empty, 'failed' => $failed, 'left' => \count($ids) - \count($batch), 'last' => $batch !== [] ? (int) end($batch) : (int) $options['after']];
    }

    /**
     * The ids of the messages which contain the text (the database finds without the case, PHP checks the case when asked).
     *
     * @param   array<string, mixed>  $options  The options.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    private static function matchingIds(array $options): array
    {
        if (self::check($options) !== null) {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $like  = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $options['search']) . '%';

        // Each condition whole, joined with OR: a condition glued after another (":like1" . '...') is no SQL to PhpStorm.
        $match = [$db->quoteName('t.message') . ' LIKE :like1'];
        $after = (int) $options['after'];

        if ($options['subjects']) {
            $match[] = $db->quoteName('m.subject') . ' LIKE :like2';
        }

        $query = $db->createQuery()
            ->select([$db->quoteName('m.id'), $db->quoteName('m.subject'), $db->quoteName('t.message')])
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('t.mesid') . ' = ' . $db->quoteName('m.id'))
            ->where('(' . implode(' OR ', $match) . ')')
            ->where($db->quoteName('m.id') . ' > :after')
            ->bind(':like1', $like)
            ->bind(':after', $after, ParameterType::INTEGER)
            ->order($db->quoteName('m.id'));

        if ($options['subjects']) {
            $query->bind(':like2', $like);
        }

        $ids = [];

        // A part at a time: the texts of all matches at once (a common word on a big forum) needed more memory than PHP has.
        do {
            $rows = (array) $db->setQuery($query, 0, self::SLICE)->loadAssocList();

            foreach ($rows as $row) {
                $after = (int) $row['id'];

                // Only a message which changes: without the case "kunena" by "Kunena" also matches the posts which are right already, and
                // those were marked as edited by the administrator.
                if (
                    self::replace((string) $row['message'], $options['search'], $options['replace'], $options['case'])[0] !== (string) $row['message']
                    || ($options['subjects'] && self::replace((string) $row['subject'], $options['search'], $options['replace'], $options['case'])[0] !== (string) $row['subject'])
                ) {
                    $ids[] = $after;
                }
            }
        } while (\count($rows) === self::SLICE);

        return $ids;
    }

    /**
     * A message with its text.
     *
     * @param   int  $id  The message.
     *
     * @since   Kunena 8.0
     */
    private static function row(int $id): ?array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['m.id', 'm.thread', 'm.catid', 'm.subject', 't.message']))
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('t.mesid') . ' = ' . $db->quoteName('m.id'))
            ->where($db->quoteName('m.id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadAssoc() ?: null;
    }

    /**
     * Replaces the text in the titles of the topics whose first post has a new subject. In the title itself: a moderator gives a topic a title
     * of its own ("Moderate", a split), and the subject of the first post was written over it, in every topic with a changed message.
     *
     * @param   int[]                 $ids      The messages whose subject is changed.
     * @param   array<string, mixed>  $options  The options.
     *
     * @since   Kunena 8.0
     */
    private static function replaceTitles(array $ids, array $options): void
    {
        if ($ids === []) {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        try {
            $query = $db->createQuery()
                ->select($db->quoteName(['t.id', 't.subject']))
                ->from($db->quoteName('#__kunena_topics', 't'))
                ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.first_post_id') . ' AND ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('t.id'))
                ->whereIn($db->quoteName('m.id'), $ids);

            foreach ($db->setQuery($query)->loadObjectList() as $topic) {
                [$title, $count] = self::replace((string) $topic->subject, $options['search'], $options['replace'], $options['case']);

                if (!$count || trim($title) === '') {
                    continue;
                }

                // A title which became longer than its column was refused, and the titles of all topics after it stayed the old ones.
                $title = mb_strcut($title, 0, 255, 'UTF-8');
                $id    = (int) $topic->id;
                $query = $db->createQuery()
                    ->update($db->quoteName('#__kunena_topics'))
                    ->set($db->quoteName('subject') . ' = :subject')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':subject', $title)
                    ->bind(':id', $id, ParameterType::INTEGER);
                $db->setQuery($query)->execute();
            }
        } catch (Throwable) {
            // The messages are changed.
        }
    }
}
