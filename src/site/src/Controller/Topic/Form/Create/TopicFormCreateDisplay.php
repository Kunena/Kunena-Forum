<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Topic\Form\Create;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;

/**
 * Class ComponentTopicControllerFormCreateDisplay
 *
 * @since   Kunena 4.0
 */
class TopicFormCreateDisplay extends KunenaControllerDisplay
{
    /**
     * The categories of a new topic which allow anonymous posts (category id => anonymous by default): the box of the form is there, hidden,
     * when another category than the chosen one allows it.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    public array $anonymousCategories = [];

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $captchaHtml = null;
    public mixed $headerText  = null;
    public mixed $subscribed  = null;

    public mixed $wa = null;

    public mixed $doc = null;

    public mixed $UserCanPostImage = null;

    public mixed $editorType = null;

    public mixed $canSubscribe = null;

    public mixed $subscriptionsChecked = null;

    public mixed $postAnonymous = null;

    public mixed $privateMessage = null;

    public mixed $poll = null;

    public mixed $allowedExtensions = null;

    public mixed $action = null;

    public mixed $selectcatlist = null;

    public mixed $selected = null;

    public mixed $captchaEnabled = null;

    public mixed $topicIcons = null;

    public $message;

    public mixed $topic = null;

    public mixed $category = null;

    public mixed $ktemplate = null;

    public mixed $me = null;

    public mixed $captchaDisplay = null;

    public mixed $unsentFields = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Topic/Edit';

    /**
     * The fields of a post which was refused, or of a draft: the form takes their poll (poll_title, poll_options,
     * poll_time_to_live), their uploads (files), their tags and their language.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    public mixed $savedFields = [];

    /**
     * Prepare topic creation form.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $catid = $this->input->getInt('catid', 0);
        $saved = $this->app->getUserState('com_kunena.postfields');

        // Not the fields of an edit (they name their message): the text of a refused edit came into a new post.
        if (!empty($saved['mesid'])) {
            $saved = null;
        }

        // Not the fields of a reply (which was refused): they kept the draft of the address out of the form, which was empty then.
        if ((int) ($saved['_topic'] ?? -1) !== 0) {
            $saved = null;
        }

        // The draft of the address, when the fields are not in the session any more (the form was loaded again): the form was empty, and
        // its next save wrote that over the draft.
        $saved = $saved ?: KunenaDraftHelper::getFormFields($this->input->getInt('draftid', 0), (int) KunenaUserHelper::getMyself()->userid);

        // Only the fields of a new topic (TopicController::post() keeps the topic of a reply with them): the fields of a refused
        // reply (a quick reply refused by the flood protection) filled this form, with their category and their private part.
        if ($saved && (int) ($saved['_topic'] ?? -1) !== 0) {
            $saved = null;
        }

        unset($saved['_topic']);

        $Itemid = $this->input->getCmd('Itemid');
        $format = $this->input->getCmd('format');

        if (!$Itemid && $format != 'feed' && $this->config->sefRedirect) {
            try {
                // The menu item of the form of a new topic: the option "SEARCH ID" was taken first, so the form of a new topic was sent
                // to the menu item of the search.
                $menu      = $this->app->getMenu();
                $getid     = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=topic&layout=create"));
                $itemid    = $getid?->id;

                if (!$itemid) {
                    $itemid = KunenaRoute::fixMissingItemID();
                }

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'topic',
                    'layout' => 'create',
                    'Itemid' => $itemid,
                ];

                if ($catid) {
                    $params['catid'] = $catid;
                }

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage());
            }
        }

        $this->me        = KunenaUserHelper::getMyself();
        $this->ktemplate = KunenaFactory::getTemplate();

        $categories        = KunenaCategoryHelper::getCategories();
        $arrayanynomousbox = [];
        $arraypollcatid    = [];

        foreach ($categories as $category) {
            if (!$category->isSection() && $category->allowsAnonymous()) {
                $arrayanynomousbox[$category->id] = $category->postAnonymous;
            }

            if ($this->config->pollEnabled) {
                if (!$category->isSection() && $category->allowPolls) {
                    $arraypollcatid[$category->id] = 1;
                }
            }
        }

        if ($this->config->readOnly) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), '401');
        }

        // The categories where a message is anonymous by default and those with polls, for edit.js: the arrays as they are (they
        // were JSON in a string, which the scripts had to parse again).
        $this->ktemplate->addScriptOptions('com_kunena.arrayanynomousbox', $arrayanynomousbox);
        $this->anonymousCategories = $arrayanynomousbox;
        $this->ktemplate->addScriptOptions('com_kunena.pollcategoriesid', $arraypollcatid);

        $this->category = KunenaCategoryHelper::get($catid);

        // The category which was chosen in the refused post or in the draft, as the list shows it: the box "post as anonymous" and the
        // icons were those of the category of the address. The box was hidden and not ticked then, and the post which was sent
        // again had the name of the member.
        $chosen = KunenaCategoryHelper::get((int) ($saved['catid'] ?? 0));

        if ($chosen->exists() && $chosen->isAuthorised('topic.create')) {
            $this->category = $chosen;
        }

        list($this->topic, $this->message) = $this->category->newTopic($saved);

        // When no category set, use default icon set
        $iconset = $catid || $this->category === $chosen ? $this->topic->getCategory()->iconset : 'default';
        $this->ktemplate->setCategoryIconset($iconset);

        // Get topic icons if they are enabled.
        if ($this->config->topicIcons) {
            $this->topicIcons = $this->ktemplate->getTopicIcons(false, $saved ? $saved['icon_id'] : 0);
        }

        if ($this->topic->isAuthorised('create') && $this->me->canDoCaptcha()) {
            $this->captchaDisplay = $this->ktemplate->getCaptcha();
            $this->captchaEnabled = true;
        } else {
            $this->captchaEnabled = false;
        }

        if (!$this->topic->category_id) {
            throw new KunenaExceptionAuthorise(Text::_(
                'COM_KUNENA_POST_NEW_TOPIC_NO_PERMISSIONS'
            ), $this->me->exists() ? 403 : 401);
        }

        $options        = [];
        $this->selected = $this->topic->category_id;

        if ($this->config->pickupCategory) {
            $options[]      = HTMLHelper::_('select.option', '', Text::_('COM_KUNENA_SELECT_CATEGORY'), 'value', 'text');
            $this->selected = '';
        }

        if ($saved) {
            $this->selected = $saved['catid'];
        }

        $catParams = [
            'ordering'    => 'ordering',
            'toplevel'    => 0,
            'sections'    => 0,
            'direction'   => 1,
            'hide_lonely' => 1,
            'action'      => 'topic.create',
        ];

        $this->selectcatlist = HTMLHelper::_(
            'kunenaforum.categorylist',
            'catid',
            $catid,
            $options,
            $catParams,
            'class="form-select inputbox required"',
            'value',
            'text',
            $this->selected,
            'postcatid'
        );

        $this->action = 'post';

        // A moderator of another category than the one of the address may choose his own: the form had no uploads for it.
        $this->allowedExtensions = KunenaAttachmentHelper::getExtensionsForNewTopic($this->category);

        if ($arraypollcatid) {
            $this->poll = $this->topic->getPoll();
        }

        $this->privateMessage       = new KunenaPrivateMessage();
        $this->privateMessage->body = $saved ? $saved['private'] : $this->privateMessage->body;

        // The default of the category which gets the topic (newTopic() may take a channel or a child of the category of the address,
        // a section): the box is shown by that category, its default was the one of the category of the address.
        $this->postAnonymous        = $saved ? $saved['anonymous'] : !empty($this->message->getCategory()->postAnonymous);
        // The choice of the member ("Select subscription as default" of his settings), as the reply takes it; the default of the forum
        // when he has none. Only the default of the forum was taken: a member whose choice was no subscription was subscribed to each topic he started.
        if ($saved) {
            $this->subscriptionsChecked = $saved['subscribe'];
        } elseif ((int) ($this->me->canSubscribe ?? -1) === -1) {
            $this->subscriptionsChecked = $this->config->subscriptionsChecked == 1;
        } else {
            $this->subscriptionsChecked = (bool) $this->me->canSubscribe;
        }

        // The poll and the uploads of the fields, for the dialog of the editor and the list of files (they were lost with a refused post).
        $this->savedFields = $saved ?: [];

        // Fields restored after a failed post exist only in this form; a draft keeps its own copy.
        $this->unsentFields = !empty($saved) && $this->input->getInt('draftid', 0) === 0;

        // Only the fields which this form took: the fields of another topic stay for the form of their topic.
        if ($saved) {
            $this->app->setUserState('com_kunena.postfields', null);
        }

        $this->canSubscribe = $this->canSubscribe();

        $this->headerText = Text::_('COM_KUNENA_NEW_TOPIC');

        $this->editorType = $this->ktemplate->params->get('editorType');

        $this->UserCanPostImage = $this->me->checkUserAllowedLinksImages();

        /** @var HtmlDocument $doc */
        $this->doc = $this->app->getDocument();
        $this->wa  = $this->doc->getWebAssetManager();

        return true;
    }

    /**
     * Can user subscribe to the topic?
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    protected function canSubscribe()
    {
        if (
            !$this->me->userid || !$this->config->allowSubscriptions
            || $this->config->topicSubscriptions == 'disabled'
        ) {
            return false;
        }

        return !$this->topic->getUserTopic()->subscribed;
    }

    /**
     * Prepare document.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
    {
        $menu_item = $this->app->getMenu()->getActive();

        $this->setMetaData('robots', 'nofollow, noindex');

        if ($menu_item) {
            $params             = $menu_item->getParams();
            $params_title       = $params->get('page_title');
            $params_description = $params->get('menu-meta_description');
            $params_robots      = $params->get('robots');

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

            if (!empty($params_robots)) {
                $robots = $params->get('robots');
                $this->setMetaData('robots', $robots);
            }
        }
    }
}
