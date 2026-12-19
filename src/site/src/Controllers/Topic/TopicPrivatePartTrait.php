<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controllers\Topic;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\KunenaPrivate\Message\KunenaPrivateMessageFinder;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * The private part of a message, which only its author and the moderators read. A part of the TopicController.
 *
 * @psalm-require-extends KunenaController
 *
 * @since   Kunena 8.0
 */
trait TopicPrivatePartTrait
{
    /**
     * Save private data from message
     *
     * @param   KunenaMessage  $message  message
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function postPrivate(KunenaMessage $message)
    {
        // Not with the private messages off in the configuration: only the tab of the editor was hidden, and a post with the field
        // message_private (the hidden field of the editor, a request by hand) got its private part all the same.
        if (!$this->me->userid || !$this->config->privateMessage) {
            return;
        }

        $body      = (string) $this->input->getRaw('message_private');
        $attachIds = $this->input->get('attachment_private', [], 'array');

        if (!trim($body) && !$attachIds) {
            return;
        }

        $attachIds          = isset($attachIds[0]) && $attachIds[0] !== '' ? explode(',', $attachIds[0]) : [];
        $attachIds          = $this->ownPrivateAttachments($attachIds, $message);
        $parent             = $message->getParent();
        $author             = $message->getAuthor();
        $pAuthor            = $parent->getAuthor();
        $private            = new KunenaPrivateMessage();
        $private->author_id = $author->userid;
        $private->subject   = $message->subject;

        if (!trim($body)) {
            $private->body      = Text::_('COM_KUNENA_POST_WITH_PRIVATE_ATTACHMENTS_SAVED');
        } else {
            $private->body      = $body;
        }

        // Attach message.
        $private->posts()->add($message->id);

        // Attach author of the message.
        if ($author->exists()) {
            $private->users()->add($author->userid);
        }

        // Attach receiver: the author of the post replied to (none for the first post of a topic or a guest post).
        if ($pAuthor->exists()) {
            $private->users()->add($pAuthor->userid);
        }

        $private->attachments()->setMapped($attachIds);

        try {
            $private->save();
        } catch (Exception $e) {
            KunenaError::displayDatabaseError($e);
        }

        KunenaLog::log(
            KunenaLog::TYPE_ACTION,
            KunenaLog::LOG_PRIVATE_POST_CREATE,
            ['id' => $private->id, 'mesid' => $message->id],
            $message->getCategory(),
            $message->getTopic(),
            $pAuthor
        );
    }

    /**
     * The files which may go into the private part of a message: the files of the message itself, and the files which the user
     * has just uploaded (not yet in a message). The numbers come from the form: a file of somebody else would become a private
     * file of this message (gone for the readers of its own message, readable for the users of this private part).
     *
     * @param   array          $ids      The numbers of the files from the form.
     * @param   KunenaMessage  $message  The message.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    protected function ownPrivateAttachments(array $ids, KunenaMessage $message): array
    {
        $ids = array_filter(array_map('intval', $ids));

        if (!$ids) {
            return [];
        }

        $own = [];

        foreach (KunenaAttachmentHelper::getById($ids, 'none') as $attachment) {
            if ((int) $attachment->mesid === (int) $message->id || (!$attachment->mesid && (int) $attachment->userid === (int) $this->me->userid)) {
                $own[] = (int) $attachment->id;
            }
        }

        return $own;
    }

    /**
     * Save the private part of an edited message: create it, change it, or delete it when it is empty.
     *
     * @param   KunenaMessage  $message  The edited message.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function editPrivate(KunenaMessage $message)
    {
        // Not with the private messages off (postPrivate()): the private part of the message stays as it is.
        if (!$this->me->userid || !$this->config->privateMessage) {
            return;
        }

        $body      = (string) $this->input->getRaw('message_private');
        $attachIds = $this->input->get('attachment_private', [], 'array');

        if (!$message->message && !trim($body) && !$attachIds) {
            return;
        }

        $attachIds = isset($attachIds[0]) && $attachIds[0] !== '' ? explode(',', $attachIds[0]) : [];
        $attachIds = $this->ownPrivateAttachments($attachIds, $message);

        // The private part of the message, whoever is its author now: it was looked up by the user of the message, which an edit
        // that makes the message anonymous sets to 0, so a second private part was made (the first one stayed, both were shown,
        // and every later edit made another one). A message has one private part (postPrivate() makes it when there is none).
        $finder    = new KunenaPrivateMessageFinder();
        $finder
            ->filterByMessage($message)
            ->where('parent_id', '=', 0)
            ->order('id')
            ->limit(1);
        $private = $finder->firstOrNew();

        if (!$private->exists()) {
            $this->postPrivate($message);

            return;
        }

        $private->subject = $message->subject;

        if ($message->message && trim($body)) {
            $private->body      = $body;
        } else {
            $private->body      = '';
        }

        if (!empty($attachIds)) {
            $private->attachments()->setMapped($attachIds);
        }

        if (!$private->body && !$private->attachments) {
            try {
                $private->delete();
            } catch (Exception $e) {
                KunenaError::displayDatabaseError($e);
            }

            return;
        }

        try {
            $private->save();
        } catch (Exception $e) {
            KunenaError::displayDatabaseError($e);
        }
    }
}
