<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Inbox
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Kunena\Inbox\Helper;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\Route\KunenaRoute;

/**
 * The private messages of the forum: the inbox in the profile of the user.
 *
 * @since   Kunena 8.0
 */
class KunenaPrivateInbox extends KunenaPrivate
{
    /**
     * @param   Registry  $params  The parameters of the plugin.
     *
     * @since   Kunena 8.0
     */
    public function __construct(Registry $params)
    {
        $this->params = $params;
    }

    /**
     * The number of unread entries. A page which shows it for its own user (the menu of the forum, or of the template of the
     * site) also gets the live notices of new entries.
     *
     * @param   int  $userid  The user.
     *
     * @since   Kunena 8.0
     */
    public function getUnreadCount(int $userid): int
    {
        InboxToast::attach($userid, $this->params);

        return InboxHelper::unreadCount($userid);
    }

    /**
     * @param   string  $text  The text of the link.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public function getInboxLink(string $text)
    {
        if (!$text) {
            $text = Text::_('COM_KUNENA_PMS_INBOX');
        }

        return '<a href="' . $this->getInboxURL() . '" rel="follow">' . $text . '</a>';
    }

    /**
     * @return  boolean|string
     *
     * @since   Kunena 8.0
     */
    public function getInboxURL()
    {
        return KunenaRoute::_('index.php?option=com_kunena&view=inbox');
    }

    /**
     * The link of the message button: the form for a new message in the inbox of the user.
     *
     * @param   int  $userid  The recipient.
     *
     * @since   Kunena 8.0
     */
    protected function getURL(int $userid): string
    {
        if (!$this->params->get('private', 1)) {
            return '';
        }

        return (string) KunenaRoute::_('index.php?option=com_kunena&view=inbox&inboxto=' . $userid);
    }

    /**
     * @param   KunenaMessage  $message  The message which causes the notification.
     * @param   string         $type     subscription, moderation, follow, mention or thanks.
     * @param   int[]          $userids  The users who get the notification.
     * @param   int            $senderId The user who causes it.
     * @param   string            $text      What the user wrote with it (a report).
     *
     * @return  int[]  The users who do not want the e-mail.
     *
     * @since   Kunena 8.0
     */
    public function notify(KunenaMessage $message, string $type, array $userids, int $senderId = 0, string $text = ''): array
    {
        // Without the notifications of the inbox the e-mails are for everybody, but a block still counts: its list is shown all the same, and the
        // blocked user's mentions were sent.
        $keeps = $this->keepsNotifications();

        if ($keeps) {
            InboxHelper::addNotification($message, $type, $userids, $this->params, $senderId, $text);
        }

        // No e-mail either of a mention or a thank you of a user whom he blocked: the inbox left it out, the e-mail was sent all the
        // same (the block "gives no notifications of mentions").
        $author = $senderId ?: (int) $message->userid;

        return array_values(array_filter(
            array_map(intval(...), $userids),
            fn (int $userid): bool => ($keeps && !InboxHelper::wantsEmail($userid, $this->params))
                || (\in_array($type, ['mention', 'thanks'], true) && InboxHelper::isBlocked($userid, $author)),
        ));
    }

    /**
     * @param   integer  $userid  The user who gets the notification.
     * @param   integer  $author  The user who wrote the mention.
     *
     * @since   Kunena 8.0
     */
    public function isBlocked(int $userid, int $author): bool
    {
        return InboxHelper::isBlocked($userid, $author);
    }

    /**
     * @since   Kunena 8.0
     */
    public function keepsNotifications(): bool
    {
        return (bool) $this->params->get('notifications', 1);
    }
}
