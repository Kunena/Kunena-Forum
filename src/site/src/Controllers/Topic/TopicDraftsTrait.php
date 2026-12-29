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
use Joomla\CMS\Session\Session;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;

/**
 * The drafts of a message: save, continue and delete. A part of the TopicController.
 *
 * @psalm-require-extends KunenaController
 *
 * @since   Kunena 8.0
 */
trait TopicDraftsTrait
{
    /**
     * Save the posted message as a draft, to finish and post it later.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function savedraft()
    {
        // Not in read-only mode: the forms are hidden, but the rights of the task (tryAuthorise()) do not look at the mode, and a
        // request with a token was saved.
        if ($this->refusedInReadOnlyMode()) {
            return;
        }

        if (empty($this->config->enableDrafts)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$this->me->exists()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        $input     = $this->app->getInput();
        $parentId  = $input->getInt('parentid', 0);
        $messageId = $input->getInt('mesid', 0);
        $draftId   = $input->getInt('draftid', 0);
        $topicId   = 0;
        $catid     = $this->catid;

        // A list in the request (mesid[]=1) is no id.
        $parentId  = \is_array($parentId) ? 0 : $parentId;
        $messageId = \is_array($messageId) ? 0 : $messageId;
        $draftId   = \is_array($draftId) ? 0 : $draftId;

        // The poll title is null without the fields of a poll, as in edit(): an empty one is a poll which was removed, and the next save deleted a poll nobody touched.
        // The drafts of before have that empty title too: a removed poll has its own mark.
        $fields = [
            'catid'             => $catid,
            'name'              => $input->getString('authorname', $this->me->getName('', false)),
            'email'             => $input->getString('email', null),
            'subject'           => $this->postedText('subject'),
            'message'           => $this->postedText('message'),
            'modified_reason'   => $this->postedText('modified_reason'),
            'icon_id'           => $input->getInt('topic_emoticon', null),
            'anonymous'         => $input->getInt('anonymous', 0),
            'poll_title'        => $input->get('poll_title', null, 'raw') === null ? null : $this->postedText('poll_title'),
            'poll_options'      => $input->post->get('polloptionsID', [], 'array'),
            'poll_time_to_live' => $input->getString('poll_time_to_live', 0),
            'poll_removed'      => (int) ($input->get('poll_title', null, 'raw') === ''),
            'subscribe'         => $input->getInt('subscribeMe', 0),
            'private'           => (string) ($input->getRaw('message_private') ?: $input->getRaw('private_message')),
            'rating'            => 0,
            'params'            => '',
            'quote'             => 0,
            'scheduled_time'    => $parentId && !$messageId ? $input->post->getString('scheduled_time', '') : '',
            'files'             => $this->postedFiles(),
            'private_files'     => $this->postedPrivateFiles(),
        ] + $this->postedTopicFields();

        // Kept for the form, as in post() and edit(): a draft which is refused below (no category, the most drafts, a topic which was
        // locked meanwhile) went back to an empty form, and what the user wrote was lost.
        $this->app->setUserState('com_kunena.postfields', $fields + ($messageId
            ? ['mesid' => $messageId]
            : ['_topic' => $parentId ? (int) KunenaMessageHelper::get($parentId)->thread : 0]));

        try {
            if ($messageId) {
                // Edit: the draft holds the changes to an existing message.
                $edited = KunenaMessageHelper::get($messageId);
                $edited->tryAuthorise('edit');
                $topicId = (int) $edited->thread;
                $catid   = (int) $edited->catid;
            } elseif ($parentId) {
                // Reply: the draft belongs to the topic of the message which is replied to.
                $parent = KunenaMessageHelper::get($parentId);
                $parent->tryAuthorise('reply');
                $topicId = (int) $parent->thread;
                $catid   = (int) $parent->catid;
            } else {
                if (!$catid) {
                    throw new Exception(Text::_('COM_KUNENA_ACTION_NO_CATEGORY_SELECTED'));
                }

                KunenaCategoryHelper::get($catid)->tryAuthorise('topic.create');
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // The category of the message or the topic, not the one of the request.
        $fields['catid'] = $catid;

        // The text is BBCode, no HTML: a draft with only "<3" is not empty. Nor is one with only a private text, which can be sent by itself.
        if (trim((string) $fields['subject']) === '' && trim((string) $fields['message']) === '' && trim($fields['private']) === '') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_DRAFT_EMPTY'), 'warning');
            $this->setRedirectBack();

            return;
        }

        try {
            $draftId = KunenaDraftHelper::save($this->me->userid, $fields, $parentId, $topicId, $draftId, $messageId);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$draftId) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_DRAFT_LIMIT', KunenaDraftHelper::MAX_DRAFTS), 'error');
            $this->setRedirectBack();

            return;
        }

        // Do not keep the posted fields in the session: the draft holds them now.
        $this->app->setUserState('com_kunena.postfields', null);
        $this->app->enqueueMessage(Text::_('COM_KUNENA_DRAFT_SAVED'), 'success');
        $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=drafts', false));
    }

    /**
     * Open a draft in the editor.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function loaddraft()
    {
        if (empty($this->config->enableDrafts)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $draftId = $this->app->getInput()->getInt('draftid', 0);
        $draft   = KunenaDraftHelper::get($draftId, $this->me->userid);

        if (!$draft) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_DRAFT_NOT_FOUND'), 'error');
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=drafts', false));

            return;
        }

        // A draft which may not be used any more (the edit time is over, the topic is locked, the category is closed): the form would
        // refuse it after the fields were put in the session, and they came back in the next form which the user opened.
        if ($draft->message_id) {
            $allowed = KunenaMessageHelper::get((int) $draft->message_id)->isAuthorised('edit');
        } elseif ($draft->parent_id) {
            $allowed = KunenaMessageHelper::get((int) $draft->parent_id)->isAuthorised('reply');
        } else {
            $allowed = KunenaCategoryHelper::get((int) $draft->catid)->isAuthorised('topic.create');
        }

        if (!$allowed) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=drafts', false));

            return;
        }

        // The editor takes its values from the fields of the last post (those of an edit name their message, see edit()).
        // A reply and a new topic name their topic (post() does the same): the forms take only the fields of their topic.
        $this->app->setUserState('com_kunena.postfields', KunenaDraftHelper::getFormFields((int) $draft->id, (int) $this->me->userid, (int) $draft->message_id));

        if ($draft->message_id) {
            $url = "index.php?option=com_kunena&view=topic&layout=edit&catid={$draft->catid}&id={$draft->topic_id}&mesid={$draft->message_id}&draftid={$draft->id}";
        } elseif ($draft->parent_id) {
            $url = "index.php?option=com_kunena&view=topic&layout=reply&catid={$draft->catid}&id={$draft->topic_id}&mesid={$draft->parent_id}&draftid={$draft->id}";
        } else {
            $url = "index.php?option=com_kunena&view=topic&layout=create&catid={$draft->catid}&draftid={$draft->id}";
        }

        $this->setRedirect(KunenaRoute::_($url, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function deletedraft()
    {
        // Not in read-only mode: the forms are hidden, but the rights of the task (tryAuthorise()) do not look at the mode, and a
        // request with a token was saved.
        if ($this->refusedInReadOnlyMode()) {
            return;
        }

        if (!Session::checkToken('post') && !Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $draftId = $this->app->getInput()->getInt('draftid', 0);

        // A list in the request (draftid[]=1) is no draft.
        if (KunenaDraftHelper::delete(\is_array($draftId) ? 0 : $draftId, $this->me->userid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_DRAFT_DELETED'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_DRAFT_NOT_FOUND'), 'error');
        }

        $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=drafts', false));
    }
}
