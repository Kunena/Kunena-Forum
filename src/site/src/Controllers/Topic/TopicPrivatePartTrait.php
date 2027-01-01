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
use Kunena\Forum\Libraries\Database\KunenaTransaction;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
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
     * The private part which is saved with a post: none for a visitor, and none with the private messages off in the configuration.
     *
     * @param   string  $text  The text of the form.
     *
     * @since   Kunena 8.0
     */
    protected function privatePart(string $text): string
    {
        return $this->me->userid && $this->config->privateMessage ? $text : '';
    }

    /**
     * The public text without the mark of a post which has only a private part ("[PRIVATE=<id>]"). The mark is an opening tag: the text which was typed behind it at
     * an edit was never shown, and a post whose private part was removed kept saying that it has one.
     *
     * @param   string  $text  The text of the message.
     *
     * @since   Kunena 8.0
     */
    public static function withoutPrivateMark(string $text): string
    {
        // Not a block of the old private tag, which has an end: its text is hidden.
        return stripos($text, '[/private]') === false ? (string) preg_replace('/^\s*\[PRIVATE=\d+\]\s*/i', '', $text) : $text;
    }

    /**
     * The private part which a message has.
     *
     * @param   KunenaMessage  $message  The message.
     *
     * @return  KunenaPrivateMessage  An empty one when there is none.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function savedPrivatePart(KunenaMessage $message): KunenaPrivateMessage
    {
        // The private part of the message, whoever is its author now: it was looked up by the user of the message, which an edit
        // that makes the message anonymous sets to 0, so a second private part was made (the first one stayed, both were shown,
        // and every later edit made another one). A message has one private part (postPrivate() makes it when there is none).
        $finder = new KunenaPrivateMessageFinder();
        $finder
            ->filterByMessage($message)
            ->where('parent_id', '=', 0)
            ->order('id')
            ->limit(1);

        $private = $finder->firstOrNew();

        if (!$private->exists()) {
            // None, or could it not be read? A second one was made, and the first one stayed beside it. (An error of this query is thrown.)
            $query = $this->db->createQuery()
                ->select('COUNT(*)')
                ->from($this->db->quoteName('#__kunena_private', 'p'))
                ->innerJoin($this->db->quoteName('#__kunena_private_post_map', 'm') . ' ON ' . $this->db->quoteName('m.private_id') . ' = ' . $this->db->quoteName('p.id'))
                ->where($this->db->quoteName('m.message_id') . ' = ' . (int) $message->id)
                ->where($this->db->quoteName('p.parent_id') . ' = 0');

            if ((int) $this->db->setQuery($query)->loadResult() > 0) {
                throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
            }
        }

        return $private;
    }

    /**
     * Is a message with the same text the same post, sent again? The answer to the same post, or for a new topic one with its subject in its category. The
     * private text of a second reply ("Done") to somebody else was added to the first one: the author of the other post read it.
     *
     * @param   KunenaMessage  $sent     The message which was saved.
     * @param   KunenaMessage  $message  The message of the form.
     *
     * @since   Kunena 8.0
     */
    protected function answersTheSame(KunenaMessage $sent, KunenaMessage $message): bool
    {
        return (int) $sent->parent === (int) $message->parent
            && ((int) $message->parent || ((int) $sent->catid === (int) $message->catid && (string) $sent->subject === (string) $message->subject));
    }

    /**
     * Is a message of the user saved without the private part which the form has? The request which posted it was stopped before the private part:
     * the same post again was refused as a double one, and the private text was lost.
     *
     * @param   KunenaMessage  $message  The message which was saved.
     * @param   string         $text     The private text of the form.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function lacksPrivatePart(KunenaMessage $message, string $text): bool
    {
        return $message->exists() && $this->me->userid && (int) $message->userid === (int) $this->me->userid && $this->config->privateMessage
            && (trim($text) !== '' || $this->hasPrivateFile($message))
            && !$this->savedPrivatePart($message)->exists();
    }

    /**
     * Add the missing private part to a message, and tell those who were not told of the message yet (the private part comes before the e-mails).
     *
     * @param   KunenaMessage  $message  The message, see lacksPrivatePart().
     * @param   string         $body     The text of the private part, checked as the text of the message is.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function finishPrivatePart(KunenaMessage $message, string $body): void
    {
        try {
            $this->postPrivate($message, $body);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $this->app->setUserState('com_kunena.postfields', null);

        if (!$message->scheduled_time || $message->scheduled_review) {
            $message->processNotification();
        }

        $message->sendMentionNotifications();
        $this->app->enqueueMessage(Text::_((int) $message->hold === 1 ? 'COM_KUNENA_POST_SUCCES_REVIEW' : 'COM_KUNENA_POST_SUCCESS_POSTED'), 'success');

        if ($draftId = $this->app->getInput()->post->getInt('draftid', 0)) {
            KunenaDraftHelper::delete($draftId, $this->me->userid);
        }

        $this->setRedirect($message->isAuthorised('read', null) ? $message->getUrl(null, false) : $message->getCategory()->getUrl(null, false));
    }

    /**
     * Save private data from message
     *
     * @param   KunenaMessage  $message  message
     * @param   string         $body     The text of the private part, checked as the text of the message is.
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function postPrivate(KunenaMessage $message, string $body): void
    {
        // Not with the private messages off in the configuration: only the tab of the editor was hidden, and a post with the field
        // message_private (the hidden field of the editor, a request by hand) got its private part all the same.
        if (!$this->me->userid || !$this->config->privateMessage) {
            return;
        }

        $attachIds = $this->input->get('attachment_private', [], 'array');

        if (trim($body) === '' && !$attachIds) {
            return;
        }

        $attachIds          = isset($attachIds[0]) && $attachIds[0] !== '' ? explode(',', $attachIds[0]) : [];
        $attachIds          = $this->ownPrivateAttachments($attachIds, $message);

        // The form still names a private file which was removed again: a private part without a text and without a file was made of it,
        // and the message told that it has private attachments.
        if (trim($body) === '' && !$attachIds) {
            return;
        }

        $parent             = $message->getParent();
        $author             = $message->getAuthor();
        $pAuthor            = $parent->getAuthor();
        $private            = new KunenaPrivateMessage();
        $private->author_id = $author->userid;
        $private->subject   = $message->subject;

        if (trim($body) === '') {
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

        // The text with its post and its readers, whole or not at all: the page said that all was posted, and the text was nowhere.
        if (!KunenaTransaction::run($this->db, static fn (): bool => $private->save())) {
            throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
        }

        // Then the files: one which is gone from the disk does not take the text.
        if ($attachIds) {
            $private->attachments()->setMapped($attachIds);

            try {
                $private->save();
            } catch (Exception $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        // The entry has the user and his IP address, which an anonymous message does not keep.
        if (!(int) $message->userid) {
            return;
        }

        KunenaLog::log(
            KunenaLog::TYPE_ACTION,
            KunenaLog::LOG_PRIVATE_POST_CREATE,
            ['id' => $private->id, 'mesid' => $message->id],
            $message->getCategory(),
            $message->getTopic(),
            $pAuthor,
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
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    protected function ownPrivateAttachments(array $ids, KunenaMessage $message): array
    {
        $ids = array_filter(array_map(intval(...), $ids));

        if ($ids === []) {
            return [];
        }

        $own = [];

        foreach (KunenaAttachmentHelper::getById($ids, 'none') as $attachment) {
            if ((int) $attachment->mesid ? (int) $attachment->mesid === (int) $message->id : (int) $attachment->userid === (int) $this->me->userid) {
                $own[] = (int) $attachment->id;
            }
        }

        return $own;
    }

    /**
     * Does the form have a file which goes into the private part of the message. Only the numbers in the form made an empty post: of a file
     * which is gone, or which the first of two equal requests has taken already.
     *
     * @param   KunenaMessage  $message  The message.
     *
     * @since   Kunena 8.0
     */
    protected function hasPrivateFile(KunenaMessage $message): bool
    {
        return $this->me->userid && $this->config->privateMessage && $this->ownPrivateAttachments($this->postedPrivateFiles(), $message);
    }

    /**
     * Save the private part of an edited message: create it, change it, or delete it when it is empty.
     *
     * @param   KunenaMessage  $message  The edited message.
     * @param   string         $body     The text of the private part, checked as the text of the message is.
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function editPrivate(KunenaMessage $message, string $body): void
    {
        // Not with the private messages off (postPrivate()): the private part of the message stays as it is.
        if (!$this->me->userid || !$this->config->privateMessage) {
            return;
        }

        $attachIds = $this->input->get('attachment_private', [], 'array');

        if ((string) $message->message === '' && trim($body) === '' && !$attachIds) {
            return;
        }

        $attachIds = isset($attachIds[0]) && $attachIds[0] !== '' ? explode(',', $attachIds[0]) : [];
        $attachIds = $this->ownPrivateAttachments($attachIds, $message);

        $private = $this->savedPrivatePart($message);

        if (!$private->exists()) {
            $this->postPrivate($message, $body);

            return;
        }

        $private->subject = $message->subject;

        // Not as a condition: the text "0" of the message deleted the private part, and a private text "0" was lost.
        if ((string) $message->message !== '' && trim($body) !== '') {
            $private->body      = $body;
        } else {
            $private->body      = '';
        }

        // The files as they are after this edit: "attachments" is the number of the last save, so a private part whose text was
        // removed and which got its first file was deleted, and the new file with it.
        // (Read by a copy: the text is saved below without its files.)
        if ((string) $private->body === '' && !$attachIds && !(clone $private)->attachments()->getMapped()) {
            if (!$private->delete()) {
                throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
            }

            return;
        }

        // The page said that the message was edited, and the new private text was nowhere: the form comes back with it. (Without a text there are
        // only the files, and the save wants them.)
        if (((string) $private->body !== '' || !$attachIds) && !KunenaTransaction::run($this->db, static fn (): bool => $private->save())) {
            throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
        }

        // Then the files, as in postPrivate().
        if ($attachIds) {
            $private->attachments()->setMapped($attachIds);

            try {
                $private->save();
            } catch (Exception $e) {
                KunenaError::displayDatabaseError($e);
            }
        }
    }
}
