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

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Throwable;

/**
 * The live notices of the inbox: while a page of the site is open, a card tells the user of a new message or notification.
 *
 * The page asks the inbox (com_ajax, task poll) every few seconds while it is visible; the script and its style are in the
 * folder tmpl of the plugin and are put in the page itself, so that the plugin has no media folder to install.
 *
 * @since   Kunena 8.0
 */
abstract class InboxToast
{
    /**
     * The pages get the notices once.
     *
     * @var    boolean
     * @since  Kunena 8.0
     */
    protected static bool $attached = false;

    /**
     * Puts the live notices in the page of the user, once: a page which shows his inbox (the link with the number of unread
     * entries, in the menu of the forum or of the template of the site) asks for them.
     *
     * @param   int       $userid  The user whose inbox the page shows.
     * @param   Registry  $params  The parameters of the plugin.
     *
     * @return  boolean  Whether the page got them now.
     *
     * @since   Kunena 8.0
     */
    public static function attach(int $userid, Registry $params): bool
    {
        if (self::$attached || $userid < 1 || !$params->get('toast', 1)) {
            return false;
        }

        try {
            $app = Factory::getApplication();

            // Only the own inbox, on a page of the site (not the JSON of com_ajax, a feed or the administrator).
            if (!$app->isClient('site') || (int) $app->getIdentity()?->id !== $userid) {
                return false;
            }

            $document = $app->getDocument();

            if (!$document instanceof HtmlDocument || $app->getInput()->getCmd('tmpl') === 'component') {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        self::$attached = true;

        $interval = max(20, min(600, (int) $params->get('toastInterval', 60)));

        $document->addScriptOptions('plg_kunena_inbox.toast', [
            'ajax'      => InboxHelper::ajaxUrl(),
            'inbox'     => KunenaRoute::_('index.php?option=com_kunena&view=inbox', false),
            'user'      => $userid,
            'latest'    => InboxHelper::latestId($userid),
            'unread'    => InboxHelper::unreadCount($userid),
            'interval'  => $interval * 1000,
            'hideAfter' => self::hideAfter($params),
            'strings'   => [
                'message'      => Text::_('PLG_KUNENA_INBOX_TOAST_MESSAGE'),
                'notification' => Text::_('PLG_KUNENA_INBOX_TOAST_NOTIFICATION'),
                'more'         => Text::_('PLG_KUNENA_INBOX_TOAST_MORE'),
                'open'         => Text::_('PLG_KUNENA_INBOX_TOAST_OPEN'),
                'openInbox'    => Text::_('PLG_KUNENA_INBOX_TOAST_OPEN_INBOX'),
                'close'        => Text::_('PLG_KUNENA_INBOX_TOAST_CLOSE'),
                'region'       => Text::_('PLG_KUNENA_INBOX_TOAST_REGION'),
            ],
        ]);

        $wa = $document->getWebAssetManager();
        $wa->useScript('core');
        $wa->addInlineStyle((string) file_get_contents(__DIR__ . '/../../tmpl/toast.css'), ['name' => 'plg_kunena_inbox.toast']);
        $wa->addInlineScript((string) file_get_contents(__DIR__ . '/../../tmpl/toast.js'), ['name' => 'plg_kunena_inbox.toast'], [], ['core']);

        return true;
    }

    /**
     * How long a card is shown, as the script gets it. 0 keeps the card until the user closes it, so only a number can give it.
     *
     * @param   Registry  $params  The parameters of the plugin.
     *
     * @return  integer  The time in milliseconds.
     *
     * @since   Kunena 8.0
     */
    public static function hideAfter(Registry $params): int
    {
        $seconds = $params->get('toastHideAfter', 9);

        return max(0, min(300, is_numeric($seconds) ? (int) $seconds : 9)) * 1000;
    }
}
