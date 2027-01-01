<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\User\Attachments;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentFinder;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicListPreload;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class ComponentUserControllerAttachmentsDisplay
 *
 * @since   Kunena 4.0
 */
class UserAttachmentsDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $profile = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $attachments = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $headerText = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'User/Attachments';

    public mixed $template = null;

    public mixed $moreUri = null;

    public mixed $total = null;

    /**
     * Prepare user attachments list.
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before(): void
    {
        parent::before();

        $userid = $this->input->getInt('userid');
        $start  = $this->input->getInt('limitstart', 0);
        $limit  = $this->input->getInt('limit', 30);

        // A page of at most 100 files, as the other lists: limit=0 or limit=100000 loaded every file of the member, with its message
        // and topic, for any visitor.
        if ($limit < 1 || $limit > 100) {
            $limit = 30;
        }

        $this->template = KunenaFactory::getTemplate();
        $this->me       = KunenaUserHelper::getMyself();
        $this->profile  = KunenaUserHelper::get($userid);
        $this->moreUri  = null;

        // Without a user (the breadcrumb of this page) it is the page of the visitor himself: it had the files of the guests (user 0), and a
        // guest had that list too.
        $userid = $userid ?: (int) $this->profile->userid;

        if ($userid < 1) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 403);
        }

        $embedded = $this->getOptions()->get('embedded', false);

        if ($embedded) {
            $this->moreUri = new Uri('index.php?option=com_kunena&view=user&layout=attachments&userid=' . $userid . '&limit=' . $limit);
            $this->moreUri->setVar('Itemid', KunenaRoute::getItemID($this->moreUri));
        }

        $finder = new KunenaAttachmentFinder();
        $finder->where('userid', '=', $userid);

        $this->total      = $finder->count();
        $this->pagination = new KunenaPagination($this->total, $start, $limit);

        // The files of a member for himself and the moderators, as the tab of his profile (UserItem::getTabs()): the address of
        // the page gave the list of the files of any member, also to the guests.
        if (!$this->config->showImgFilesManageProfile || (!$this->profile->isMyself() && !$this->me->isModerator())) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 403);
        }

        if ($this->moreUri instanceof Uri) {
            $this->pagination->setUri($this->moreUri);
        }

        $this->attachments = $finder
            ->order('id', -1)
            ->start($this->pagination->limitstart)
            ->limit($this->pagination->limit)
            ->find();

        // Pre-load messages.
        $messageIds = [];

        if (\is_array($this->attachments)) {
            foreach ($this->attachments as $attachment) {
                $messageIds[] = (int) $attachment->mesid;
            }

            // A page which surveys its lists (the tabs of a profile) loads the messages of all of them together: this list is
            // prepared again after that.
            if (KunenaTopicListPreload::isSurveying()) {
                KunenaTopicListPreload::noteFound('messages', $messageIds);

                return;
            }

            $messages = KunenaMessageHelper::getMessages($messageIds, 'none');

            // Pre-load topics.
            $topicIds = [];

            foreach ($messages as $message) {
                $topicIds[] = $message->thread;
            }

            KunenaTopicHelper::getTopics($topicIds, 'none');

            // Each file links to its message in the topic: the places of the messages come with one query, not one per link (with
            // the places which the other lists of the page need, when the page prepares several lists: the tabs of a profile).
            if ($messages !== []) {
                if (KunenaTopicListPreload::isCollecting()) {
                    KunenaTopicListPreload::add([], [], [], array_keys($messages));
                } else {
                    KunenaMessageHelper::loadLocation(array_keys($messages));
                }
            }
        }

        $this->headerText = Text::_('COM_KUNENA_MANAGE_ATTACHMENTS');
    }

    /**
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument(): void
    {
        $menu_item = $this->app->getMenu()->getActive();

        if ($menu_item) {
            $params             = $menu_item->getParams();
            $params_title       = $params->get('page_title');
            $params_description = $params->get('menu-meta_description');

            if (!empty($params_title)) {
                $title = $params->get('page_title');
                $this->setTitle($title);
            } else {
                $this->setTitle($this->headerText);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description');
                $this->setDescription($description);
            } else {
                $this->setDescription($this->headerText);
            }
        }
    }
}
