<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Forum.Message
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Message;

\defined('_JEXEC') or die();

/**
 * The condition of the search "messages of this user".
 *
 * The search compared the name which is stored in the message (m.name) with the typed name. That column is text typed at the
 * time of the post: a guest was able to type the name of a member (before the names of accounts were refused), so the messages of
 * the guest showed up as the messages of the member, and a member who was renamed was not found by the new name.
 *
 * The messages of a member are found by the user id of the account (found by the login name, the name of the account or, in
 * Kunena 8.0, the nickname of the custom field), the messages of a guest (user id 0) by the name which was typed, unless that
 * name is one of an account: such a message was written by a guest who signed with a name which is not theirs.
 *
 * In Kunena 8.0 the search of the messages gives the accounts (KunenaUserName::getSearchCondition()): only the name which the
 * forum shows of a member finds him, not a name which it keeps for itself.
 *
 * @since   Kunena 7.1
 */
abstract class KunenaSearchUserFilter
{
    /**
     * @param   string  $like           The quoted LIKE operand, e.g. '%jelle%' (already escaped for the database).
     * @param   int     $nicknameField  The id of the custom field of the nicknames (KunenaUserName), 0 for none.
     * @param   string  $prefix         The prefix of the tables.
     * @param   string|null  $accounts  The condition which finds the accounts (alias su of the users table), e.g. the one of
     *                                  KunenaUserName::getSearchCondition(): the accounts whose shown name matches. Without it
     *                                  an account is found by any of its names, also by the ones which the forum keeps for
     *                                  itself (the login name when it shows the real names).
     *
     * @return  string  A condition for the alias m of the messages table.
     *
     * @since   Kunena 7.1
     */
    public static function condition(string $like, int $nicknameField = 0, string $prefix = '#__', ?string $accounts = null): string
    {
        $users = $prefix . 'users';

        if ($accounts === null) {
            $accounts = 'su.name LIKE ' . $like . ' OR su.username LIKE ' . $like;

            if ($nicknameField > 0) {
                $accounts .= ' OR su.id IN (SELECT fv.item_id FROM ' . $prefix . 'fields_values AS fv WHERE fv.field_id = ' . $nicknameField
                    . ' AND fv.value LIKE ' . $like . ')';
            }
        }

        return '(m.userid IN (SELECT su.id FROM ' . $users . ' AS su WHERE ' . $accounts . ')'
            // The stored name of a guest, and of an account which was deleted: the page shows it, and the search found none of his posts.
            // The name first: the account is looked up only for the posts which have it.
            . ' OR (m.name LIKE ' . $like . ' AND (m.userid = 0 OR NOT EXISTS (SELECT 1 FROM ' . $users . ' AS du WHERE du.id = m.userid))'
            . ' AND NOT EXISTS (SELECT 1 FROM ' . $users . ' AS gu WHERE gu.name = m.name OR gu.username = m.name)))';
    }
}
