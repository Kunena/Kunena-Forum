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

namespace Kunena\Forum\Site\Controllers;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Captcha\Captcha;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaFloodPolicy;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateStars;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\Image\KunenaImageHelper;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\KunenaPrivate\Message\KunenaPrivateMessageFinder;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use stdClass;

/**
 * Kunena Topic Controller
 *
 * @property int catid
 * @property int id
 * @property int mesid
 * @property int return
 *
 * @since   Kunena 2.0
 */
class TopicController extends KunenaController
{
    /**
     * The tasks which change the forum: refused in read-only mode (KunenaController::execute()).
     *
     * @var     string[]
     * @since   Kunena 7.1.4
     */
    protected array $readOnlyRefusedTasks = [
        'setrate', 'upload', 'setinline', 'setprivate', 'removeinlineonattachment', 'removeattachments', 'thankyou', 'unthankyou',
        'subscribe', 'favorite', 'sticky', 'unsticky', 'lock', 'unlock', 'delete', 'undelete', 'permdelete', 'approve', 'move',
        'report', 'vote', 'resetvotes', 'post', 'edit',
    ];

    private const STOPFORUMSPAM_CACHE_TTL = 600;

    private const STOPFORUMSPAM_TIMEOUT = 3;

    public $catid;

    public $return;

    public $id;

    public $mesid;

    /**
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->catid  = $this->app->getInput()->getInt('catid', 0);
        $this->return = $this->app->getInput()->getInt('return', $this->catid);
        $this->id     = $this->app->getInput()->getInt('id', 0);
        $this->mesid  = $this->app->getInput()->getInt('mesid', 0);
    }

    /**
     * Get attachments on edit which was attached to a message with AJAX.
     *
     * @return  void
     *
     * @throws  Exception
     * @throws  null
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
        
        $attachments = KunenaAttachmentHelper::getByMessage($mes_id);
        $list        = [];

        foreach ($attachments as $attach) {
            $object            = new stdClass();
            $object->id        = $attach->id;
            $object->size      = round($attach->size / '1024', 0);
            $object->name      = $attach->filename;
            $object->protected = $attach->protected;
            // No folder: it is the folder of the user who uploaded the file, and the author of an anonymous message is not named.
            $object->caption   = $attach->caption;
            $object->type      = $attach->filetype;
            $object->path      = $attach->getUrl();
            $object->image     = $attach->isImage();
            $object->inline    = $attach->isInline();
            $list['files'][]   = $object;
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

        if ($attachs_id === null) {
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

        // 'none' skips the authorisation of the attachments, so every one of them has to be checked here.
        foreach ($instances as $instance) {
            $this->checkpermissions($instance->userid);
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

        if ($attachs_id === null) {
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
     * @return void
     * @throws Exception
     * @since Kunena 5.1
     */
    protected function changeinline($attachments, $inline)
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

        $this->checkpermissions($instance->userid);

        $this->changeinline($instance, '0');
    }

    /**
     * Check permissions.
     *
     * @return void
     * @throws Exception
     * @since Kunena 5.1
     */
    protected function checkpermissions($attachment_userid)
    {
        if (!$this->canManageAttachment($attachment_userid)) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }
    }

    /**
     * The time (unix) of the last post of the current poster, from every place where it is known: the posts of the user, the
     * posts of the IP address for a guest, and the session (an anonymous post has neither the user nor the IP address).
     *
     * @return  integer[]
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    protected function getLastPostTimes(): array
    {
        $times   = [(int) $this->app->getUserState('com_kunena.lastposttime', 0)];
        $userid  = (int) $this->me->userid;
        $ip      = (string) KunenaUserHelper::getUserIp();
        $query   = $this->db->createQuery();
        $isKnown = $userid > 0 || $ip !== '';

        if ($isKnown) {
            $query->select('MAX(' . $this->db->quoteName('time') . ')')
                ->from($this->db->quoteName('#__kunena_messages'))
                ->where($userid > 0 ? $this->db->quoteName('userid') . ' = ' . $userid : $this->db->quoteName('userid') . ' = 0 AND ' . $this->db->quoteName('ip') . ' = ' . $this->db->quote($ip));
            $this->db->setQuery($query);

            try {
                $times[] = (int) $this->db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $times;
    }

    /**
     * May the current user do this poll action on the topic. A refusal is shown to the user and the action is skipped.
     *
     * @param   object  $topic   The topic of the poll.
     * @param   string  $action  poll.create, poll.edit or poll.delete.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    protected function canUsePoll(object $topic, string $action): bool
    {
        try {
            $topic->tryAuthorise($action);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');

            return false;
        }

        return true;
    }

    /**
     * Keep only the attachments which may be made private together with the message: the ones of the current user or
     * of the author of the message, which are not attached to another message. Anything else (an unknown id, the file
     * of somebody else) is dropped, otherwise the id could be used to read or to lock the attachments of others.
     *
     * @param   array          $ids      The ids sent with the request.
     * @param   KunenaMessage  $message  The message which gets the private part.
     *
     * @return  integer[]
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    protected function filterPrivateAttachmentIds(array $ids, KunenaMessage $message): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));

        if (!$ids || !$this->me->exists()) {
            return [];
        }

        $owners  = [(int) $this->me->userid, (int) $message->userid];
        $allowed = [];

        foreach (KunenaAttachmentHelper::getById($ids, 'none') as $id => $attachment) {
            $unattached = !$attachment->mesid || $attachment->mesid == $message->id;

            if ($attachment->exists() && $unattached && \in_array((int) $attachment->userid, $owners, true)) {
                $allowed[] = (int) $id;
            }
        }

        return $allowed;
    }

    /**
     * Can the current user change an attachment which belongs to the given user: guests never can (their user id 0
     * must not match anything), everybody else needs to own it, or to be a moderator or an administrator.
     *
     * @param   mixed  $attachment_userid  The owner of the attachment, taken from the attachment itself.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    protected function canManageAttachment($attachment_userid): bool
    {
        return $this->me->exists()
            && ($this->me->userid == $attachment_userid || $this->me->isAdmin() || $this->me->isModerator());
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

        if (!$instance->exists()) {
            throw new RuntimeException(Text::_('Not found'), 404);
        }

        // The owner comes from the attachment, never from the request.
        // The file of a message is a part of it: it is removed by who may still edit the message (not after the edit time, in a
        // locked topic). An upload which waits for its message has no message to ask.
        $message  = (int) $instance->mesid ? $instance->getMessage() : null;
        $editable = !$message || !$message->exists() || $message->isAuthorised('edit');

        if ($editable && $this->canManageAttachment($instance->userid)) {
            $editor_text = $this->app->getInput()->get->get('editor_text', '', 'raw');

            $success['text_prepared'] = $instance->removeBBCodeInMessage($editor_text);

            $success['result'] = $instance->delete();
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
     * Load categorytemplate from the category with given catid
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function categorytemplate()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $catid    = $this->app->getInput()->getInt('catid', 0);

        $category = KunenaCategoryHelper::get($catid);

        // The template text of a category is only for those who may read the category: it can be a private one. No
        // category chosen (yet) is an empty template, as before.
        $template = '';

        if ($category->exists()) {
            if (!$category->isAuthorised('read')) {
                throw new RuntimeException(Text::_('Forbidden'), 403);
            }

            $template = $category->topictemplate;
        }

        // Set the MIME type and header for JSON output.
        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo new KunenaResponseJson($template);

        jexit();
    }

    /**
     * Load global rate for the topic
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function loadrate()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $user = $this->app->getIdentity();

        $topicid  = $this->app->getInput()->get('topic_id', 0, 'int');

        // The ratings of a topic are only for those who may read the topic (it can be in a private category).
        $topic = KunenaTopicHelper::get($topicid);

        if (!$topic->exists() || !$topic->isAuthorised('read')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        if ($user->id == 0 || $topic->first_post_userid == $this->me->userid) {
            $response = KunenaRateHelper::getSelected($topicid);
        } else {
            $response = KunenaRateHelper::getRate($topicid, $user->id);
        }

        // Set the MIME type and header for JSON output.
        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo new KunenaResponseJson($response);

        jexit();
    }

    /**
     * Save rate for user logged in by JSON call
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function setrate()
    {
        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }
        $topicid = $this->app->getInput()->get('topic_id', 0, 'int');
        $topic   = KunenaTopicHelper::get($topicid);

        // Only a topic that exists and that the member may read is rated (it can be in a private category).
        if (!$topic->exists() || !$topic->isAuthorised('read')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        // To use rating feature it should be enabled at same time in Kunena configuration and in the category. The category is
        // the one of the topic, not one that the request names.
        if (!$this->config->ratingEnabled || !$topic->getCategory()->allowRatings) {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        // One to five stars: the rating of the topic is the average of what is stored.
        $starid = KunenaRateStars::clean($this->app->getInput()->get('starid', 0, 'int'));

        if ($starid === null) {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        $response = [];

        if ($this->me->exists()) {
            $rate           = KunenaRateHelper::get($topicid);
            $rate->rate     = $starid;
            $rate->topic_id = $topicid;

            $response = $rate->save($this->me);

            $selected = KunenaRateHelper::getSelected($topicid);

            $topic->rating = $selected;
            $topic->save();
        }

        // Set the MIME type and header for JSON output.
        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo $response;

        jexit();
    }

    /**
     * Upload files with AJAX.
     *
     * @return  void
     *
     * @throws  null
     * @since   Kunena 6.0
     */
    public function upload()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        $upload = KunenaUpload::getInstance();

        // We are converting all exceptions into JSON.
        try {
            if (!Session::checkToken('request')) {
                throw new RuntimeException(Text::_('Forbidden'), 403);
            }

            $catid = $this->input->getInt('catid', 0);
            $mesid = $this->input->getInt('mesid', 0);

            if ($mesid) {
                $message = KunenaMessageHelper::get($mesid);
                $message->tryAuthorise('attachment.create');
                $category = $message->getCategory();
            } else {
                $category = KunenaCategoryHelper::get($catid);

                if (!$category->exists()) {
                    throw new RuntimeException(Text::_('Forbidden'), 403);
                }

                if (stripos($this->input->getString('mime'), 'image/') !== false) {
                    $category->tryAuthorise('topic.post.attachment.createimage');
                } else {
                    $category->tryAuthorise('topic.post.attachment.createfile');
                }
            }

            // Not in the middle of the parts of a file.
            if ($this->input->getInt('chunkStart', 0) === 0) {
                $limit = KunenaPendingAttachment::limit((int) $this->config->attachmentLimit, $this->me->exists());

                if (KunenaAttachmentHelper::countPending((int) $this->me->userid, $limit) >= $limit) {
                    throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_UNFINISHED', $limit), 429);
                }
            }

            $caption = $this->input->getString('caption');
            $options = [
                'filename'   => $this->input->getString('filename'),
                'size'       => $this->input->getInt('size'),
                'mime'       => $this->input->getString('mime'),
                'hash'       => $this->input->getString('hash'),
                'chunkStart' => $this->input->getInt('chunkStart', 0),
                'chunkEnd'   => $this->input->getInt('chunkEnd', 0),
                'image_type' => 'attachment',
            ];

            // Upload!
            $upload->addExtensions(KunenaAttachmentHelper::getExtensions($category->id, $this->me->userid));
            $response = (object) $upload->ajaxUpload($options);

            if (!empty($response->completed)) {
                // We have it all, lets create the attachment.
                $uploadFile = $upload->getProtectedFile();
                list($basename, $extension) = $upload->splitFilename();
                $attachment = new KunenaAttachment();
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
                        'filename_real' => $response->filename,
                        'caption'       => $caption,
                        'inline'        => null,
                    ]
                );

                // Resize image if needed.
                if ($attachment->isImage()) {
                    // The image is loaded into memory below: refuse one that is too large for that (a small file can describe
                    // billions of pixels), instead of ending the request with a fatal error.
                    try {
                        KunenaImageHelper::assertSafeFile($uploadFile);
                    } catch (Exception $refused) {
                        @unlink($uploadFile);

                        throw $refused;
                    }

                    $imageInfo = KunenaImage::getImageFileProperties($uploadFile);

                    if ($imageInfo->width > $this->config->imageWidth || $imageInfo->height > $this->config->imageHeight) {
                        // Calculate quality for both JPG and PNG.
                        $quality = $this->config->imageQuality;

                        if ($quality < 1 || $quality > 100) {
                            $quality = 70;
                        }

                        if ($imageInfo->type == IMAGETYPE_PNG) {
                            $quality = \intval(($quality - 1) / 10);
                        }

                        // A turn needs memory for its copies: a photo which is too large for that is turned after it is made smaller.
                        $turned    = KunenaImageHelper::isTurned($uploadFile);
                        $turnFirst = $turned && KunenaImageHelper::needsOrientationFix($uploadFile);
                        $image     = new KunenaImage($uploadFile);

                        if ($turnFirst) {
                            $image->correctImageOrientation();
                        }

                        $image->resize($this->config->imageWidth, $this->config->imageHeight, false);

                        if ($turned && !$turnFirst) {
                            $image->correctImageOrientation();
                        }

                        $options = ['quality' => $quality];
                        $image->toFile($uploadFile, $imageInfo->type, $options);

                        unset($image);

                        $attachment->hash = md5_file($uploadFile);
                        $attachment->size = fileSize($uploadFile);
                    }
                }

                $attachment->saveFile($uploadFile, $basename, $extension, true);

                if (!$this->me->exists()) {
                    // Every guest has the user id 0: the session remembers the uploads of this guest (KunenaMessage::addAttachments()).
                    $guestUploads   = (array) $this->app->getUserState('com_kunena.guest_uploads', []);
                    $guestUploads[] = (int) $attachment->id;
                    $this->app->setUserState('com_kunena.guest_uploads', $guestUploads);
                }

                // Set id and override response variables just in case if attachment was modified.
                $response->id       = $attachment->id;
                $response->hash     = $attachment->hash;
                $response->size     = $attachment->size;
                $response->mime     = $attachment->filetype;
                $response->filename = $attachment->filename_real;
                $response->inline   = $attachment->inline;
            }
        } catch (Exception $response) {
            $upload->cleanup();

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

        echo new KunenaResponseJson($response);

        jexit();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function post()
    {
        $this->id = $this->app->getInput()->getInt('parentid', 0);
        $fields   = [
            'catid'             => $this->catid,
            'name'              => $this->app->getInput()->getString('authorname', $this->me->getName()),
            'email'             => $this->app->getInput()->getString('email', null),
            'subject'           => $this->app->getInput()->post->get('subject', '', 'raw'),
            'message'           => $this->app->getInput()->post->get('message', '', 'raw'),
            'icon_id'           => $this->app->getInput()->getInt('topic_emoticon', null),
            'anonymous'         => $this->app->getInput()->getInt('anonymous', 0),
            'poll_title'        => $this->app->getInput()->getString('poll_title', ''),
            'poll_options'      => $this->app->getInput()->post->get('polloptionsID', [], 'array'),
            'poll_time_to_live' => $this->app->getInput()->getString('poll_time_to_live', 0),
            'subscribe'         => $this->app->getInput()->getInt('subscribeMe', 0),
            'private'           => (string) $this->app->getInput()->getRaw('message_private'),
            'rating'            => 0,
            'params'            => '',
            'quote'             => 0,
        ];

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$this->catid) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ACTION_NO_CATEGORY_SELECTED'), 'error');
            $this->setRedirectBack();

            return;
        }
        
        $this->app->setUserState('com_kunena.postfields', $fields);

        // Need to do to the replacement in case of VBA code is inserted without the bbcode tags [code][/code]
        // Optimized: only perform replacement if the pattern exists in the message
        if (strpos($fields['message'], '"",""') !== false) {
            $fields['message'] = str_replace('"",""', '"", ""', $fields['message']);
        }


        // A text which is too long is refused here (the save refuses it too), before it is parsed: that takes many times its size.
        try {
            KunenaMessage::checkLength($fields['message']);
            KunenaMessage::checkLength($this->privatePart($fields['private']));
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$this->id) {
            // Create topic
            $category = KunenaCategoryHelper::get($this->catid);

            try {
                $category->tryAuthorise('topic.create');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            list($topic, $message) = $category->newTopic($fields);
        } else {
            // Reply topic
            $parent = KunenaMessageHelper::get($this->id);

            try {
                $parent->tryAuthorise('reply');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            list($topic, $message) = $parent->newReply($fields);
            $category = $topic->getCategory();
        }

        if ($this->me->canDoCaptcha()) {
            $app = Factory::getApplication();
            $plugin = $app->get('captcha', '0');

            if ($plugin !== 0 && $plugin !== '0' && $plugin !== '' && $plugin !== null) {
                if (PluginHelper::isEnabled('captcha', $plugin)) {
                    try {
                        $captcha = Captcha::getInstance((string) $plugin, ['namespace' => 'kunena_captcha']);
                        
                        if (!$captcha->checkAnswer($app->getInput()->post->getString('captcha', ''))) {
                            $this->setRedirectBack();
                            return;
                        }
                    } catch (\RuntimeException $e) {
                        $app->enqueueMessage($e->getMessage(), 'error');
                        $this->setRedirectBack();
                        return;
                    }
                }
            }
        }

        $isNew = !$topic->exists();

        // Redirect to full reply instead.
        if ($this->app->getInput()->getString('fullreply')) {
            $this->setRedirect(KunenaRoute::_("index.php?option=com_kunena&view=topic&layout=reply&catid={$fields->catid}&id={$parent->getTopic()->id}&mesid={$parent->id}", false));

            return;
        }

        $dateNowUnix = Factory::getDate()->toUnix();
        
        // Flood protection: the time between two consecutive posts, for a new topic and for a reply.
        if ($this->config->floodProtection && !$this->me->isModerator($category)) {
            $wait = KunenaFloodPolicy::secondsToWait($dateNowUnix, (int) $this->config->floodProtection, $this->getLastPostTimes());

            if ($wait > 0) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_POST_TOPIC_FLOOD', $wait), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // Ignore identical for 5 minutes
        $duplicatetimewindow = $dateNowUnix - 1 * 60;
        $lastTopic           = $topic->getCategory()->getLastTopic();

        if (
            $lastTopic->subject == $topic->subject && $lastTopic->last_post_time >= $duplicatetimewindow
            && $lastTopic->category_id == $topic->category_id && $lastTopic->last_post_id == $topic->last_post_id
            && $lastTopic->id == $topic->id && $lastTopic->last_post_message == $message->message
        ) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_DUPLICATE_IGNORED'), 'error');

            return $this->setRedirect(KunenaRoute::_("index.php?option=com_kunena&view=topic&catid={$category->id}&id={$lastTopic->id}&mesid={$lastTopic->last_post_id}", false));
        }

        // Set topic icon if permitted
        if ($this->config->topicIcons && isset($fields['icon_id']) && $topic->isAuthorised('edit', null, false)) {
            $topic->icon_id = $fields['icon_id'];
        }

        // Check for guest user if the IP, username or email are blacklisted
        if ($category->allowAnonymous && !$this->me->userid) {
            if ($this->checkIfBlacklisted($message)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGES_ERROR_BALCKLISTED'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // Remove IP address
        if (!$this->config->ipTracking) {
            $message->ip = '';
        }

        // If requested: Make message to be anonymous
        if ($fields['anonymous'] && $category->allowAnonymous) {
            $message->makeAnonymous();
        }

        // If configured: Hold posts from guests
        if (!$this->me->userid && $this->config->holdGuestPosts) {
            $message->hold = 1;
        }

        // If configured: Hold posts from users
        if ($this->me->userid && !$this->me->isModerator($category) && $this->me->posts < $this->config->holdNewUsersPosts) {
            $message->hold = 1;
        }

        // Prevent user abort from this point in order to maintain data integrity.
        @ignore_user_abort(true);

        // Mark attachments to be added or deleted.
        $attachments = $this->app->getInput()->get('attachments', [], 'post', 'array');
        $attachment  = $this->app->getInput()->get('attachment', [], 'post', 'array');
        $message->addAttachments(array_keys(array_intersect_key($attachments, $attachment)));
        $message->removeAttachments(array_keys(array_diff_key($attachments, $attachment)));

        // Upload new attachments
        foreach ($_FILES as $key => $file) {
            $intkey = 0;

            if (preg_match('/\D*(\d+)/', $key, $matches)) {
                $intkey = (int) $matches[1];
            }

            if ($file['error'] != UPLOAD_ERR_NO_FILE) {
                $message->uploadAttachment($intkey, $key, $this->catid);
            }
        }

        // Mark attachments being attached to this message as active.
        foreach ($message->getAttachmentsToAdd() as $attachmentToAdd) {
            $attachmentToAdd->status = 1;

            try {
                $attachmentToAdd->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        if ($this->config->urlSubjectTopic) {
            $url_subject = $this->checkURLInSubject($message->subject);

            if ($url_subject) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGES_ERROR_URL_IN_SUBJECT'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        $private = $this->privatePart($fields['private']);

        if (!$this->me->checkUserAllowedLinksImages()) {
            $message->message = $this->removeLinksInMessage($message->message);

            // Also in the private part, which the rules of the text did not look at.
            if (trim($private) !== '') {
                $private = (string) $this->removeLinksInMessage($private);
            }

            if (!$message->message && trim($private) === '') {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGE_EMPTY_LINKS_IMAGES_REMOVED_NOT_ALLOWED'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // Make sure that message has visible content (text, images or objects) to be shown.
        $html = KunenaParser::parseBBCode($message->message);
        $text = $html;

        if (!preg_match('!(<img |<object |<iframe )!', $text)) {
            $text = trim(OutputFilter::cleanText($text));
        }

        if (!$text) {
            if (trim($private) !== '') {
                // Allow empty message if private message part has been filled up by setting a timestapm to avoid the identical message error.
                $date = new Date();
                $message->message = trim($message->message) ? $message->message : "[PRIVATE={$message->userid}{$date->getTimestamp()}]";
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // In the HTML: the plain text leaves out the address of a link with formatted text ([url=...][b]...[/b][/url]), and any number
        // of such links passed. With the links of the private part: any number of them was sent to its receiver.
        $maxlinks = $this->checkMaxLinks($html . ' ' . KunenaParser::parseBBCode($private), $topic);

        if (!$maxlinks) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_SPAM_LINK_PROTECTION'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Activity integration
        $activity = KunenaFactory::getActivityIntegration();

        if ($message->hold == 0) {
            if (!$topic->exists()) {
                $activity->onBeforePost($message);
            } else {
                $activity->onBeforeReply($message);
            }
        } else {
            $activity->onBeforeHold($message);
        }

        // Save message
        try {
            $message->save();

            // Remembered for the flood protection: a message of an anonymous post keeps no user and no IP address.
            $this->app->setUserState('com_kunena.lastposttime', $dateNowUnix);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // Save IP address of user
        if ($this->config->ipTracking) {
            $this->me->ip = $message->ip;
            $this->me->save();
        }

        if ($this->me->isModerator($category) && $this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_ACTION,
                $isNew ? KunenaLog::LOG_TOPIC_CREATE : KunenaLog::LOG_POST_CREATE,
                ['mesid' => $message->id, 'parentid' => $this->id],
                $category,
                $topic
            );
        }

        // Message has been sent, we can now clear saved form
        $this->app->setUserState('com_kunena.postfields', null);

        // Create Poll
        $poll_title   = $fields['poll_title'];
        $poll_options = $fields['poll_options'];

        if (!empty($poll_options) && !empty($poll_title) && $this->canUsePoll($topic, 'poll.create')) {
            $poll        = $topic->getPoll();
            $poll->title = $poll_title;

            if (!empty($fields['poll_time_to_live'])) {
                $polltimetolive       = new Date($fields['poll_time_to_live']);
                $poll->polltimetolive = $polltimetolive->toSql();
            }

            $poll->setOptions($poll_options);

            try {
                $poll->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }

            $topic->poll_id = $poll->id;

            try {
                $topic->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_CREATED'), 'success');
        }

        // Removed orphaned attachments (one has added on the form and removed after before to submit)        
        $this->removeOrphanedAttachments();

        // Post Private message
        try {
            $this->postPrivate($message, $private);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }

        $message->processNotification();

        // Now try adding any new subscriptions if asked for by the poster
        $usertopic = $topic->getUserTopic();

        if ($fields['subscribe'] && !$usertopic->subscribed) {
            try {
                $topic->subscribe(1);

                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUBSCRIBED_TOPIC'), 'success');

                // Activity integration
                $activity = KunenaFactory::getActivityIntegration();
                $activity->onAfterSubscribe($topic, 1);
            } catch (Exception $e) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_SUBSCRIBED_TOPIC') . ' ' . $e->getMessage(), 'error');
            }
        }

        if ($message->hold == 1) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCES_REVIEW'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_POSTED'), 'success');
        }

        $category = KunenaCategoryHelper::get($this->return);

        if ($message->isAuthorised('read', null, false) && $this->id) {
            $this->setRedirect($message->getUrl($category, false));
        } elseif ($topic->isAuthorised('read', null, false)) {
            $this->setRedirect($topic->getUrl($category, false));
        } else {
            $this->setRedirect($category->getUrl(null, false));
        }
    }

    /**    
     * Remove orhpaned attachments when submit (which have mesid=0).
     *    
     * @return  void
     *    
     * @throws  Exception
     * 
     * @since   Kunena 6.4
     */
    protected function removeOrphanedAttachments()
    {
        // protected on purpose: a public method of a controller is a task which anybody can start with a link, and this one
        // deletes the pending uploads of the user. It is only called by post() and edit(), which check their own token.
        $params['file'] = '1';
        $params['image'] = '1';
        $params['mesid'] = '0';

        $attachments = KunenaAttachmentHelper::getByUserid($this->me, $params);

        if (!empty($attachments)) {
            // Every guest has the user id 0: only the uploads of this session are deleted, the others belong to guests who may
            // still be writing their post.
            $guestUploads = $this->me->exists() ? null : (array) $this->app->getUserState('com_kunena.guest_uploads', []);

            foreach ($attachments as $attachment) {
                if ($guestUploads === null || \in_array((int) $attachment->id, $guestUploads, true)) {
                    $attachment->delete();
                }
            }
        }
    }

    /**
     * Check if the IP, username or email address given are blacklisted
     *
     * @param   string  $message  message
     *
     * @return  boolean
     *
     * @since   Kunena 6
     */
    protected function checkIfBlacklisted($message)
    {
        $ip    = trim((string) $message->ip);
        $name  = trim((string) $message->name);
        $email = trim((string) $message->email);

        // Prepare the request to stopforumspam
        if (KunenaUserHelper::isIPv6($ip)) {
            $ip = '[' . $ip . ']';
        }

        $url = 'https://api.stopforumspam.org/api';
        $requestData = [
            'ip' => $ip,
        ];

        if (!empty($name)) {
            $requestData['username'] = $name;
        }

        if (!empty($email)) {
            $requestData['email'] = $email;
        }

        // Keep a stable field order so identical lookups share the same cache key.
        ksort($requestData);

        $payload = json_encode($requestData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return false;
        }

        $cacheKey = 'stopforumspam.' . sha1($payload);
        $options  = [
            'defaultgroup' => 'com_kunena_stopforumspam',
            'caching'      => true,
            'lifetime'     => self::STOPFORUMSPAM_CACHE_TTL,
        ];
        $cache    = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('callback', $options);

        return (bool) $cache->get(
            function () use ($payload, $url) {
                $options = new Registry();
                $options->set('userAgent', KunenaForum::version());

                $http = (new HttpFactory())->getHttp($options);

                try {
                    $response = $http->post($url, $payload, [
                        'Accept'       => 'application/json',
                        'Content-Type' => 'application/json',
                    ], self::STOPFORUMSPAM_TIMEOUT);
                } catch (\RuntimeException $e) {
                    return false;
                }

                if ($response->getStatusCode() !== 200) {
                    return false;
                }

                $result = json_decode((string) $response->getBody(), true);

                if (!is_array($result) || empty($result['success'])) {
                    return false;
                }

                return (isset($result['ip']['appears']) && $result['ip']['appears'])
                    || (isset($result['username']['appears']) && $result['username']['appears'])
                    || (isset($result['email']['appears']) && $result['email']['appears']);
            },
            [],
            $cacheKey
        );
    }

    /**
     * Check if title of topic or message contains URL to limit part of spam
     *
     * @param   string  $subject  subject
     *
     * @return  boolean
     *
     * @internal param string $usbject
     *
     * @since    Kunena 6.0
     */
    protected function checkURLInSubject($subject)
    {
        if ($this->config->urlSubjectTopic) {
            preg_match_all('/\b(?:(?:https?|ftp):\/\/|www\.)[-a-z0-9+&@#\/%?=~_|!:,.;]*[-a-z0-9+&@#\/%=~_|]/i', $subject, $matches);

            $ignore = false;

            foreach ($matches as $match) {
                if (!empty($match)) {
                    $ignore = true;
                }
            }

            return $ignore;
        }

        return true;
    }

    /**
     * Remove links in message content
     *
     * @param $text
     *
     * @return array|string|string[]|null
     * @since Kunena 5.2.0
     */
    protected function removeLinksInMessage($text)
    {
        // Every tag of a link, an image or an e-mail address, in any case and also without a value ([img]http://93.184.216.34/a[/img],
        // [URL=...]): only [url=...] and [img=...] in lower case went, and the pattern below finds no address of an IP or of a
        // domain in other letters, so those links and images were posted. Then every address with a scheme.
        $text = self::removeLinkTags((string) $text);
        $text = (string) preg_replace('#(?:https?|ftp)://\S+#iu', '', $text);

        // Once more: what was around a tag can be a tag now.
        $text = self::removeLinkTags($text);

        // When the bbcode urls and images are removed just remove the others links. An address without a scheme is looked for at the
        // start of a run of its characters only: it is found there, or nowhere in the run (a long run was read again from each letter).
        $text = (string) preg_replace('/(https?:\/\/|(?<![\da-z\.-]))([\da-z\.-]+)\.([a-z\.]{2,6})([\/\w \.-]*)(#?[\w \.-]*)(\??[\w \.-]*)(\=?[\w \.-]*)/i', '', $text);

        $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SAVED_WITHOUT_LINKS_AND_IMAGES'), 'success');

        return $text;
    }

    /**
     * Take the tags [url], [img] and [email] out of a text, from the opening tag to the first closing tag of its name. The text is read
     * once: an expression read the rest of it again for each tag which is never closed, and a post of such tags kept the server busy.
     *
     * @param   string  $text  The text.
     *
     * @return  string  Empty when the text is not UTF-8.
     *
     * @since   Kunena 7.1.4
     */
    private static function removeLinkTags(string $text): string
    {
        if (preg_match_all('/\[(url|img|email)\b|\[\/(url|img|email)\s*+\]/iu', $text, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === false) {
            return '';
        }

        // The closing tags of each name (place, end), the last one first: the ones which are behind are taken off the end.
        $closing = ['url' => [], 'img' => [], 'email' => []];

        foreach (array_reverse($tags) as $tag) {
            if (isset($tag[2])) {
                $closing[strtolower($tag[2][0])][] = [$tag[0][1], $tag[0][1] + \strlen($tag[0][0])];
            }
        }

        $kept    = '';
        $from    = 0;
        $bracket = -1;

        foreach ($tags as $tag) {
            $start = $tag[0][1];

            if (isset($tag[2]) || $start < $from) {
                continue;
            }

            // The end of the opening tag.
            if ($bracket < $start) {
                $bracket = strpos($text, ']', $start);

                if ($bracket === false) {
                    break;
                }
            }

            $name = strtolower($tag[1][0]);

            while ($closing[$name] && end($closing[$name])[0] <= $bracket) {
                array_pop($closing[$name]);
            }

            if ($closing[$name]) {
                $kept .= substr($text, $from, $start - $from);
                $from  = end($closing[$name])[1];
            }
        }

        return $kept . substr($text, $from);
    }

    /**
     * Check in the text the max links
     *
     * @param   string  $text   text
     * @param   object  $topic  topic
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function checkMaxLinks($text, $topic)
    {
        $category = $topic->getCategory();

        if ($this->me->isAdmin() || $this->me->isModerator($category)) {
            return true;
        }

        // The links of the eBay and X widgets are not counted: the widgets are left out of the text. One widget skipped the whole
        // count, so a post with a widget could have any number of links.
        $text = (string) preg_replace(['/<div class=\"kunena_ebay_widget\"(.*?)>(.*?)<\/div>/s', '/<div id=\"kunena_x_widget\"(.*?)>(.*?)<\/div>/s'], '', (string) $text);
        $read = preg_last_error() === PREG_NO_ERROR;

        // The text is the HTML of the message, or its plain text (without images) where a link is "text (url)". The links of the
        // HTML are counted when it has some: a "(domain.tld)" in the text of a post with an image counted that one instead of
        // all its links.
        if (preg_match('/<a\s[^>]*href=/i', $text)) {
            $found = preg_match_all("/<a\s[^>]*href=\"([^\"]*)\"[^>]*>(.*)<\/a>/siU", $text, $matches);
        } else {
            // No part can match in two ways: a text as (1.11//////// was tried in so many ways that a small post kept the server busy.
            // The address goes to the bracket which ends it, or to one in it without its partner.
            $found = preg_match_all(
                '@\(((?:https?://)?[-\w]++(?:\.++[-\w]++)++(?::\d++)?(?:[/?\#][^\s()]*+(?:\([^\s()]*+\)[^\s()]*+)*+(?:(?=[()])|(?<=\)))|(?=\))))@',
                $text,
                $matches
            );
        }

        // The links of a text which the expressions can not read are not counted: such a post is refused, not posted with any number.
        if (!$read || $found === false) {
            return (bool) $topic->isAuthorised('approve');
        }

        $countlink = \count($matches[0]);

        // Ignore internal links
        foreach ($matches[1] as $link) {
            $uri  = Uri::getInstance($link);
            $host = $uri->getHost();

            // The cms will catch most of these well
            if (empty($host) || Uri::isInternal($link)) {
                $countlink--;
            }
        }

        if (!$topic->isAuthorised('approve') && $countlink >= (int) $this->config->maxLinks + 1) {
            return false;
        }

        return true;
    }

    /**
     * The private part which is saved with a post: none for a visitor.
     *
     * @param   string  $text  The text of the form.
     *
     * @return  string
     *
     * @since   Kunena 7.1.5
     */
    protected function privatePart(string $text): string
    {
        return $this->me->userid ? $text : '';
    }

    /**
     * The private part which the author of a message saved with it.
     *
     * @param   KunenaMessage  $message  The message.
     *
     * @return  KunenaPrivateMessage  An empty one when there is none.
     *
     * @throws  Exception
     * @since   Kunena 7.1.5
     */
    protected function savedPrivatePart(KunenaMessage $message): KunenaPrivateMessage
    {
        $finder = new KunenaPrivateMessageFinder();
        $finder
            ->filterByMessage($message)
            ->where('parent_id', '=', 0)
            ->where('author_id', '=', $message->userid)
            ->order('id')
            ->limit(1);

        return $finder->firstOrNew();
    }

    /**
     * Save private data from message
     *
     * @param   KunenaMessage  $message  message
     * @param   string         $body     The text of the private part, checked as the text of the message is.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function postPrivate(KunenaMessage $message, string $body)
    {
        if (!$this->me->userid) {
            return;
        }

        $attachIds = $this->input->get('attachment_private', [], 'array');

        if (!trim($body) && !$attachIds) {
            return;
        }

        $attachIds = $this->filterPrivateAttachmentIds(explode(',', (string) $attachIds[0]), $message);

        if (!trim($body) && !$attachIds) {
            return;
        }

        $moderator          = $this->me->isModerator($message->getCategory());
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

        if ($pAuthor->exists() && ($moderator || $pAuthor->isModerator($message->getCategory()))) {
            // Attach receiver (but only if moderator either posted or replied parent post).
            if ($pAuthor->exists()) {
                $private->users()->add($pAuthor->userid);
            }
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
     * @return  void
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function edit()
    {
        $this->id = $this->app->getInput()->getInt('mesid', 0);

        $message = KunenaMessageHelper::get($this->id);
        $topic   = $message->getTopic();
        $fields  = [
            'name'              => $this->app->getInput()->getString('authorname', $message->name),
            'email'             => $this->app->getInput()->getString('email', $message->email),
            'subject'           => $this->app->getInput()->post->get('subject', '', 'raw'),
            'message'           => $this->app->getInput()->post->get('message', '', 'raw'),
            'modified_reason'   => $this->app->getInput()->getString('modified_reason', $message->modified_reason),
            'icon_id'           => $this->app->getInput()->getInt('topic_emoticon', $topic->icon_id),
            'anonymous'         => $this->app->getInput()->getInt('anonymous', 0),
            'poll_title'        => $this->app->getInput()->getString('poll_title', null),
            'poll_options'      => $this->app->getInput()->get('polloptionsID', [], 'array'),
            'poll_time_to_live' => $this->app->getInput()->getString('poll_time_to_live', 0),
            'subscribe'         => $this->app->getInput()->getInt('subscribeMe', 0),
            'private'           => (string) $this->input->getRaw('message_private'),
            'params'            => '',
        ];

        // A request without a valid token may come from another site, so nothing of it is kept in the session: the data
        // is shown again in the edit form, and a forged request could otherwise put its own values in the form of the user.
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        try {
            $message->tryAuthorise('edit');

            // As in post(): before the text is parsed.
            KunenaMessage::checkLength($fields['message'], \strlen((string) $message->message));

            if ($this->privatePart($fields['private']) !== '') {
                KunenaMessage::checkLength($fields['private'], \strlen((string) $this->savedPrivatePart($message)->body));
            }
        } catch (Exception $e) {
            $this->app->setUserState('com_kunena.postfields', $fields);
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // Load language file from the template.
        KunenaFactory::getTemplate()->loadLanguage();

        // Update message contents
        $message->edit($fields);

        // The author of the message started the topic. Before the message becomes anonymous: its author is then 0, as the author of
        // the topic of a guest is.
        $startedTopic = (int) $message->userid > 0 && (int) $topic->first_post_userid === (int) $message->userid;

        // If requested: Make message to be anonymous
        if ($fields['anonymous'] && $message->getCategory()->allowAnonymous) {
            $message->makeAnonymous();
        }

        // Prevent user abort from this point in order to maintain data integrity.
        @ignore_user_abort(true);

        // Mark attachments to be added or deleted.
        $attachments = $this->app->getInput()->get('attachments', [], 'post', 'array');
        $attachment  = $this->app->getInput()->get('attachment', [], 'post', 'array');

        $addList    = array_keys(array_intersect_key($attachments, $attachment));
        $addList    = ArrayHelper::toInteger($addList);
        $removeList = array_keys(array_diff_key($attachments, $attachment));
        $removeList = ArrayHelper::toInteger($removeList);

        $message->addAttachments($addList);
        $message->removeAttachments($removeList);

        // Upload new attachments
        foreach ($_FILES as $key => $file) {
            $intkey = 0;

            if (preg_match('/\D*(\d+)/', $key, $matches)) {
                $intkey = (int) $matches[1];
            }

            if ($file['error'] != UPLOAD_ERR_NO_FILE) {
                $message->uploadAttachment($intkey, $key, $this->catid);
            }
        }

        // Mark attachments being attached to this message as active.
        foreach ($message->getAttachmentsToAdd() as $attachmentToAdd) {
            $attachmentToAdd->status = 1;

            try {
                $attachmentToAdd->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        $url_subject = $this->checkURLInSubject($message->subject);

        if ($url_subject && $this->config->urlSubjectTopic) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGES_ERROR_URL_IN_SUBJECT'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Set topic icon if permitted
        if ($this->config->topicIcons && isset($fields['icon_id']) && $topic->isAuthorised('edit', null)) {
            $topic->icon_id = $fields['icon_id'];
        }

        // Check if we are editing first post and update topic if we are!
        if ($topic->first_post_id == $message->id || $this->config->allowChangeSubject && $startedTopic || $this->me->isModerator()) {
            $topic->subject = $fields['subject'];
        }

        $private = $this->privatePart($fields['private']);

        if (!$this->me->checkUserAllowedLinksImages()) {
            $message->message = $this->removeLinksInMessage($message->message);

            // Also in the private part, which the rules of the text did not look at.
            if (trim($private) !== '') {
                $private = (string) $this->removeLinksInMessage($private);
            }

            if (!$message->message && trim($private) === '') {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_MESSAGE_EMPTY_LINKS_IMAGES_REMOVED_NOT_ALLOWED'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        // If user removed all the text and message doesn't contain images or objects, delete the message instead.
        $html = KunenaParser::parseBBCode($message->message);
        $text = $html;

        if (!preg_match('!(<img |<object |<iframe )!', $text)) {
            $text = trim(OutputFilter::cleanText($text));
        }

        if (!$text && $this->config->userDeleteMessage == 1) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE'), 'error');

            return;
        } elseif (!$text) {
            if (trim($private) !== '') {
                // Allow empty message if private message part has been filled up.
                $message->message = trim($message->message) ? $message->message : "[PRIVATE={$message->userid}]";
            } else {
                // Reload message (we don't want to change it).
                $message->load();

                try {
                    $message->publish(KunenaForum::DELETED);
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }

                if ($message->publish(KunenaForum::DELETED)) {
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_DELETE'), 'success');
                }

                $this->setRedirect($message->getUrl($this->return, false));

                return;
            }
        }

        // In the HTML: the plain text leaves out the address of a link with formatted text ([url=...][b]...[/b][/url]), and any number
        // of such links passed. With the links of the private part: any number of them was sent to its receiver.
        $maxlinks = $this->checkMaxLinks($html . ' ' . KunenaParser::parseBBCode($private), $topic);

        if (!$maxlinks) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_SPAM_LINK_PROTECTION'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Activity integration
        $activity = KunenaFactory::getActivityIntegration();
        $activity->onBeforeEdit($message);

        // Save message
        try {
            $message->save();
        } catch (Exception $e) {
            $this->app->setUserState('com_kunena.postfields', $fields);
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $isMine = $this->me->userid == $message->userid;

        if ($this->config->logModeration) {
            KunenaLog::log(
                $isMine ? KunenaLog::TYPE_ACTION : KunenaLog::TYPE_MODERATION,
                KunenaLog::LOG_POST_EDIT,
                ['mesid' => $message->id, 'reason' => $fields['modified_reason']],
                $topic->getCategory(),
                $topic,
                !$isMine ? $message->getAuthor() : null
            );
        }

        $subscribe = $this->app->getInput()->getInt('subscribeMe');
        $usertopic = $topic->getUserTopic();

        if ($topic->isAuthorised('subscribe')) {
            if ($subscribe) {
                $usertopic->subscribed = 1;
            } else {
                $usertopic->subscribed = 0;
            }

            $usertopic->save();
        }

        $poll_title = $fields['poll_title'];

        if ($poll_title !== null) {
            // Save changes into poll
            $poll_options = $fields['poll_options'];
            $poll         = $topic->getPoll();

            if (!empty($poll_options) && !empty($poll_title)) {
                $poll->title = $poll_title;

                if (!empty($fields['poll_time_to_live'])) {
                    $polltimetolive       = new Date($fields['poll_time_to_live']);
                    $poll->polltimetolive = $polltimetolive->toSql();
                }

                $poll->setOptions($poll_options);

                if (!$topic->poll_id) {
                    // Create a new poll
                    if ($this->canUsePoll($topic, 'poll.create')) {
                        try {
                            $poll->save();
                        } catch (Exception $e) {
                            $this->app->enqueueMessage($e->getMessage(), 'error');
                        }

                        $topic->poll_id = $poll->id;
                        $topic->save();
                        $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_CREATED'), 'success');
                    }
                } else {
                    if (($this->config->allowUserEditPoll || (!$this->config->allowUserEditPoll && !$poll->getUserCount())) && $this->canUsePoll($topic, 'poll.edit')) {
                        // Edit existing poll
                        try {
                            $poll->save();
                        } catch (Exception $e) {
                            $this->app->enqueueMessage($e->getMessage(), 'error');
                        }

                        $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_EDITED'), 'success');
                    }
                }
            } elseif ($poll->exists() && $topic->isAuthorised('poll.edit') && $this->canUsePoll($topic, 'poll.delete')) {
                // Delete poll
                try {
                    $poll->delete();
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }

                $this->app->enqueueMessage(Text::_('COM_KUNENA_POLL_DELETED'), 'success');
            }
        }

        // Removed orphaned attachments (one has added on the form and removed after before to submit)
        $this->removeOrphanedAttachments();

        // Edit Private message.
        $this->editPrivate($message, $private);

        $activity->onAfterEdit($message);

        $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_EDIT'), 'success');

        if ($message->hold == 1) {
            // If user cannot approve message by himself, send email to moderators.
            if (!$topic->isAuthorised('approve')) {
                $message->processNotification();
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_GEN_MODERATED'), 'success');
        }

        // Redirect edit first message when category is under review
        if ($message->hold == 1 && $message->getCategory()->review && $topic->first_post_id == $message->id && !$this->me->isModerator()) {
            $this->setRedirect($message->getCategory()->getUrl($this->return, false));
        } else {
            $this->setRedirect($message->getUrl($this->return, false));
        }
    }

    /**
     * Load private data information when edit message
     *
     * @param   KunenaMessage  $message  message
     * @param   string         $body     The text of the private part, checked as the text of the message is.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function editPrivate(KunenaMessage $message, string $body)
    {
        if (!$this->me->userid) {
            return;
        }

        $attachIds = $this->input->get('attachment_private', [], 'array');

        if (!$message->message && !trim($body) && !$attachIds) {
            return;
        }

        if (isset($attachIds[0])) {
            $attachIds = explode(',', $attachIds[0]);
        }

        $private = $this->savedPrivatePart($message);

        if (!$private->exists()) {
            $this->postPrivate($message, $body);

            return;
        }

        $private->subject = $message->subject;
        $attachs = $message->getAttachments();
       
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
        }

        try {
            $private->save();
        } catch (Exception $e) {
            KunenaError::displayDatabaseError($e);
        }
    }

    /**
     * @return  void
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function thankyou()
    {
        $type = $this->app->getInput()->getString('task');
        $this->setThankyou($type);
    }

    /**
     * @param   string  $type  type
     *
     * @return  void
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function setThankyou($type)
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $message = KunenaMessageHelper::get($this->mesid);

        try {
            $message->tryAuthorise($type);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }

        $category            = KunenaCategoryHelper::get($this->catid);
        $thankyou            = KunenaMessageThankyouHelper::get($this->mesid);
        $activityIntegration = KunenaFactory::getActivityIntegration();

        if ($type == 'thankyou') {
            try {
                $thankyou->save($this->me);
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_THANKYOU_SUCCESS'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_ACTION,
                    KunenaLog::LOG_POST_THANKYOU,
                    ['mesid' => $message->id],
                    $category,
                    $message->getTopic(),
                    $message->getAuthor()
                );
            }

            $activityIntegration->onAfterThankyou($this->me->userid, $message->userid, $message);
        } else {
            try {
                $thankyou->delete($this->me);
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_THANKYOU_REMOVED_SUCCESS'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_POST_UNTHANKYOU,
                    ['mesid' => $message->id, 'userid' => $message->userid],
                    $category,
                    $message->getTopic(),
                    $message->getAuthor()
                );
            }

            $activityIntegration->onAfterUnThankyou($this->me->userid, $message->userid, $message);
        }

        $this->setRedirect($message->getUrl($category->exists() ? $category->id : $message->catid, false));
    }

    /**
     * @return  void
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function unthankyou()
    {
        $type = $this->app->getInput()->getString('task');
        $this->setThankyou($type);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function subscribe()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        try {
            $topic->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- aborts
        }

        try {
            $topic->subscribe(1);

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUBSCRIBED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSubscribe($topic, 1);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_SUBSCRIBED_TOPIC') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function unsubscribe()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        if ($topic->isAuthorised('read')) {
            try {
                $topic->subscribe(0);
            } catch (Exception $e) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_UNSUBSCRIBED_TOPIC') . ' ' . $e->getMessage(), 'error');
                $this->setRedirectBack();
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_UNSUBSCRIBED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSubscribe($topic, 0);
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function favorite()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        try {
            $topic->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- aborts
        }

        try {
            $topic->favorite(1);

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_FAVORITED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterFavorite($topic, 1);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_FAVORITED_TOPIC') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function unfavorite()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        try {
            $topic->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- aborts
        }
            
        try {
            $topic->favorite(0);

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_UNFAVORITED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterFavorite($topic, 0);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_UNFAVORITED_TOPIC') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function sticky()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        try {
            $topic->tryAuthorise('sticky');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- aborts
        }
            
        try {
            $topic->sticky(1);

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_SET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_TOPIC_STICKY,
                    [],
                    $topic->getCategory(),
                    $topic
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSticky($topic, 1);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_NOT_SET') . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function unsticky()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        try {
            $topic->tryAuthorise('sticky');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }

        if ($topic->sticky(0)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_UNSET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_TOPIC_UNSTICKY,
                    [],
                    $topic->getCategory(),
                    $topic
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSticky($topic, 0);
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_NOT_UNSET'), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function lock()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        try {
            $topic->tryAuthorise('lock');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }

        if ($topic->lock(1)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_SET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_TOPIC_LOCK,
                    [],
                    $topic->getCategory(),
                    $topic
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterLock($topic, 1);
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_NOT_SET'), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function unlock()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        try {
            $topic->tryAuthorise('lock');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }

        if ($topic->lock(0)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_UNSET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_TOPIC_UNLOCK,
                    [],
                    $topic->getCategory(),
                    $topic
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterLock($topic, 0);
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_NOT_UNSET'), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function delete()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->mesid) {
            // Delete message
            $message = $target = KunenaMessageHelper::get($this->mesid);
            $topic   = $message->getTopic();
            $log     = KunenaLog::LOG_POST_DELETE;
            $hold    = KunenaForum::DELETED;
            $msg     = Text::_('COM_KUNENA_POST_SUCCESS_DELETE');
        } else {
            // Delete topic
            $topic = $target = KunenaTopicHelper::get($this->id);
            $log   = KunenaLog::LOG_TOPIC_DELETE;
            $hold  = KunenaForum::TOPIC_DELETED;
            $msg   = Text::_('COM_KUNENA_TOPIC_SUCCESS_DELETE');
        }

        $category = $topic->getCategory();
        
        try {
            $target->tryAuthorise('delete');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }
            
        try {
            $target->publish($hold);

            if ($this->config->logModeration) {
                KunenaLog::log(
                    $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                    $log,
                    isset($message) ? ['mesid' => $message->id] : [],
                    $category,
                    $topic
                );
            }

            $this->app->enqueueMessage($msg, 'success');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if (!$target->isAuthorised('read')) {
            if ($target instanceof KunenaMessage && $target->getTopic()->isAuthorised('read')) {
                $target = $target->getTopic();
                $target = KunenaMessageHelper::get($target->last_post_id);
            } else {
                $target = $target->getCategory();
            }
        }

        $this->setRedirect($target->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function undelete()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->mesid) {
            // Undelete message
            $message = $target = KunenaMessageHelper::get($this->mesid);
            $topic   = $message->getTopic();
            $log     = KunenaLog::LOG_POST_UNDELETE;
            $msg     = Text::_('COM_KUNENA_POST_SUCCESS_UNDELETE');
        } else {
            // Undelete topic
            $topic = $target = KunenaTopicHelper::get($this->id);
            $log   = KunenaLog::LOG_TOPIC_UNDELETE;
            $msg   = Text::_('COM_KUNENA_TOPIC_SUCCESS_UNDELETE');
        }

        $category = $topic->getCategory();

        try {
            $target->tryAuthorise('undelete');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }
        
        try {
            $target->publish(KunenaForum::PUBLISHED);

            if ($this->config->logModeration) {
                KunenaLog::log(
                    $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                    $log,
                    isset($message) ? ['mesid' => $message->id] : [],
                    $category,
                    $topic
                );
            }

            $this->app->enqueueMessage($msg, 'success');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirect($target->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function permdelete()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->mesid) {
            // Delete message
            $message = $target = KunenaMessageHelper::get($this->mesid);
            $log     = KunenaLog::LOG_POST_DESTROY;
            $topic   = KunenaTopicHelper::get($target->getTopic());

            if ($topic->attachments > 0) {
                $topic->attachments = $topic->attachments - 1;
                $topic->save(false);
            }
        } else {
            // Delete topic
            $topic = $target = KunenaTopicHelper::get($this->id);
            $log   = KunenaLog::LOG_TOPIC_DESTROY;
        }

        $category = $topic->getCategory();
        
        try {
            $topic->tryAuthorise('permdelete');

            // The message itself too: with the deleted posts for the administrators only, a moderator who may delete for good destroyed a
            // post of the trash which he may not see. Not its own 'permdelete', which is for the administrators only.
            if (isset($message)) {
                $message->tryAuthorise('read');
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }

        try {            
            $target->delete();

            if ($this->config->logModeration) {
                KunenaLog::log(
                    $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                    $log,
                    isset($message) ? ['mesid' => $message->id] : [],
                    $category,
                    $topic
                );
            }

            if ($topic->exists()) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_DELETE'), 'success');
                $url = $topic->getUrl($this->return, false);
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_SUCCESS_DELETE'), 'success');
                $url = $topic->getCategory()->getUrl($this->return, false);
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if (isset($url)) {
            $this->setRedirect($url);
        }
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function approve()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Load language file from the template.
        KunenaFactory::getTemplate()->loadLanguage();

        if ($this->mesid) {
            // Approve message
            $target  = KunenaMessageHelper::get($this->mesid);
            $message = $target;
            $log     = KunenaLog::LOG_POST_APPROVE;
        } else {
            // Approve topic
            $target  = KunenaTopicHelper::get($this->id);
            $message = KunenaMessageHelper::get($target->first_post_id);
            $log     = KunenaLog::LOG_TOPIC_APPROVE;
        }

        $topic    = $message->getTopic();
        $category = $topic->getCategory();

        try {
            $target->tryAuthorise('approve');            
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($target->getUrl($this->return, false));
            return; // -- abort
        }
        
        try {
            $target->publish(KunenaForum::PUBLISHED);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                $log,
                ['mesid' => $message->id],
                $category,
                $topic,
                $message->getAuthor()
            );
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_SUCCESS'), 'success');

        // Only email if message wasn't modified by the author before approval
        // TODO: this is just a workaround for #1862, we need to find better solution.

        $modifiedByAuthor = ($message->modified_by == $message->userid);

        if (!$modifiedByAuthor) {
            $target->sendNotification(null, true, true);
        }

        $this->setRedirect($target->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function move()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topicId        = $this->app->getInput()->getInt('id', 0);
        $messageId      = $this->app->getInput()->getInt('mesid', 0);
        $targetCategory = $this->app->getInput()->getInt('targetcategory', 0);
        $targetTopic    = $this->app->getInput()->getInt('targettopic', 0);

        if ($messageId) {
            $message = $object = KunenaMessageHelper::get($messageId);
            $topic   = $message->getTopic();
        } else {
            $topic   = $object = KunenaTopicHelper::get($topicId);
            $message = KunenaMessageHelper::get($topic->first_post_id);
        }

        // A message stays in its topic unless the moderator chose a target topic: submitting the form without a choice must not split it.
        if ($messageId && $targetTopic == -2) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
            $this->setRedirect($message->getUrl($this->return, false));

            return;
        }

        if ($targetTopic < 0) {
            $targetTopic = $this->app->getInput()->getInt('targetid', 0);
        }

        if ($targetTopic) {
            $target = KunenaTopicHelper::get($targetTopic);
        } else {
            $target = KunenaCategoryHelper::get($targetCategory);
        }

        $error        = null;
        $targetobject = null;
        $redirect     = $topic->getUrl($this->return, false, 'first');

        try {
            $object->tryAuthorise('move');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($redirect);
            return; // -- abort
        }

        try {
            $target->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($redirect);
            return; // -- abort
        }

        // The moderator may write in the target, or moderates it: else the move puts posts where he may not write (a locked
        // category, a topic which he may not answer in a category which he does not moderate).
        if ($target instanceof KunenaTopic) {
            $allowed = $target->isAuthorised('reply') || $target->getCategory()->isAuthorised('moderate');
        } else {
            $allowed = $target->isAuthorised('topic.create') || $target->isAuthorised('moderate');
        }

        if (!$allowed) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirect($redirect);

            return; // -- abort
        }

        $changesubject  = $this->app->getInput()->getBool('changesubject', false);
        $subject        = $this->app->getInput()->getString('subject', '');
        $shadow         = $this->app->getInput()->getBool('shadow', false);
        $topic_emoticon = $this->app->getInput()->getInt('topic_emoticon', null);
        $keep_poll      = $this->app->getInput()->getInt('keep_poll', false);

        if ($object instanceof KunenaMessage) {
            $mode = $this->app->getInput()->getWord('mode', 'selected');

            switch ($mode) {
                case 'newer':
                    $ids = new Date($object->time);
                    break;
                case 'selected':
                default:
                    $ids = $object->id;
                    break;
            }
        } else {
            $ids = false;
        }

        // A topic which stays in its category and is not merged is only changed (icon, subject), not moved.
        $onlyChanged = !$messageId && !$targetTopic && $targetCategory == $topic->category_id;

        try {
            $targetobject = $topic->move($target, $ids, $shadow, $subject, $changesubject, $topic_emoticon, $keep_poll);
        } catch (Exception $e) {
            $error = $e->getMessage();
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_MODERATION,
                $messageId ? KunenaLog::LOG_POST_MODERATE : KunenaLog::LOG_TOPIC_MODERATE,
                [
                    'move'    => ['id' => $topicId, 'mesid' => $messageId, 'mode' => isset($mode) ? $mode : 'topic'],
                    'target'  => ['category_id' => $targetCategory, 'topic_id' => $targetTopic],
                    'options' => ['emo' => $topic_emoticon, 'subject' => $subject, 'changeAll' => $changesubject, 'shadow' => $shadow],
                ],
                $topic->getCategory(),
                $topic,
                $message->getAuthor()
            );
        }

        if ($error) {
            $this->app->enqueueMessage($error, 'error');
        } else {
            $this->app->enqueueMessage(Text::_($onlyChanged ? 'COM_KUNENA_MODERATION_TOPIC_SAVED' : 'COM_KUNENA_ACTION_TOPIC_SUCCESS_MOVE'), 'success');
        }

        // Go to where the messages are now (the new or merged topic), not to the topic they left.
        if ($targetobject instanceof KunenaTopic) {
            $redirect = $targetobject->getUrl($this->return, false, 'last');
        }

        $this->setRedirect($redirect);

    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function report()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // A banned user may read, not write: a report is a topic or an e-mail for every moderator.
        if (!$this->me->exists() || $this->me->isBanned() || $this->config->reportMsg == 0) {
            // Deny access if report feature has been disabled or user is guest
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'warning');
            $this->setRedirectBack();

            return;
        }

        if (!$this->config->sendEmails) {
            // Emails have been disabled
            $this->app->enqueueMessage(Text::_('COM_KUNENA_EMAIL_DISABLED'), 'warning');
            $this->setRedirectBack();

            return;
        }

        if (!$this->config->email || !MailHelper::isEmailAddress($this->config->email)) {
            // Error: email address is invalid
            $this->app->enqueueMessage(Text::_('COM_KUNENA_EMAIL_INVALID'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Get target object for the report
        if ($this->mesid) {
            $message = $target = KunenaMessageHelper::get($this->mesid);
            $topic   = $target->getTopic();
            $log     = KunenaLog::LOG_POST_REPORT;
        } else {
            $topic   = $target = KunenaTopicHelper::get($this->id);
            $message = KunenaMessageHelper::get($topic->first_post_id);
            $log     = KunenaLog::LOG_TOPIC_REPORT;
        }

        try {
            $target->tryAuthorise('read');
        } catch (Exception $e) {
            // Deny access if user cannot read target
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();
            return; // -- abort
        }

        // Not his own post when "User can send own report" is off (moderators may), as the button: only the button followed it.
        if (!$this->config->userReport && (int) $message->userid === (int) $this->me->userid && !$this->me->isModerator($topic->getCategory())) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'warning');
            $this->setRedirectBack();

            return;
        }

        $reason = $this->app->getInput()->getString('reason');
        $text   = $this->app->getInput()->getString('text');

        // The flood protection of the forum is for the reports too (not for the moderators): each one is an e-mail to every moderator.
        $flood = (int) $this->config->floodProtection;

        if ($flood > 0 && ($reason || $text) && !$this->me->isModerator()) {
            $floodCache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController(
                'output',
                ['defaultgroup' => 'kunena_report_flood', 'caching' => true, 'lifetime' => (int) ceil($flood / 60) + 1]
            );
            $floodKey = 'user' . (int) $this->me->userid;

            if ((int) $floodCache->get($floodKey) > time() - $flood) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_LIB_MESSAGE_ERROR_FLOOD', $flood), 'error');
                $this->setRedirectBack();

                return;
            }

            $floodCache->store((string) time(), $floodKey);
        }

        $template = KunenaTemplate::getInstance();

        if (method_exists($template, 'reportMessage')) {
            $template->reportMessage($message, $reason, $text);
        }

        // Load language file from the template.
        KunenaFactory::getTemplate()->loadLanguage();

        if (empty($reason) && empty($text)) {
            // Do nothing: empty subject or reason is empty
            $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORT_FORG0T_SUB_MES'), 'error');
            $this->setRedirectBack();

            return;
        } else {
            $acl         = KunenaAccess::getInstance();
            $emailToList = $acl->getSubscribers($topic->category_id, $topic->id, false, true, false);

            if (!empty($emailToList)) {
                $mailnamesender = !empty($this->config->emailSenderName) ? MailHelper::cleanAddress($this->config->emailSenderName) : MailHelper::cleanAddress($this->config->boardTitle . ': ' . $this->me->getName('', false));
                $mailsubject    = "[" . $this->config->boardTitle . " " . Text::_('COM_KUNENA_FORUM') . "] " . Text::_('COM_KUNENA_REPORT_MSG') . ": ";

                if ($reason) {
                    $mailsubject .= $reason;
                } else {
                    $mailsubject .= $topic->subject;
                }

                $msglink = KunenaRoute::siteHost() . $target->getPermaUrl(null, false);

                $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                $mail->setSender([$this->config->email, $mailnamesender]);
                $mail->setSubject($mailsubject);
                $mail->addReplyTo($this->me->email, $this->me->username);

                // Render the email.
                $layout = KunenaLayout::factory('Email/Report')->debug(false)
                    ->set('mail', $mail)
                    ->set('message', $message)
                    ->set('me', $this->me)
                    ->set('title', $reason)
                    ->set('content', $text)
                    ->set('messageLink', $msglink);

                try {
                    $body = trim($layout->render());
                    $mail->setBody($body);
                } catch (Exception $e) {
                    // TODO: display exception
                }

                $receivers = [];

                foreach ($emailToList as $emailTo) {
                    if (!MailHelper::isEmailAddress($emailTo->email)) {
                        continue;
                    } else {
                        $receivers[] = $emailTo->email;
                    }
                }

                KunenaEmail::send($mail, $receivers);

                if ($this->config->logModeration) {
                    KunenaLog::log(
                        KunenaLog::TYPE_REPORT,
                        $log,
                        [
                            'mesid'   => $message->id,
                            'reason'  => $reason,
                            'message' => $text,
                        ],
                        $topic->getCategory(),
                        $topic,
                        $message->getAuthor()
                    );
                }

                $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORT_SUCCESS'), 'success');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORT_NOT_SEND'), 'success');
            }
        }

        $this->setRedirect($target->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function vote()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $vote  = $this->app->getInput()->getInt('kpollradio', 0);
        $id    = $this->app->getInput()->getInt('id', 0);

        $topic = KunenaTopicHelper::get($id);
        $poll  = $topic->getPoll();

        try {
            $topic->tryAuthorise('poll.vote', null, true); // throw on failure
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($topic->getUrl($this->return, false));
            return; // -- abort, do not vote
        }

        if (!$poll->getMyVotes()) {
            try {
                // Give a new vote
                $poll->saveVote($vote, $topic);
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_VOTE_SUCCESS'), 'success');
        } elseif (!$this->config->pollAllowVoteOne) {
            try {
                // Change existing vote
                $poll->saveVote($vote, $topic, true);
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_VOTE_CHANGED_SUCCESS'), 'success');
        }

        $this->setRedirect($topic->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function resetvotes()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        // Only the moderators of the category (the ones who see the reset button) may reset a poll.
        if (!$topic->exists() || !$topic->poll_id || !$this->me->isModerator($topic->getCategory())) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic->resetvotes();

        if ($this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_MODERATION,
                KunenaLog::LOG_POLL_MODERATE,
                [],
                $topic->getCategory(),
                $topic,
                null
            );
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_VOTE_RESET_SUCCESS'), 'success');
        $this->setRedirect($topic->getUrl($this->return, false));
    }

    /**
     * Returns the topic icons set corresponding at the category selected 
     *
     @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.3
     */
    public function topicicons()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $catid = $this->app->getInput()->getInt('catid', 0);

        $category        = KunenaCategoryHelper::get($catid);
        $categoryIconset = $category->iconset;
        $app             = Factory::getApplication();

        if (empty($categoryIconset)) {
            $response = [];

            // Set the MIME type and header for JSON output.
            $this->document->setMimeEncoding('application/json');
            $app->setHeader('Content-Disposition', 'attachment; filename="' . $this->getName() . '.' . $this->getLayout() . '.json"');
            Factory::getApplication()->sendHeaders();

            echo json_encode($response);
        }

        $topicIcons = [];

        $template = KunenaFactory::getTemplate();

        $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons/' . $categoryIconset . '/topicicons.xml';

        if (is_file($xmlfile)) {
            $xml = simplexml_load_file($xmlfile);

            foreach ($xml->icons as $icons) {
                $type   = (string) $icons->attributes()->type;
                $width  = (int) $icons->attributes()->width;
                $height = (int) $icons->attributes()->height;

                foreach ($icons->icon as $icon) {
                    $attributes = $icon->attributes();
                    $icon       = new stdClass();
                    $icon->id   = (int) $attributes->id;
                    $icon->type = (string) $attributes->type ? (string) $attributes->type : $type;
                    $icon->name = (string) $attributes->name;

                    if ($icon->type != 'user') {
                        $icon->id = $icon->type . '_' . $icon->name;
                    }

                    $icon->iconset   = $categoryIconset;
                    $icon->published = (int) $attributes->published;
                    $icon->title     = (string) $attributes->title;
                    $icon->fa        = (string) $attributes->fa;
                    $icon->svg       = (string) KunenaSvgIcons::loadsvg($attributes->svg);
                    $icon->filename  = (string) $attributes->src;
                    $icon->width     = (int) $attributes->width ? (int) $attributes->width : $width;
                    $icon->height    = (int) $attributes->height ? (int) $attributes->height : $height;
                    $icon->path      = Uri::root() . 'media/kunena/topic_icons/' . $categoryIconset . '/' . $icon->filename;
                    $icon->relpath   = $template->getTopicIconPath("{$icon->filename}", false);
                    $topicIcons[]    = $icon;
                }
            }
        }

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($topicIcons);

        jexit();
    }
}
