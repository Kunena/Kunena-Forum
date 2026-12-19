<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\BBCode\Library;

\defined('_JEXEC') or die();

// phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- The parser of NBBC calls the methods of the tags by the names in the list of the tags (DoQuote...).

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;

/**
 * The tags of a text which some readers do not see: [confidential], [hide] and [private]. A part of the KunenaBBCodeLibrary.
 *
 * @psalm-require-extends BBCodeLibrary
 *
 * @since   Kunena 8.0
 */
trait BBCodeHiddenTrait
{
    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoConfidential($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // No shortcut for a lost tag here ("[name]" and the content as text): after an earlier block of the same tag which was left
        // open, every block of it gave its hidden text so, to every reader, in the e-mails and in the activity stream.

        // Display nothing in activity streams etc..
        if (!empty($bbcode->parent->forceSecure)) {
            return '';
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $me        = KunenaUserHelper::getMyself();

        if (($bbcode->parent->message ?? null) instanceof KunenaMessage) {
            $message_userid     = $bbcode->parent->message->userid;
            $KunenaForumMessage = $bbcode->parent->message;
        } elseif ($bbcode->parent instanceof KunenaMessage) {
            $message_userid     = $bbcode->parent->userid;
            $KunenaForumMessage = $bbcode->parent;
        } else {
            $message_userid = 0;
            // Just create here empty KunenaForumMessage object just in case to avoid issue when calling it just after
            $KunenaForumMessage = KunenaMessageHelper::get();
        }

        $moderator = $me->userid && $me->isModerator($KunenaForumMessage->getCategory());

        if (($me->userid && $message_userid == $me->userid) || $moderator) {
            $layout = KunenaLayout::factory('BBCode/Confidential');

            if ($layout->getPath()) {
                return (string) $layout
                    ->set('me', $this->me)
                    ->set('content', $content)
                    ->set('params', $params);
            }
        } else {
            return '<div class="kmsgtext-confidentialguests">' . Text::_('COM_KUNENA_BBCODE_CONFIDENTIAL_TEXT_GUESTS') . '</div>';
        }

        return false;
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoHide($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // No shortcut for a lost tag here ("[name]" and the content as text): after an earlier block of the same tag which was left
        // open, every block of it gave its hidden text so, to every reader, in the e-mails and in the activity stream.

        // Display nothing in activity streams etc..
        if (!empty($bbcode->parent->forceSecure)) {
            return '';
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        if (!Factory::getApplication()->getIdentity()->guest) {
            $layout = KunenaLayout::factory('BBCode/Hide');

            if ($layout->getPath()) {
                return (string) $layout
                    ->set('me', $this->me)
                    ->set('content', $content)
                    ->set('params', $params);
            }
        } else {
            return '<br />' . Text::_('COM_KUNENA_BBCODE_HIDDENTEXT') . '<br />';
        }

        return false;
    }

    /**
     * Handle private bbcode tag in the message
     *
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoPrivate($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // No shortcut for a lost tag here ("[name]" and the content as text): after an earlier block of the same tag which was left
        // open, every block of it gave its hidden text so, to every reader, in the e-mails and in the activity stream.

        // Display nothing in activity streams etc..
        if (!empty($bbcode->parent->forceSecure)) {
            return '';
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        return '<div class="kmsgtext-confidentialguests">' . Text::_('COM_KUNENA_BBCODE_SECURE_TEXT_GUESTS') . '</div>';
    }
}
