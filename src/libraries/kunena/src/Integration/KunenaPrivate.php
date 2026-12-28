<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Integration
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Integration;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Event\KunenaGetPrivateEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Icons\KunenaIcons;

/**
 * Class KunenaPrivate
 *
 * @since   Kunena 6.0
 */
class KunenaPrivate
{
    /**
     * @var     ?Registry
     * @since   Kunena 7.0
     */
    protected ?Registry $params = \null;

    /**
     * @var     ?KunenaPrivate
     * @since   Kunena 6.0
     */
    protected static ?KunenaPrivate $instance = \null;

    /**
     * @param   string  $text  text
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getInboxLink(string $text)
    {
        return '';
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getInboxURL()
    {
        return '';
    }

    /**
     * Function to get the active KunenaPrivate instance from the integration
     *
     * @return  KunenaPrivate
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance(): KunenaPrivate
    {
        if (\null === self::$instance) {
            PluginHelper::importPlugin('kunena');

            $privateEvent = new KunenaGetPrivateEvent('onKunenaGetPrivate');
            Factory::getApplication()->getDispatcher()->dispatch('onKunenaGetPrivate', $privateEvent);

            $private = $privateEvent->getPrivate();

            if ($private instanceof KunenaPrivate) {
                self::$instance = $private;
            } elseif (\is_array($private) && !empty($private) && $private[0] instanceof KunenaPrivate) {
                self::$instance = $private[0];
            } else {
                self::$instance = new self();
            }
        }

        return self::$instance;
    }

    /**
     * @param   integer  $userid  userid
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    protected function getOnClick(int $userid): string
    {
        return '';
    }

    /**
     * Get the number of unread items
     *
     * @param   integer  $userid  userid
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    public function getUnreadCount(int $userid): int
    {
        return 0;
    }

    /**
     * @param   integer  $userid  userid
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    protected function getURL(int $userid): string
    {
        return '';
    }

    /**
     * A message of the forum gives users a notification (subscription, moderation, follow, mention). An inbox can store it for
     * the users, and tell which of them do not want the e-mail as well.
     *
     * @param   KunenaMessage  $message  The message which causes the notification.
     * @param   string         $type     subscription, moderation, follow, mention or thanks.
     * @param   int[]          $userids  The users who get the notification.
     * @param   int            $senderId The user who causes it (the author of the message by default, the user who says thanks for thanks).
     *
     * @return  int[]  The users who must not get the e-mail (all get it by default).
     *
     * @since   Kunena 8.0
     */
    public function notify(KunenaMessage $message, string $type, array $userids, int $senderId = 0): array
    {
        return [];
    }

    /**
     * Does the user want no notifications of the mentions of another user (blocked in the inbox)?
     *
     * @param   integer  $userid  The user who gets the notification.
     * @param   integer  $author  The user who wrote the mention.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public function isBlocked(int $userid, int $author): bool
    {
        return false;
    }

    /**
     * Does the integration keep the notifications which it gets with notify() for the users (an inbox)?
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public function keepsNotifications(): bool
    {
        return false;
    }

    /**
     * Show the icon of the link for private
     *
     * @param   integer  $userid  userid
     *
     * @return  string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function showIcon(int $userid): string
    {
        $my = Factory::getApplication()->getIdentity();

        // Don't send messages from/to anonymous and to yourself
        if ($my->id == 0 || $userid == 0 || $userid == $my->id) {
            return '';
        }

        $ktemplate     = KunenaFactory::getTemplate();
        $topicicontype = $ktemplate->params->get('topicicontype');

        if ($topicicontype == 'fa') {
            $class = 'btn btn-small';
        } elseif ($topicicontype == 'svg') {
            $class = 'btn btn-outline-primary btn-sm';
        } else {
            $class = 'btn btn-small';
        }

        $url = $this->getURL($userid);

        $onclick = $this->getOnClick($userid);

        // No PMS enabled or PM not allowed
        if (empty($url)) {
            return '';
        }

        // The link to write a private message to the user
        return '<a class="' . $class . '" href="' . $url . '"' . $onclick . '>' . KunenaIcons::pm() . '</a>';
    }

    /**
     * Show a new icon when there are new items in inbox
     *
     * @param   integer  $userid  userid
     * @param   string   $class   class
     * @param   string   $icon    icon
     *
     * @return  string
     *
     * @throws Exception
     * @since    Kunena 6.0
     *
     * @internal param $text
     */
    public function showNewIcon(int $userid, $class = '', $icon = ''): string
    {
        $my      = Factory::getApplication()->getIdentity();
        $url     = $this->getURL($userid);
        $onclick = $this->getOnClick($userid);

        // No PMS enabled or PM not allowed
        if (empty($url) || $my->id == 0 || $userid == 0) {
            return '';
        }

        $ktemplate     = KunenaFactory::getTemplate();
        $topicicontype = $ktemplate->params->get('topicicontype');

        if (empty($class)) {
            if ($topicicontype == 'fa') {
                $class = 'btn btn-small';
            } elseif ($topicicontype == 'svg') {
                $class = 'btn btn-outline-primary btn-sm';
            } else {
                $class = 'btn btn-small';
            }
        }

        // Don't send messages from/to anonymous and to yourself
        if ($userid == $my->id) {
            $pmCount = $this->getUnreadCount($my->id);
            $text    = $pmCount ? Text::sprintf('COM_KUNENA_PMS_INBOX_NEW', $pmCount) : Text::_('COM_KUNENA_PMS_INBOX');
            $url     = $this->getInboxURL();

            return '<a class="' . $class . '" href="' . $url . '">' . KunenaIcons::pm() . ' ' . $text . '</a>';
        }

        // The link to write a private message to the user
        return '<a class="' . $class . '" href="' . $url . '"' . $onclick . '>' . KunenaIcons::pm() . ' ' . Text::_('COM_KUNENA_PM_WRITE') . '</a>';
    }
}
