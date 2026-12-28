<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\User;

\defined('_JEXEC') or die();

use Collator;
use Exception;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Config\KunenaConfig;

/**
 * The three names of a user: the username (login), the real name (the name of the Joomla user) and the nickname (a custom
 * field of the Joomla users, chosen in the configuration). The configuration says which one is shown, and the user can choose
 * which one others see when the configuration lets the users choose.
 *
 * @since   Kunena 8.0
 */
abstract class KunenaUserName
{
    /**
     * The real name.
     *
     * @since   Kunena 8.0
     */
    public const int REALNAME = 0;

    /**
     * The username.
     *
     * @since   Kunena 8.0
     */
    public const int USERNAME = 1;

    /**
     * The nickname.
     *
     * @since   Kunena 8.0
     */
    public const int DISPLAYNAME = 2;

    /**
     * The key of the choice of a user in the parameters of the Joomla user.
     *
     * @since   Kunena 8.0
     */
    public const string PARAM = 'kunena_name';

    /**
     * The nicknames by user id.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected static array $displayNames = [];

    /**
     * The id of the custom field with the nickname, once known (0: none).
     *
     * @var     integer|null
     * @since   Kunena 8.0
     */
    protected static ?int $displayNameField = null;

    /**
     * The name which is shown of a user: the choice of the user, else the one of the configuration; a name which is empty
     * is replaced by the next one (nickname, real name, username).
     *
     * @param   KunenaUser  $user  The user.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function get(KunenaUser $user): string
    {
        $userid = (int) $user->userid;
        $type   = self::getChoice($userid) ?? self::getGlobalType();

        $candidates = [
            self::DISPLAYNAME => [self::DISPLAYNAME, self::REALNAME, self::USERNAME],
            self::REALNAME    => [self::REALNAME, self::USERNAME],
            self::USERNAME    => [self::USERNAME, self::REALNAME],
        ][$type];

        foreach ($candidates as $candidate) {
            $name = trim((string) match ($candidate) {
                self::DISPLAYNAME => self::getDisplayName($userid),
                self::REALNAME    => $user->name,
                default           => $user->username,
            });

            if ($name !== '') {
                return $name;
            }
        }

        return (string) $user->username;
    }

    /**
     * The choice of a user, or null when the user did not choose (or choosing is off).
     *
     * @param   int  $userid  The user id.
     *
     * @return  int|null
     *
     * @since   Kunena 8.0
     */
    public static function getChoice(int $userid): ?int
    {
        if (!$userid || !self::userCanChoose()) {
            return null;
        }

        $choice = KunenaUserHelper::getJoomlaParam($userid, self::PARAM);

        return $choice !== null && $choice !== '' && \in_array((int) $choice, [self::REALNAME, self::USERNAME, self::DISPLAYNAME], true) ? (int) $choice : null;
    }

    /**
     * The nickname of a user: the value of the Joomla custom field.
     *
     * @param   int  $userid  The user id.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function getDisplayName(int $userid): string
    {
        if (!$userid || !self::getDisplayNameField()) {
            return '';
        }

        if (!isset(self::$displayNames[$userid])) {
            self::preload([$userid]);
        }

        return self::$displayNames[$userid] ?? '';
    }

    /**
     * The id of the Joomla custom field with the nickname (0 when there is none).
     *
     * @return  int
     *
     * @since   Kunena 8.0
     */
    public static function getDisplayNameField(): int
    {
        if (self::$displayNameField !== null) {
            return self::$displayNameField;
        }

        $config = KunenaConfig::getInstance();
        $field  = isset($config->displayNameField) ? (int) $config->displayNameField : 0;

        // The field has to be a published field of the Joomla users: a field which was unpublished or deleted is no source.
        if ($field) {
            try {
                $db    = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__fields'))
                    ->where($db->quoteName('id') . ' = ' . $field)
                    ->where($db->quoteName('context') . ' = ' . $db->quote('com_users.user'))
                    ->where($db->quoteName('state') . ' = 1');
                $field = (int) $db->setQuery($query)->loadResult();
            } catch (Exception) {
                $field = 0;
            }
        }

        return self::$displayNameField = $field;
    }

    /**
     * The name which the configuration shows.
     *
     * @return  int  REALNAME, USERNAME or DISPLAYNAME.
     *
     * @since   Kunena 8.0
     */
    public static function getGlobalType(): int
    {
        $config = KunenaConfig::getInstance();
        $type   = isset($config->username) ? (int) $config->username : self::USERNAME;

        return \in_array($type, [self::REALNAME, self::USERNAME, self::DISPLAYNAME], true) ? $type : self::USERNAME;
    }

    /**
     * The SQL condition to find the users by the name which the forum shows of them (as get(): the choice of the user when he may
     * choose, else the setting of the forum, and the same fallbacks). A user was found by any of his names: when the forum shows the
     * real names, a part of a username (the name with which he logs in, which the forum keeps for itself) still found him, and
     * searching letter by letter gave the username of each member; the same for the real names when it shows the usernames.
     *
     * @param   string  $search     The text to look for.
     * @param   string  $alias      The alias of the table of the Joomla users in the query.
     * @param   bool    $exact      The whole name (the option "exact name" of the search of the messages), not a part of it.
     * @param   bool    $fromStart  A name which starts with the text (the option of the user list), not one which has it anywhere.
     *
     * @return  string  The condition (without AND).
     *
     * @since   Kunena 8.0
     */
    public static function getSearchCondition(string $search, string $alias = 'a', bool $exact = false, bool $fromStart = false): string
    {
        $db       = Factory::getContainer()->get(DatabaseInterface::class);
        // The backslash is the escape character of LIKE too (a name like DOMAIN\user was not found).
        $like     = $db->quote(($exact || $fromStart ? '' : '%') . $db->escape(str_replace('\\', '\\\\', $search), true) . ($exact ? '' : '%'), false);
        $username = $db->quoteName($alias . '.username');
        $name     = $db->quoteName($alias . '.name');

        // The real name, or the username when the real name is empty.
        $realName = '((TRIM(' . $name . ') <> ' . $db->quote('') . ' AND ' . $name . ' LIKE ' . $like . ')'
            . ' OR (TRIM(' . $name . ') = ' . $db->quote('') . ' AND ' . $username . ' LIKE ' . $like . '))';

        // The nickname, or the real name when the user has none.
        $displayName = $realName;

        if ($field = self::getDisplayNameField()) {
            $values = static fn (string $where): string => $db->quoteName($alias . '.id') . ' IN (SELECT ' . $db->quoteName('item_id')
                . ' FROM ' . $db->quoteName('#__fields_values') . ' WHERE ' . $db->quoteName('field_id') . ' = ' . $field
                . ' AND ' . $where . ')';

            $displayName = '(' . $values($db->quoteName('value') . ' LIKE ' . $like) . ' OR (NOT '
                . $values('TRIM(' . $db->quoteName('value') . ') <> ' . $db->quote('')) . ' AND ' . $realName . '))';
        }

        $shown = [
            self::REALNAME    => $realName,
            self::USERNAME    => $username . ' LIKE ' . $like,
            self::DISPLAYNAME => $displayName,
        ];
        $global = self::getGlobalType();

        if (!self::userCanChoose()) {
            return '(' . $shown[$global] . ')';
        }

        // The choice of the user is in the parameters of his Joomla account ({"kunena_name":1}); without one, the setting of the forum.
        $params = 'COALESCE(' . $db->quoteName($alias . '.params') . ', ' . $db->quote('') . ')';
        $chose  = static function (int $type) use ($db, $params): string {
            $patterns = ['"' . self::PARAM . '":' . $type . ',', '"' . self::PARAM . '":' . $type . '}', '"' . self::PARAM . '":"' . $type . '"'];

            return '(' . implode(' OR ', array_map(static fn ($pattern) => $params . ' LIKE ' . $db->quote('%' . $pattern . '%'), $patterns)) . ')';
        };
        $noChoice   = 'NOT (' . $chose(self::REALNAME) . ' OR ' . $chose(self::USERNAME) . ' OR ' . $chose(self::DISPLAYNAME) . ')';
        $conditions = [];

        foreach ($shown as $type => $condition) {
            $who          = $type === $global ? '(' . $chose($type) . ' OR ' . $noChoice . ')' : $chose($type);
            $conditions[] = '(' . $who . ' AND ' . $condition . ')';
        }

        return '(' . implode(' OR ', $conditions) . ')';
    }

    /**
     * Load the nicknames of users with one query.
     *
     * @param   int[]  $userids  The user ids.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function preload(array $userids): void
    {
        $field = self::getDisplayNameField();

        if (!$field) {
            return;
        }

        $userids = array_diff(array_map('intval', $userids), array_keys(self::$displayNames));

        if (!$userids) {
            return;
        }

        foreach ($userids as $id) {
            self::$displayNames[$id] = '';
        }

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select($db->quoteName(['item_id', 'value']))
                ->from($db->quoteName('#__fields_values'))
                ->where($db->quoteName('field_id') . ' = ' . $field)
                // Text, as the column: with numbers the database cannot use its index, and it read the nicknames of all the members.
                ->where($db->quoteName('item_id') . ' IN (' . implode(',', array_map(static fn (int $id): string => $db->quote((string) $id), $userids)) . ')');
            $db->setQuery($query);

            foreach ((array) $db->loadObjectList() as $row) {
                self::$displayNames[(int) $row->item_id] = trim((string) $row->value);
            }
        } catch (Exception) {
            // The names fall back to the real name.
        }
    }

    /**
     * Save the choice of a user (null for no choice).
     *
     * @param   int       $userid  The user id.
     * @param   int|null  $choice  REALNAME, USERNAME, DISPLAYNAME or null.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function setChoice(int $userid, ?int $choice): void
    {
        KunenaUserHelper::setJoomlaParam($userid, self::PARAM, $choice);
    }

    /**
     * Is the nickname the name of another member: his username, his real name or his nickname (in any case)? A user who took
     * the name of another member (an administrator) as his nickname posted under that name.
     *
     * @param   string  $nickname  The nickname.
     * @param   int     $userid    The user who wants it.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isTaken(string $nickname, int $userid): bool
    {
        // The nickname as setDisplayName() saves it (cut to 100 characters): the 100 characters of the name of another member plus
        // one more passed the check, and were saved as his name.
        $nickname = trim(preg_replace('/\s+/', ' ', strip_tags($nickname)));
        $nickname = trim(\function_exists('mb_substr') ? mb_substr($nickname, 0, 100) : substr($nickname, 0, 100));

        // The nickname which the user has already is his: somebody who registered later with it as a name kept him from every save of his
        // profile, which sends the nickname too.
        if ($nickname === '' || $nickname === trim(preg_replace('/\s+/', ' ', self::getDisplayName($userid)))) {
            return false;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__users'))
            ->where('(LOWER(' . $db->quoteName('username') . ') = LOWER(:name1) OR LOWER(' . $db->quoteName('name') . ') = LOWER(:name2))')
            ->where($db->quoteName('id') . ' <> :userid')
            ->bind(':name1', $nickname)
            ->bind(':name2', $nickname)
            ->bind(':userid', $userid, ParameterType::INTEGER);

        if ((int) $db->setQuery($query)->loadResult() > 0) {
            return true;
        }

        $field = self::getDisplayNameField();

        if (!$field) {
            return false;
        }

        $itemId = (string) $userid;
        $query  = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__fields_values'))
            ->where($db->quoteName('field_id') . ' = ' . $field)
            ->where('LOWER(' . $db->quoteName('value') . ') = LOWER(:nickname)')
            ->where($db->quoteName('item_id') . ' <> :item')
            ->bind(':nickname', $nickname)
            ->bind(':item', $itemId);

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    /**
     * Save the nickname of a user in the Joomla custom field (an empty nickname removes the value).
     *
     * @param   int     $userid    The user id.
     * @param   string  $nickname  The nickname.
     *
     * @return  bool  False when there is no field for the nickname or the value could not be saved.
     *
     * @since   Kunena 8.0
     */
    public static function setDisplayName(int $userid, string $nickname): bool
    {
        $field = self::getDisplayNameField();

        if (!$userid || !$field) {
            return false;
        }

        $nickname = trim(preg_replace('/\s+/', ' ', strip_tags($nickname)));
        $nickname = \function_exists('mb_substr') ? mb_substr($nickname, 0, 100) : substr($nickname, 0, 100);

        try {
            $db     = Factory::getContainer()->get(DatabaseInterface::class);
            $itemId = (string) $userid;
            $delete = $db->createQuery()
                ->delete($db->quoteName('#__fields_values'))
                ->where($db->quoteName('field_id') . ' = ' . $field)
                ->where($db->quoteName('item_id') . ' = :item')
                ->bind(':item', $itemId);
            $db->setQuery($delete)->execute();

            if ($nickname !== '') {
                $insert = $db->createQuery()
                    ->insert($db->quoteName('#__fields_values'))
                    ->columns($db->quoteName(['field_id', 'item_id', 'value']))
                    ->values(':field, :item, :value')
                    ->bind(':field', $field, ParameterType::INTEGER)
                    ->bind(':item', $itemId)
                    ->bind(':value', $nickname);
                $db->setQuery($insert)->execute();
            }

            self::$displayNames[$userid] = $nickname;

            return true;
        } catch (Exception) {
            return false;
        }
    }

    /**
     * May the users choose the name which others see.
     *
     * @return  bool
     *
     * @since   Kunena 8.0
     */
    public static function userCanChoose(): bool
    {
        $config = KunenaConfig::getInstance();

        return isset($config->nameUserChoice) && $config->nameUserChoice;
    }

    /**
     * The suggestions of names for a typed text: the names which start with it first, then the others, each part in alphabetical
     * order (without regard to case and accents where the collator of PHP is there), each name once.
     *
     * @param   string[]  $names   The names which the forum shows.
     * @param   string    $search  The typed text.
     *
     * @return  string[]
     *
     * @since   Kunena 8.0
     */
    public static function orderSuggestions(array $names, string $search): array
    {
        $search  = mb_strtolower(trim($search));
        $names   = array_values(array_unique(array_filter(array_map('strval', $names), static fn ($name) => $name !== '')));
        $first   = static fn (string $name): int => $search !== '' && str_starts_with(mb_strtolower($name), $search) ? 0 : 1;
        $compare = class_exists(Collator::class) ? [new Collator('root'), 'compare'] : 'strnatcasecmp';

        if (\is_array($compare)) {
            $compare[0]->setStrength(Collator::SECONDARY);
        }

        usort($names, static fn (string $a, string $b): int => ($first($a) <=> $first($b)) ?: ($compare($a, $b) ?: strcmp($a, $b)));

        return $names;
    }

    /**
     * The column of the users by which a list of the names which the forum shows can be ordered: the username or the real name, or
     * none when the shown name is the display name or a choice of each user (no column has it, and the order by the username gave
     * away the order of the usernames which the forum hides).
     *
     * @return  string|null
     *
     * @since   Kunena 8.0
     */
    public static function sortColumn(): ?string
    {
        if (self::userCanChoose()) {
            return null;
        }

        return match ((int) KunenaConfig::getInstance()->username) {
            self::USERNAME => 'username',
            self::REALNAME => 'name',
            default        => null,
        };
    }
}
