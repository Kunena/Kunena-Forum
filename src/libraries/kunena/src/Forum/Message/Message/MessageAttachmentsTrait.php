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
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use StdClass;

/**
 * The attachments of a message. A part of the KunenaMessage.
 *
 * @psalm-require-extends KunenaDatabaseObject
 *
 * @since   Kunena 8.0
 */
trait MessageAttachmentsTrait
{
    /**
     * Add listed attachments to the message.
     *
     * If attachment is already pointing to the message, this function has no effect.
     * Currently only orphan attachments can be added.
     *
     * @param   array  $ids  ids
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function addAttachments(array $ids): void
    {
        $attachments = $this->getAttachments($ids, 'none');

        // A file which is in no message yet is the upload of a user: only his own uploads go into his message (the numbers come
        // from the form, and an upload of somebody else would be taken away from him).
        $me = KunenaUserHelper::getMyself();

        // A guest: the uploads of his session only. Every guest has the user id 0, so a guest took the pending upload of
        // another guest by sending its number.
        $guestUploads = $me->exists() ? [] : KunenaPendingAttachment::guestUploads();

        foreach ($attachments as $id => $attachment) {
            if (!$attachment->mesid && !KunenaPendingAttachment::mayAttach((int) $attachment->id, (int) $attachment->userid, (int) $me->userid, $guestUploads)) {
                unset($attachments[$id]);
            }
        }

        $this->_attachments_add += $attachments;
    }

    /**
     * Add the own uploads of the user which the text of the message names ([attachment=ID]) but the form did not list, for
     * example because the browser restored only the text after going back and forward.
     *
     * @param   array  $skip  The ids which the form lists (checked or not): the form decides about them.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function addAttachmentsFromText(array $skip = []): void
    {
        $userid = (int) KunenaUserHelper::getMyself()->userid;

        if (!$userid) {
            return;
        }

        $skip = array_map(intval(...), $skip);
        $ids  = array_diff(self::getAttachmentIdsInText((string) $this->message), $skip, array_keys($this->_attachments_add));

        if ($ids === []) {
            return;
        }

        $this->_attachments_add += self::selectOwnPendingAttachments($this->getAttachments(array_values($ids), 'none'), $userid, $skip);
    }

    /**
     * The ids of the attachments which are inserted in a text: [attachment=ID]name[/attachment].
     *
     * @param   string  $text  The text of a message.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function getAttachmentIdsInText(string $text): array
    {
        if (!preg_match_all('/\[attachment=(\d+)\]/i', $text, $matches)) {
            return [];
        }

        return array_values(array_filter(array_unique(array_map(intval(...), $matches[1]))));
    }

    /**
     * The uploads of a user which are in no message yet, keyed by id.
     *
     * @param   KunenaAttachment[]  $attachments  The loaded attachments.
     * @param   int                 $userid       The id of the user (0 for a guest: no upload is his).
     * @param   int[]               $skip         The ids to leave out.
     *
     * @return  KunenaAttachment[]
     *
     * @since   Kunena 8.0
     */
    public static function selectOwnPendingAttachments(array $attachments, int $userid, array $skip): array
    {
        if (!$userid) {
            return [];
        }

        $skip     = array_map(intval(...), $skip);
        $selected = [];

        foreach ($attachments as $attachment) {
            if (
                $attachment->exists() && !(int) $attachment->mesid && (int) $attachment->userid === $userid
                && !\in_array((int) $attachment->id, $skip, true)
            ) {
                $selected[(int) $attachment->id] = $attachment;
            }
        }

        return $selected;
    }

    /**
     * @param   bool|array  $ids     ids
     * @param   string      $action  action
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAttachments($ids = false, $action = 'read'): array
    {
        if ($ids === false) {
            $attachments = KunenaAttachmentHelper::getByMessage($this->id, $action);
        } else {
            $attachments = KunenaAttachmentHelper::getById($ids, $action);

            foreach ($attachments as $id => $attachment) {
                if ($attachment->mesid && $attachment->mesid != $this->id) {
                    unset($attachments[$id]);
                }
            }
        }

        return $attachments;
    }

    /**
     * Get the list of attachments that have been marked to be added to this message.
     *
     * @return  KunenaAttachment[]
     *
     * @since   Kunena 7.1
     */
    public function getAttachmentsToAdd(): array
    {
        return $this->_attachments_add;
    }

    /**
     * Get the number of attachments into a message
     *
     * @return  StdClass
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getNbAttachments()
    {
        $attachments = KunenaAttachmentHelper::getNumberAttachments($this->id);

        $attachs                       = new StdClass();
        $attachs->inline               = 0;
        $attachs->image                = 0;
        $attachs->file                 = 0;
        $attachs->totalNonProtected    = 0;
        $attachs->readable             = 0;
        $attachs->totalProtected       = 0;
        $attachs->totalPrivate         = 0;

        foreach ($attachments as $attach) {
            if ($attach->inline) {
                $attachs->inline += 1;
            }

            if ($attach->isImage()) {
                $attachs->image += 1;
            } else {
                $attachs->file += 1;
            }

            if ($attach->protected == 0) {
                $attachs->totalNonProtected += 1;
            }

            if ($attach->isAuthorised('read')) {
                if (!$attach->inline) {
                    $attachs->readable += 1;
                }
            }

            if ($attach->protected != 32) {
                $attachs->totalProtected += 1;
            }

            if ($attach->protected == 32) {
                $attachs->totalPrivate += 1;
            }
        }

        return $attachs;
    }

    /**
     * Remove listed attachments from the message.
     *
     * @param   array  $ids  ids
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function removeAttachments(array $ids): void
    {
        $this->_attachments_del += $this->getAttachments($ids, 'none');
    }

    /**
     * @since   Kunena 6.0
     */
    protected function updateAttachments(): bool
    {
        // Save new attachments and update message text
        $message = $this->message;
        $app     = Factory::getApplication();

        // No more files in a message than the option attachmentLimit allows (the uploader stops there, a request did not): the files
        // which stay in the message count, the new ones which do not fit are left out.
        $limit = (int) $this->_config->attachmentLimit;

        if ($limit > 0) {
            $kept = $this->id ? array_diff_key($this->getAttachments(false, 'none'), $this->_attachments_del) : [];
            $room = max(0, $limit - \count($kept));

            foreach ($this->_attachments_add as $tmpid => $attachment) {
                if (isset($kept[$attachment->id])) {
                    continue;
                }

                if ($room > 0) {
                    $room--;
                } else {
                    unset($this->_attachments_add[$tmpid]);
                }
            }
        }

        // The length of the text was checked before this, and the tag of a saved file can be longer than the one it replaces: the
        // tags take no more than the bytes which are left, and a text of the maximum length (or a longer one of before there was a
        // maximum) does not grow. Thousands of tags of one file made it longer with every edit, up to megabytes.
        $bytesLeft = max(0, self::MAX_LENGTH - \strlen(trim((string) $message)));

        foreach ($this->_attachments_add as $tmpid => $attachment) {
            if ($attachment->exists() && $attachment->mesid) {
                try {
                    $attachment->save();
                } catch (Exception $e) {
                    $app->enqueueMessage($e->getMessage(), 'error');
                }
            }

            // An attachment which is new to this message needs the right to attach it in the category of the message: it
            // may have been uploaded in another category. The result of the check was thrown away before.
            if ($attachment->mesid != $this->id) {
                $denied = $this->getCategory()->tryAuthorise(
                    $attachment->IsImage() ? 'topic.post.attachment.createimage' : 'topic.post.attachment.createfile',
                    null,
                    false,
                );

                if ($denied) {
                    $app->enqueueMessage($denied->getMessage(), 'error');

                    // Not attached: the attachment is left as it was.
                    continue;
                }
            }

            // The edit form sends the files which the message has already: they are counted in the topic already. They were
            // counted again on every edit.
            $new               = (int) $attachment->mesid !== (int) $this->id;
            $attachment->mesid = $this->id;
            $saved             = false;

            try {
                $saved = (bool) $attachment->save();
            } catch (Exception $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }

            // A file which was not saved is not in the message: it was counted in the topic, and its tag became an empty one (the
            // tags of the uploads which are left go below).
            if (!$saved) {
                continue;
            }

            // Update attachments count (of the posts which are visible: one which waits is counted when it is approved) and fix attachment
            // name inside message
            if ($new && (int) $this->hold === (int) $this->getTopic()->hold) {
                $this->getTopic()->attachments++;
            }
            // The tag is written by a callback: the name of the file is text, and as a replacement a $0 or \1 in it (the upload
            // without JavaScript keeps the name) was read as a part of the match.
            // Without the name when there is no room for it (the file is found by its number), and no tag when there is no room for
            // that either: the file is still in the message.
            $tags          = ["[attachment={$attachment->id}]{$attachment->filename}[/attachment]", "[attachment={$attachment->id}][/attachment]", ''];
            $this->message = preg_replace_callback(
                '/\[attachment\:' . (int) $tmpid . '\].*?\[\/attachment\]/u',
                static function (array $match) use ($tags, &$bytesLeft): string {
                    // The last tag of the list (none) when none of them has room.
                    $tag    = '';
                    $growth = -\strlen($match[0]);

                    foreach ($tags as $tag) {
                        $growth = \strlen($tag) - \strlen($match[0]);

                        if ($growth <= $bytesLeft) {
                            break;
                        }
                    }

                    $bytesLeft -= $growth;

                    return $tag;
                },
                $this->message,
            );
        }

        // Delete removed attachments and update attachments count and message text
        foreach ($this->_attachments_del as $id => $attachment) {
            // Off the list, whatever happens to it: the message is one object for the request, and its next save (the next chosen file
            // of it in the backend) stopped at the file which was deleted already.
            unset($this->_attachments_del[$id]);

            if ($attachment->mesid && $attachment->mesid != $this->id) {
                // Attachment doesn't belong to this message => skip it.
                continue;
            }

            // Only a file of this message is in the count of the topic: an upload which waited for its message (mesid 0) is not.
            $counted = (int) $attachment->mesid === (int) $this->id && $this->id;

            try {
                $attachment->delete();
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }

            if ($counted && (int) $this->hold === (int) $this->getTopic()->hold) {
                $this->getTopic()->attachments--;
            }

            $this->message = preg_replace('/\[attachment\=' . $attachment->id . '\].*?\[\/attachment\]/u', '', $this->message);
            // The name is text, not a pattern: a bracket in it (the upload without JavaScript keeps the name as it was) made the
            // expression invalid, and the whole text of the message was saved empty.
            $this->message = preg_replace('/\[attachment\]' . preg_quote((string) $attachment->filename, '/') . '\[\/attachment\]/u', '', $this->message);
        }

        // Remove missing temporary attachments from the message text
        $this->message = trim(preg_replace('/\[attachment\:\d+\].*?\[\/attachment\]/u', '', $this->message));

        // Return true if we changed the message contents
        return $this->message != $message;
    }

    /**
     * May the user delete the files which are chosen to go? Asked before the message is stored: a refusal in the middle of the save
     * left the new text in the database, without the counts of the topic, the category and the user and without the edit history.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function checkRemovedAttachments(): void
    {
        foreach ($this->_attachments_del as $id => $attachment) {
            // The file of another message is skipped in updateAttachments().
            if ($attachment->mesid && $attachment->mesid != $this->id) {
                continue;
            }

            $exception = $attachment->tryAuthorise('delete', null, false);

            if ($exception) {
                // Off the list: the message is one object for the request, and its next save would stop at this file again.
                unset($this->_attachments_del[$id]);

                throw new Exception($exception->getMessage());
            }
        }
    }

    /**
     * @param   int         $tmpid    tmpid
     * @param   string      $postvar  postvar
     * @param   int|null    $catid    catid
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function uploadAttachment(int $tmpid, string $postvar, $catid = null): bool
    {
        $attachment                     = new KunenaAttachment();
        $attachment->userid             = $this->userid;

        // A file which may not be uploaded (an extension which is not allowed, no upload for this user) is a message: the post is
        // kept. The exception went up to the task, which did not catch it, and the post was lost on an error page.
        try {
            $success = $attachment->upload($postvar, $catid);
        } catch (RuntimeException $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'warning');

            return false;
        }

        // A file which the upload refused (its type, its pixels, an image which could not be read or resized) is not added: the
        // message tried to save an attachment without a file, counted it in the topic and wrote an empty tag in the text.
        if (!$success) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED'), 'warning');

            return false;
        }

        $this->_attachments_add[$tmpid] = $attachment;

        return true;
    }
}
