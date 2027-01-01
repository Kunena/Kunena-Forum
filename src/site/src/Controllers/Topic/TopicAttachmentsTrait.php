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
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use RuntimeException;

/**
 * The attachments of the form: the upload, the list, in the text or not, for the moderators only, and the removal. A part of
 * the TopicController.
 *
 * @psalm-require-extends KunenaController
 *
 * @since   Kunena 8.0
 */
trait TopicAttachmentsTrait
{
    /**
     * Get attachments on edit which was attached to a message with AJAX.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function loadattachments()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $mes_id      = $this->input->getInt('mes_id', 0);

        // Check if the user is allowed to read the message with the given mes_id
        $message = KunenaMessageHelper::get($mes_id);

        if (!$message->isAuthorised('read')) {
            throw new RuntimeException(Text::_('Not allowed'), 403);
        }

        // The files which the user may read: the name of a file in a hidden part of the message was given to every reader.
        $attachments = array_filter(KunenaAttachmentHelper::getByMessage($mes_id), static fn (KunenaAttachment $attachment) => $attachment->isAuthorised('read'));
        $list        = [];

        foreach ($attachments as $attach) {
            $list['files'][] = $attach->getFormFile();
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo json_encode($list);

        jexit();
    }

    /**
     * Set inline to 1 on the attachment object.
     *
     * @return void
     * @throws Exception
     * @since Kunena 5.1
     */
    public function setinline()
    {
        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $attachs_id = $this->input->getString('files_id', '');
        $attachs_id = json_decode($attachs_id);

        if (!\is_array($attachs_id)) {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        $attach_ids_final = [];

        foreach ($attachs_id as $attach) {
            if (\is_array($attach)) {
                $attach_ids_final[] = $attach['0'];
            } else {
                $attach_ids_final[] = $attach;
            }
        }

        $instances = KunenaAttachmentHelper::getById($attach_ids_final, 'none');

        // Only the owner of an attachment, or a moderator, may change it. A file of a message which is not private is put into the text by
        // who may edit the message, whoever uploaded it: with one file of a moderator in the post, "Insert all" of its author marked
        // none of them, and all the files were shown in the text and once more under it.
        foreach ($instances as $instance) {
            $message = (int) $instance->mesid && (int) $instance->protected < KunenaAttachment::PROTECTION_PRIVATE ? $instance->getMessage() : null;

            if (!$message instanceof KunenaMessage || !$message->exists() || !$message->isAuthorised('edit')) {
                $this->checkpermissions($instance);
            }
        }

        $this->changeinline($instances, '1');
    }

    /**
     * Set private on the attachment object.
     *
     * @return void
     * @throws Exception
     * @since Kunena 6.3
     */
    public function setprivate()
    {
        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        if (!$this->me->exists()) {
            throw new RuntimeException(Text::_('COM_KUNENA_LOGIN_NOTIFICATION'), 401);
        }

        $attachs_id = $this->input->getString('files_id', '');
        $attachs_id = json_decode($attachs_id);

        if (!\is_array($attachs_id)) {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        $attach_ids_final = [];

        foreach ($attachs_id as $attach) {
            if (\is_array($attach)) {
                $attach_ids_final[] = $attach['0'];
            } else {
                $attach_ids_final[] = $attach;
            }
        }

        foreach ($attach_ids_final as $id) {
            $attachment = KunenaAttachmentHelper::get($id);

            if ($attachment->isAuthorised('private')) {
                $attachment->protected = KunenaAttachment::PROTECTION_PRIVATE;
                $attachment->save();
            }
        }
    }

    /**
     * Set inline to 0 or 1 on the attachment object.
     *
     * @param   KunenaAttachment|KunenaAttachment[]  $attachments  The attachment, or the attachments.
     * @param   integer                              $inline       1 to show the attachment in the text, 0 not.
     *
     *
     * @throws  Exception
     * @since   Kunena 5.1
     */
    protected function changeinline($attachments, $inline): void
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        $response = [];

        if (\is_object($attachments)) {
            $editor_text               = $this->input->get->get('editor_text', '', 'raw');
            $find                      = ['/\[attachment=' . $attachments->id . '\](.*?)\[\/attachment\]/su'];
            $replace                   = '';
            $text                      = preg_replace($find, $replace, $editor_text);
            $response['text_prepared'] = $text;
        } else {
            foreach ($attachments as $instance) {
                $response['result'] = $instance->setInline($inline);
                $response['value']  = $inline;
            }
        }

        unset($attachments);

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($response);

        jexit();
    }

    /**
     * Set inline to 0 on one attachment object.
     *
     * @return void
     * @throws Exception
     * @since Kunena 5.1
     */
    public function removeinlineonattachment()
    {
        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $attach_id = $this->input->getInt('file_id', 0);

        $instance = KunenaAttachmentHelper::get($attach_id);

        $this->checkpermissions($instance);

        // changeinline() gives back the text of the editor for one attachment, it does not change the attachment.
        $instance->setInline(0);

        $this->changeinline($instance, '0');
    }

    /**
     * Check that the user may change or remove the attachment: the rule of the attachment itself (its uploader when he is not
     * banned, or a moderator of the category of its message).
     *
     * @param   KunenaAttachment  $attachment  The attachment.
     *
     * @throws Exception
     * @since Kunena 5.1
     */
    protected function checkpermissions(KunenaAttachment $attachment): void
    {
        if (!$attachment->isAuthorised('delete')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        // And only while its message may be edited (as removeattachments()): the uploader changed how the files of a post are shown
        // after the edit time, in a locked topic, in read only mode. An upload which waits for its message has none.
        $message = (int) $attachment->mesid ? $attachment->getMessage() : null;

        if ($message instanceof KunenaMessage && $message->exists() && !$message->isAuthorised('edit')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }
    }

    /**
     * Remove files with AJAX.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function removeattachments()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $attach_id = $this->input->getInt('files_id_delete', 0);
        $success   = [];
        $instance  = KunenaAttachmentHelper::get($attach_id);

        // The file of a message is a part of that message: it is removed by who may edit the message. The rule of the attachment
        // alone (its uploader) let the author take the files out of a post which he may edit no more: after the edit time, in a
        // locked topic, in read only mode. An upload which waits for its message has no message to ask.
        $message  = (int) $instance->mesid ? $instance->getMessage() : null;
        $editable = !$message instanceof KunenaMessage || !$message->exists() || $message->isAuthorised('edit');

        // The rule of the attachment itself: its uploader (not banned) or a moderator of the category of its message.
        if ($editable && $instance->isAuthorised('delete')) {
            $editor_text = $this->app->getInput()->get->get('editor_text', '', 'raw');

            $success['text_prepared'] = $instance->removeBBCodeInMessage($editor_text);

            $success['result'] = $instance->delete();

            // The file of a saved message is in the count of its topic (the paperclip of the lists): the count went down only when the
            // message was saved with the removal, and the save after this one finds the file no more.
            if ($success['result'] && $message instanceof KunenaMessage && $message->exists() && (int) $message->hold === (int) $message->getTopic()->hold) {
                $topic              = $message->getTopic();
                $topic->attachments = max(0, (int) $topic->attachments - 1);
                $topic->save(false);
            }

            unset($instance);
        } else {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo json_encode($success);

        jexit();
    }

    /**
     * Remove with AJAX the files uploaded in a posting form which is cancelled: only the pending uploads of the user himself.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function removependingattachments()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $removed = 0;

        // A guest cannot prove that an upload is his: his uploads are left to the scheduled clean-up.
        if ($this->me->exists() && !$this->me->isBanned()) {
            $ids = array_map(intval(...), (array) $this->input->post->get('ids', [], 'array'));
            // The uploads of a draft stay: Cancel in the form of a draft leaves the draft as it was saved.
            $ids = array_diff(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)), KunenaDraftHelper::getHeldAttachments((int) $this->me->userid));
            $ids = \array_slice(array_values($ids), 0, 100);

            foreach ($ids as $id) {
                $attachment = KunenaAttachmentHelper::get($id);

                if (
                    $attachment->exists()
                    && KunenaPendingAttachment::mayRemoveOnCancel((int) $attachment->mesid, (int) $attachment->userid, (int) $this->me->userid)
                    && $attachment->isAuthorised('delete')
                    && $attachment->delete()
                ) {
                    $removed++;
                }
            }
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo json_encode(['removed' => $removed]);

        jexit();
    }

    /**
     * The limit of the files which wait for a message (mesid 0): twice the files of a message, 50 when those have no limit (else a
     * user uploads file after file without posting, and fills the disk).
     *
     * @throws  RuntimeException  The user has as many as the limit.
     * @since   Kunena 8.0
     */
    protected function checkPendingLimit(): void
    {
        $perMessage = (int) $this->config->attachmentLimit;
        $maxPending = $perMessage > 0 ? 2 * $perMessage : 50;
        $db         = Factory::getContainer()->get('DatabaseDriver');
        $query      = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('userid') . ' = ' . (int) $this->me->userid)
            ->where($db->quoteName('mesid') . ' = 0');
        $pending    = (int) $db->setQuery($query)->loadResult();
        $own        = $pending;

        // A guest: the uploads of his session. All the guests have the user id 0, so they shared one limit: the pending uploads of
        // a few guests stopped the uploads of every other guest (until the task removed them, a day later).
        if (!$this->me->exists()) {
            $mine = KunenaPendingAttachment::guestUploads();
            $own  = 0;

            if ($mine !== []) {
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__kunena_attachments'))
                    ->where($db->quoteName('userid') . ' = 0')
                    ->where($db->quoteName('mesid') . ' = 0')
                    ->whereIn($db->quoteName('id'), $mine);
                $own   = (int) $db->setQuery($query)->loadResult();
            }
        }

        if (KunenaPendingAttachment::overLimit($own, $pending, $maxPending, !$this->me->exists())) {
            throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_PENDING', $maxPending), 400);
        }
    }

    /**
     * Upload files with AJAX.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function upload()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        $upload = KunenaUpload::getInstance();
        // The address of the attachment which the upload made (the location of the answer): the name of the file in the list of
        // the form links to it.
        $location = null;

        // We are converting all exceptions into JSON.
        try {
            if (!Session::checkToken('request')) {
                throw new RuntimeException(Text::_('Forbidden'), 403);
            }

            // PHP drops the file and the fields of a request which is larger than its limit (post_max_size): without its category, the
            // member read "Forbidden". (A file sent as the body of the request has its fields in the address, and none in $_POST.)
            if ($this->input->getMethod() === 'POST' && !$_POST && !$_FILES && str_starts_with($this->input->server->getString('CONTENT_TYPE', ''), 'multipart/')) {
                throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_SIZE'), 400);
            }

            $catid = $this->input->getInt('catid', 0);
            $mesid = $this->input->getInt('mesid', 0);

            if ($mesid) {
                $message = KunenaMessageHelper::get($mesid);
                // The actions of a message are attachment.createimage and attachment.createfile ("attachment.create" is no
                // action: it gave an error 500 for every upload with the number of a message).
                $message->tryAuthorise(stripos($this->input->getString('mime'), 'image/') !== false ? 'attachment.createimage' : 'attachment.createfile');
                $category = $message->getCategory();
            } else {
                $category = KunenaCategoryHelper::get($catid);

                if (!$category->exists()) {
                    throw new RuntimeException(Text::_('Forbidden'), 403);
                }

                if ($category->id) {
                    if (stripos($this->input->getString('mime'), 'image/') !== false) {
                        $category->tryAuthorise('topic.post.attachment.createimage');
                    } else {
                        $category->tryAuthorise('topic.post.attachment.createfile');
                    }
                } elseif (!$this->me->exists() || $this->me->isBanned()) {
                    // No category yet (a new topic): no rule of a category stops a guest or a banned user.
                    throw new RuntimeException(Text::_('COM_KUNENA_NO_ACCESS'), 403);
                }

                if (stripos($this->input->getString('mime'), 'image/') !== false) {
                    $category->tryAuthorise('topic.post.attachment.createimage');
                } else {
                    $category->tryAuthorise('topic.post.attachment.createfile');
                }
            }

            // No file type is allowed to the user (the uploads are switched off for him).
            $extensions = KunenaAttachmentHelper::getExtensions($category->id, $this->me->userid);

            if ($extensions === false) {
                throw new RuntimeException(Text::_('COM_KUNENA_NO_ACCESS'), 403);
            }

            // The files which wait for a message (mesid 0) have a limit: checked at the start of a file (not in the middle of its
            // parts), and again when it is complete (below).
            if ($this->input->getInt('chunkStart', 0) === 0) {
                $this->checkPendingLimit();
            }

            $caption = $this->input->getString('caption');
            $options = [
                'filename'   => $this->input->getString('filename'),
                'size'       => $this->input->getInt('size'),
                'mime'       => $this->input->getString('mime'),
                'hash'       => $this->input->getString('hash'),
                'upload'     => $this->input->getCmd('upload', ''),
                'chunkStart' => $this->input->getInt('chunkStart', 0),
                'chunkEnd'   => $this->input->getInt('chunkEnd', 0),
                'image_type' => 'attachment',
            ];

            // Upload!
            $upload->addExtensions($extensions);
            $response = (object) $upload->ajaxUpload($options);

            if (!empty($response->completed)) {
                // A file is counted only once it is complete: the first parts of several files (sent at once, or one after the
                // other before their last parts) all passed the check of their start, and the limit was passed. The temporary file
                // goes with the refusal (the catch below).
                $this->checkPendingLimit();

                // We have it all, lets create the attachment.
                $uploadFile             = $upload->getProtectedFile();
                [$basename, $extension] = $upload->splitFilename();
                $attachment             = new KunenaAttachment();

                // The name which the editor sent is kept as the upload without JavaScript keeps it: no folder, no control character,
                // and within its column (a longer name was an error of a strict database).
                $attachment->bind(
                    [
                        'mesid'         => 0,
                        'userid'        => (int) $this->me->userid,
                        'protected'     => null,
                        'hash'          => $response->hash,
                        'size'          => $response->size,
                        'folder'        => null,
                        'filetype'      => $response->mime,
                        'filename'      => null,
                        'filename_real' => KunenaAttachmentHelper::getClientFilename($response->filename),
                        'caption'       => $caption,
                        'inline'        => null,
                    ],
                );

                // Resize image if needed.
                if ($attachment->isImage()) {
                    $imageInfo = KunenaImage::getImageFileProperties($uploadFile);

                    // A picture whose pixels do not fit in the memory of PHP is not decoded (it ended the request in a fatal
                    // error, a picture of a few KB can have very many pixels): the file is removed.
                    if (!KunenaImage::canDecode((int) $imageInfo->width, (int) $imageInfo->height, $uploadFile)) {
                        @unlink($uploadFile);

                        throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_IMAGE_TOO_MANY_PIXELS'), 400);
                    }

                    // A limit of 0 is no limit, as for the uploader of the editor: the picture was enlarged to the other limit (0 and
                    // 800 made a picture of 300 x 200 one of 1200 x 800), or the upload ended in a division by zero (both 0).
                    $maxWidth  = (int) $this->config->imageWidth > 0 ? (int) $this->config->imageWidth : (int) $imageInfo->width;
                    $maxHeight = (int) $this->config->imageHeight > 0 ? (int) $this->config->imageHeight : (int) $imageInfo->height;

                    // An animated picture stays as it is (its size in bytes was checked): made smaller it was a still one.
                    if (($imageInfo->width > $maxWidth || $imageInfo->height > $maxHeight) && !KunenaImage::isAnimated($uploadFile)) {
                        // Calculate quality for both JPG and PNG.
                        $quality = $this->config->imageQuality;

                        if ($quality < 1 || $quality > 100) {
                            $quality = 70;
                        }

                        if ($imageInfo->type == IMAGETYPE_PNG) {
                            $quality = \intval(($quality - 1) / 10);
                        }

                        $image = new KunenaImage($uploadFile);
                        $image->correctImageOrientation();
                        $image->shrink((int) $this->config->imageWidth, (int) $this->config->imageHeight);

                        $options = ['quality' => $quality];
                        $image->toFile($uploadFile, $imageInfo->type, $options);

                        unset($image);

                        $attachment->hash = md5_file($uploadFile);
                        $attachment->size = fileSize($uploadFile);
                    }
                }

                if ($attachment->saveFile($uploadFile, $basename, $extension, true)) {
                    $attachment->dispatchAfterUpload();
                }

                // Set id and override response variables just in case if attachment was modified.
                $response->id       = $attachment->id;
                $response->hash     = $attachment->hash;
                $response->size     = $attachment->size;
                $response->mime     = $attachment->filetype;
                $response->filename = $attachment->filename_real;
                $response->inline   = $attachment->inline;

                if ($attachment->id) {
                    $location = $attachment->getUrl(false, true, false);

                    // The upload of a guest belongs to his session: only he can put it into his message.
                    if (!$this->me->exists()) {
                        KunenaPendingAttachment::rememberGuestUpload((int) $attachment->id);
                    }
                }
            }
        } catch (Exception $response) {
            $upload->cleanup();
            $location = null;

            // Use the exception as the response.
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        $json           = new KunenaResponseJson($response);
        $json->location = $location;

        echo $json;

        jexit();
    }

    /**
     * Remove orphaned attachments when submit (which have mesid=0).
     *
     *
     * @throws  Exception
     *
     * @since   Kunena 6.4
     */
    protected function removeOrphanedAttachments(): void
    {
        // Not for a guest: user 0 are all the guests, and their pending uploads are all of his kind (the uploads of every guest who
        // was writing were deleted).
        if (!$this->me->exists()) {
            return;
        }

        $params['file']  = '1';
        $params['image'] = '1';
        $params['mesid'] = '0';

        $attachments = KunenaAttachmentHelper::getByUserid($this->me, $params);

        if ($attachments !== []) {
            $held = KunenaDraftHelper::getHeldAttachments((int) $this->me->userid);

            foreach ($attachments as $attachment) {
                // An upload of a draft waits for the post of the draft.
                if (\in_array((int) $attachment->id, $held, true)) {
                    continue;
                }

                // An upload of the last day may belong to another form which is still being written (another tab, another topic):
                // it stays, as the scheduled task of the pending uploads leaves it. Every pending upload of the user was deleted.
                $path     = $attachment->getPath();
                $fileTime = $path && is_file($path) ? (int) filemtime($path) : null;

                if (!KunenaPendingAttachment::mayRemove($fileTime, time())) {
                    continue;
                }

                $attachment->delete();
            }
        }
    }
}
