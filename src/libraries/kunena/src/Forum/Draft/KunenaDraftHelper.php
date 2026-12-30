<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Draft
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Draft;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;

/**
 * Drafts: messages a user has saved to finish and post later.
 *
 * A draft keeps the posted form fields as JSON, so that it can be loaded back into the editor exactly like
 * the fields of a post which failed. The subject and message are also stored in their own columns for the list.
 *
 * @since   Kunena 8.0
 */
abstract class KunenaDraftHelper
{
    /**
     * Maximum number of drafts a user can keep.
     *
     * @since   Kunena 8.0
     */
    public const int MAX_DRAFTS = 50;

    /**
     * The most characters of the text of a draft.
     *
     * @since   Kunena 8.0
     */
    public const int MAX_LENGTH = 200000;

    /**
     * Form fields which are kept in a draft (values are the defaults the editor needs).
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected static mixed $defaults = [
        'catid'             => 0,
        'name'              => '',
        'email'             => null,
        'subject'           => '',
        'message'           => '',
        'modified_reason'   => '',
        'icon_id'           => null,
        'anonymous'         => 0,
        'poll_title'        => '',
        'poll_options'      => [],
        'poll_time_to_live' => 0,
        'poll_removed'      => 0,
        'subscribe'         => 0,
        'private'           => '',
        'rating'            => 0,
        'params'            => '',
        'quote'             => 0,
        'scheduled_time'    => '',
        'topic_tags'        => null,
        'topic_language'    => '',
        'files'             => [],
        'private_files'     => [],
    ];

    /**
     * Count the drafts of the user.
     *
     * @param   int  $userid  Owner of the drafts.
     *
     * @since   Kunena 8.0
     */
    public static function count(int $userid): int
    {
        if ($userid < 1) {
            return 0;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_drafts'))
            ->where($db->quoteName('user_id') . ' = :userid')
            ->bind(':userid', $userid, ParameterType::INTEGER);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * Delete a draft of the user.
     *
     * @param   int  $id      Draft id.
     * @param   int  $userid  Owner of the draft.
     *
     * @return  boolean  True if a draft was deleted.
     *
     * @since   Kunena 8.0
     */
    public static function delete(int $id, int $userid): bool
    {
        if ($id < 1 || $userid < 1) {
            return false;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->delete($db->quoteName('#__kunena_drafts'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('user_id') . ' = :userid')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':userid', $userid, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        return $db->getAffectedRows() > 0;
    }

    /**
     * The fields of a draft for its form, as a post which was refused gives them (com_kunena.postfields): with the message which an edit
     * changes (mesid), or the topic of a reply (_topic, 0 for a new topic).
     *
     * @param   int  $id         Draft id.
     * @param   int  $userid     Owner of the draft.
     * @param   int  $messageId  The message which is edited, 0 for a new topic and a reply.
     *
     * @return  array|null  Null when the user has no such draft for that form.
     *
     * @since   Kunena 8.0
     */
    public static function getFormFields(int $id, int $userid, int $messageId = 0): ?array
    {
        $draft = self::get($id, $userid);

        if (!$draft || (int) $draft->message_id !== $messageId) {
            return null;
        }

        if ($messageId) {
            return ['mesid' => $messageId] + (array) $draft->fields;
        }

        // The topic where the post replied to is now: after a merge or a split it is another one than the topic of the draft, and the form of
        // the reply, which takes only the fields of its own topic, was empty (and saving it overwrote the draft).
        $topicId = $draft->parent_id ? ((int) KunenaMessageHelper::get((int) $draft->parent_id)->thread ?: (int) $draft->topic_id) : 0;

        return (array) $draft->fields + ['_topic' => $topicId];
    }

    /**
     * Get a draft of the user.
     *
     * @param   int  $id      Draft id.
     * @param   int  $userid  Owner of the draft.
     *
     * @return  object|null  The draft row with the form fields decoded into $draft->fields, or null.
     *
     * @since   Kunena 8.0
     */
    public static function get(int $id, int $userid): ?object
    {
        if ($id < 1 || $userid < 1) {
            return null;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__kunena_drafts'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('user_id') . ' = :userid')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':userid', $userid, ParameterType::INTEGER);
        $draft = $db->setQuery($query)->loadObject();

        if (!$draft) {
            return null;
        }

        $fields        = json_decode((string) $draft->fields, true);
        $draft->fields = array_intersect_key(\is_array($fields) ? $fields : [], static::$defaults) + static::$defaults;

        return $draft;
    }

    /**
     * The uploads which drafts hold: the files of their forms, and those which are inserted in their texts. They wait for their message as
     * long as the draft is there, so the clean-ups of the pending uploads leave them.
     *
     * @param   int  $userid  The owner of the drafts, 0 for all users.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function getHeldAttachments(int $userid = 0): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('fields'))
            ->from($db->quoteName('#__kunena_drafts'))
            ->where('(' . $db->quoteName('fields') . ' LIKE ' . $db->quote('%[attachment=%') . ' OR ('
                . $db->quoteName('fields') . ' LIKE ' . $db->quote('%"files":[%') . ' AND ' . $db->quoteName('fields') . ' NOT LIKE ' . $db->quote('%"files":[]%') . '))');

        if ($userid) {
            $query->where($db->quoteName('user_id') . ' = :userid')->bind(':userid', $userid, ParameterType::INTEGER);
        }

        $ids = [];

        foreach ((array) $db->setQuery($query)->loadColumn() as $json) {
            $fields = (array) json_decode((string) $json, true);

            foreach (['message', 'private'] as $name) {
                $text = $fields[$name] ?? '';
                $ids  = array_merge($ids, KunenaMessage::getAttachmentIdsInText(\is_string($text) ? $text : ''));
            }

            $ids = array_merge($ids, array_map(intval(...), array_filter((array) ($fields['files'] ?? []), is_scalar(...))));
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Get the drafts of the user, the most recently changed first.
     *
     * @param   int  $userid  Owner of the drafts.
     *
     * @since   Kunena 8.0
     */
    public static function getAll(int $userid): array
    {
        if ($userid < 1) {
            return [];
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'catid', 'parent_id', 'topic_id', 'message_id', 'subject', 'message', 'fields', 'created_time', 'modified_time']))
            ->from($db->quoteName('#__kunena_drafts'))
            ->where($db->quoteName('user_id') . ' = :userid')
            ->order($db->quoteName('modified_time') . ' DESC')
            ->bind(':userid', $userid, ParameterType::INTEGER);

        $query->setLimit(static::MAX_DRAFTS, 0);
        $drafts = (array) $db->setQuery($query)->loadObjectList();

        // The private text is one of the fields: the list shows it with the text, for a draft which cannot be opened any more.
        foreach ($drafts as $draft) {
            $private        = json_decode((string) $draft->fields, true)['private'] ?? '';
            $draft->private = \is_string($private) ? $private : '';
            unset($draft->fields);
        }

        return $drafts;
    }

    /**
     * Save a draft, a new one or an update of an existing draft of the user.
     *
     * @param   int    $userid    Owner of the draft.
     * @param   array  $fields    Posted form fields.
     * @param   int    $parentId  Message which is replied to (0 for a new topic).
     * @param   int    $topicId   Topic which is replied to (0 for a new topic).
     * @param   int    $draftId   Existing draft to update (0 creates a new draft).
     * @param   int    $messageId Message which is being edited (0 if the draft is not an edit).
     *
     * @return  int  Id of the draft, or 0 if it was not possible to save it.
     *
     * @since   Kunena 8.0
     */
    public static function save(int $userid, array $fields, int $parentId = 0, int $topicId = 0, int $draftId = 0, int $messageId = 0): int
    {
        if ($userid < 1) {
            return 0;
        }

        $fields  = array_intersect_key($fields, static::$defaults) + static::$defaults;
        $subject = mb_substr(trim((string) $fields['subject']), 0, 255);
        // The text has a limit (more than any message): a user has up to MAX_DRAFTS drafts and the text is kept twice.
        $fields['message'] = mb_substr((string) $fields['message'], 0, static::MAX_LENGTH);

        // The other fields too (they are kept in the column of the fields): the private part as the text, the short fields as a
        // subject, the poll with at most 100 options. Only the text had a limit, so a private part of megabytes was kept in each of
        // the drafts of a user, and one over the size of the column ended in an error of the database shown to the user.
        $fields['private'] = mb_substr((string) $fields['private'], 0, static::MAX_LENGTH);

        foreach (['subject', 'name', 'email', 'modified_reason', 'poll_title', 'poll_time_to_live', 'params'] as $name) {
            if (\is_scalar($fields[$name])) {
                $fields[$name] = mb_substr((string) $fields[$name], 0, 255);
            }
        }

        $fields['poll_options'] = array_map(
            static fn ($option): string => mb_substr(\is_scalar($option) ? (string) $option : '', 0, 255),
            \array_slice((array) $fields['poll_options'], 0, 100, true),
        );

        // The uploads of the form, also those which are not inserted in the text: the draft did not have them, and the post was sent without.
        $fields['files'] = \array_slice(array_values(array_filter(array_map(intval(...), array_filter((array) $fields['files'], is_scalar(...))))), 0, 100);

        $message           = $fields['message'];
        $catid             = (int) $fields['catid'];
        $json              = json_encode($fields, JSON_INVALID_UTF8_SUBSTITUTE);
        $now               = time();
        $db                = Factory::getContainer()->get(DatabaseInterface::class);

        if ($draftId && static::get($draftId, $userid)) {
            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_drafts'))
                ->set($db->quoteName('catid') . ' = :catid')
                ->set($db->quoteName('parent_id') . ' = :parent')
                ->set($db->quoteName('topic_id') . ' = :topic')
                ->set($db->quoteName('message_id') . ' = :mesid')
                ->set($db->quoteName('subject') . ' = :subject')
                ->set($db->quoteName('message') . ' = :message')
                ->set($db->quoteName('fields') . ' = :fields')
                ->set($db->quoteName('modified_time') . ' = :modified')
                ->where($db->quoteName('id') . ' = :id')
                ->where($db->quoteName('user_id') . ' = :userid')
                ->bind(':catid', $catid, ParameterType::INTEGER)
                ->bind(':parent', $parentId, ParameterType::INTEGER)
                ->bind(':topic', $topicId, ParameterType::INTEGER)
                ->bind(':mesid', $messageId, ParameterType::INTEGER)
                ->bind(':subject', $subject)
                ->bind(':message', $message)
                ->bind(':fields', $json)
                ->bind(':modified', $now, ParameterType::INTEGER)
                ->bind(':id', $draftId, ParameterType::INTEGER)
                ->bind(':userid', $userid, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            return $draftId;
        }

        if (static::count($userid) >= static::MAX_DRAFTS) {
            return 0;
        }

        $query = $db->createQuery()
            ->insert($db->quoteName('#__kunena_drafts'))
            ->columns($db->quoteName(['user_id', 'catid', 'parent_id', 'topic_id', 'message_id', 'subject', 'message', 'fields', 'created_time', 'modified_time']))
            ->values(':userid, :catid, :parent, :topic, :mesid, :subject, :message, :fields, :created, :modified')
            ->bind(':userid', $userid, ParameterType::INTEGER)
            ->bind(':catid', $catid, ParameterType::INTEGER)
            ->bind(':parent', $parentId, ParameterType::INTEGER)
            ->bind(':topic', $topicId, ParameterType::INTEGER)
            ->bind(':mesid', $messageId, ParameterType::INTEGER)
            ->bind(':subject', $subject)
            ->bind(':message', $message)
            ->bind(':fields', $json)
            ->bind(':created', $now, ParameterType::INTEGER)
            ->bind(':modified', $now, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        return (int) $db->insertid();
    }
}
