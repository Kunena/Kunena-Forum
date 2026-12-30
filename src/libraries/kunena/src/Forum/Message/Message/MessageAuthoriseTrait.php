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

namespace Kunena\Forum\Libraries\Forum\Message\Message;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\User\KunenaUser;

/**
 * Who may do what with a message: the rules of KunenaMessage::tryAuthorise(). A part of the KunenaMessage.
 *
 * @psalm-require-extends KunenaDatabaseObject
 *
 * @since   Kunena 8.0
 */
trait MessageAuthoriseTrait
{
    /**
     * Check if user has the right to upload file attachment
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseAttachmentsFile(KunenaUser $user)
    {
        if (empty($this->_config->fileUpload)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_NOT_ALLOWED'), 403);
        }

        if ($this->_config->fileUpload == 'admin') {
            if (!$user->isAdmin()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_FILE_ONLY_FOR_ADMINISTRATORS'), 403);
            }
        }

        if ($this->_config->fileUpload == 'registered') {
            if (!$user->userid) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_FILE_ONLY_FOR_REGISTERED_USERS'), 403);
            }
        }

        if ($this->_config->fileUpload == 'moderator') {
            $category = $this->getCategory();

            if (!$user->isModerator($category)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_FILE_ONLY_FOR_MODERATORS'), 403);
            }
        }

        return null;
    }

    /**
     * Check if user has the right to upload image attachment
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseAttachmentsImage(KunenaUser $user)
    {
        if (empty($this->_config->imageUpload)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_NOT_ALLOWED'), 403);
        }

        if ($this->_config->imageUpload == 'admin') {
            if (!$user->isAdmin()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_IMAGE_ONLY_FOR_ADMINISTRATORS'), 403);
            }
        }

        if ($this->_config->imageUpload == 'registered') {
            if (!$user->userid) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_IMAGE_ONLY_FOR_REGISTERED_USERS'), 403);
            }
        }

        if ($this->_config->imageUpload == 'moderator') {
            $category = $this->getCategory();

            if (!$user->isModerator($category)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_IMAGE_ONLY_FOR_MODERATORS'), 403);
            }
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseDelete(KunenaUser $user)
    {

        if (!$user->isModerator($this->getCategory()) && $this->_config->userDeleteMessage != '2') {
            // Never
            if ($this->_config->userDeleteMessage == '0') {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
            }

            // When no replies
            if ($this->_config->userDeleteMessage == '1' && !$this->waitsForItsDate() && ($this->getTopic()->first_post_id != $this->id || $this->getTopic()->getReplies())) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
            }

            // All except the first message of the topic
            if ($this->_config->userDeleteMessage == '3' && $this->id == $this->getTopic()->first_post_id) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_ONLY_FIRST_MESSAGE'), 403);
            }

            // Only the last message
            if ($this->_config->userDeleteMessage == '4' && !$this->waitsForItsDate() && !$this->isLastOfTopic()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_ONLY_LAST_MESSAGE'), 403);
            }
        }

        return null;
    }

    /**
     * A scheduled reply of which the date has not come: only its author and the moderators see it.
     *
     * @since   Kunena 8.0
     */
    private function waitsForItsDate(): bool
    {
        return (int) $this->hold === KunenaForum::UNAPPROVED && (int) $this->scheduled_time > 0 && !(int) $this->scheduled_review;
    }

    /**
     * Is this the last message of the topic, for the right to edit or delete only that one. A reply which waits for a moderator is never the
     * last post of the topic, so its author could not correct or withdraw it: it is when no later post is published.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function isLastOfTopic(): bool
    {
        $last = (int) $this->getTopic()->last_post_id;

        return (int) $this->id === $last || ((int) $this->hold === KunenaForum::UNAPPROVED && (int) $this->id > $last);
    }

    /**
     * This function check the edit time from the author of the post and return if the user is allowed to edit his post.
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|boolean|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseEditTime(KunenaUser $user)
    {
        // Do not perform rest of the checks to moderators and admins
        if ($user->isModerator($this->getCategory())) {
            return false;
        }

        // A scheduled reply which waits for its date: nobody has read or answered it, and it is not the last post before it appears.
        // The limits of the published posts took the right to correct it from its author, the time limit within minutes.
        if ($this->waitsForItsDate() && \in_array((int) $this->_config->userEdit, [1, 2, 3], true)) {
            return null;
        }

        // User is only allowed to edit post within time specified in the configuration

        if (\intval($this->_config->userEdit) !== 1) {
            // Edit never allowed
            if (\intval($this->_config->userEdit) === 0) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
            }

            // Edit allowed if replies
            if (\intval($this->_config->userEdit) === 2 && $this->getTopic()->getReplies()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_ALLOWED_IF_REPLIES'), 403);
            }

            // Edit allowed for the first message of the topic
            if (\intval($this->_config->userEdit) === 4 && $this->id != $this->getTopic()->first_post_id) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_ALLOWED_ONLY_FIRST_MESSAGE_OF_TOPIC'), 403);
            }

            // Edit allowed for the last message of the topic
            if (\intval($this->_config->userEdit) === 3 && !$this->isLastOfTopic()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_ALLOWED_ONLY_LAST_MESSAGE_OF_TOPIC'), 403);
            }
        }

        if (\intval($this->_config->userEditTime) !== 0) {
            // Check whether edit is in time: from the post or from the last edit of its author. The edit of a moderator gave the
            // author a new time for his old post (also to undo the correction).
            $ownEdit = $this->modified_time && (int) $this->modified_by === (int) $this->userid;
            $modtime = $ownEdit ? $this->modified_time : $this->time;

            if ($modtime + \intval($this->_config->userEditTime) < Factory::getDate()->toUnix() && \intval($this->_config->userEditTimeGrace) === 0) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
            }

            if (\intval($this->_config->userEditTimeGrace) !== 0 && $modtime + \intval($this->_config->userEditTime) + \intval($this->_config->userEditTimeGrace) < Factory::getDate()->toUnix()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
            }
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseGuestWrite(KunenaUser $user)
    {
        // Check if user is guest and they can create or reply topics
        if ($user->userid == 0 && !$this->_config->pubWrite) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN'), 401);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @since   Kunena 6.0
     */
    protected function authoriseNotHold(KunenaUser $user)
    {
        if ($this->hold) {
            // Nobody can reply to unapproved or deleted post
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseOwn(KunenaUser $user)
    {
        // Guests cannot own posts.
        if (!$user->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 401);
        }

        // The message is his (its author is the user) or he moderates its category. Not the owner of the topic in
        // #__kunena_user_topics: who started the topic does not own the replies of the others, he must not edit or delete them.
        if ($this->userid != $user->userid && !$user->isModerator($this->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
        }

        return null;
    }

    /**
     * Check if user has the right to perm delete the message
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|bool|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authorisePermdelete(KunenaUser $user)
    {
        // The administrators always; a moderator (also a global one) when the option allows it to the moderators.
        if ($user->isAdmin()) {
            return false;
        }

        if (($user->isModerator($this->getTopic()->getCategory()) && !$this->_config->moderatorPermDelete) || !$user->isModerator($this->getTopic()->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseRead(KunenaUser $user)
    {
        // A message of a topic the user can not read, in a category where the users only see their own topics.
        if ($this->getCategory()->params->get('ownTopicsOnly')) {
            $topic = $this->getTopic();

            if ($topic && $topic->exists() && !$topic->isAuthorised('read', $user)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $user->exists() ? 403 : 401);
            }
        }

        if ($this->hold && !$user->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
        }

        // Check that user has the right to see the post (user can see his own unapproved posts)
        if ($this->hold > 1 || ($this->hold == 1 && $this->userid != $user->userid)) {
            $access = KunenaAccess::getInstance();
            $hold   = $access->getAllowedHold($user->userid, $this->catid, false);

            if (!\in_array($this->hold, $hold)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
            }
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseThankyouEnabled(KunenaUser $user)
    {
        // The removal of a thank you too, when the thank yous are off: only the button followed the option, a request removed the
        // thank yous (of anybody, for a moderator) all the same.
        if (!$this->_config->showThankYou) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_DISABLED'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @since   Kunena 6.0
     */
    protected function authoriseThankyou(KunenaUser $user)
    {
        // Check that message is not your own
        if (!$this->_config->showThankYou) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_DISABLED'), 403);
        }

        if (!$user->userid) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_LOGIN'), 401);
        }

        if (!$this->userid || $this->userid == $user->userid) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_NOT_OWN'), 403);
        }

        return null;
    }
}
