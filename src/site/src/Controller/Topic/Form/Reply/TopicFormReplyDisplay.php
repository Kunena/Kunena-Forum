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

namespace Kunena\Forum\Site\Controller\Topic\Form\Reply;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Event\KunenaPrepareEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageQuotes;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicAnswer;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class ComponentTopicControllerFormReplyDisplay
 *
 * @since   Kunena 4.0
 */
class TopicFormReplyDisplay extends KunenaControllerDisplay
{
    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $captchaHtml = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Topic/Edit';

    public mixed $me = null;

    public mixed $ktemplate = null;

    public mixed $wa = null;

    public mixed $doc = null;

    public mixed $UserCanPostImage = null;

    public mixed $selectcatlist = null;

    public mixed $editorType = null;

    public mixed $canSubscribe = null;

    public mixed $subscriptionsChecked = null;

    public mixed $postAnonymous = null;

    public mixed $allowedExtensions = null;

    public mixed $privateMessage = null;

    public mixed $action = null;

    public $message;

    public mixed $topicIcons = null;

    public mixed $captchaEnabled = null;

    public mixed $category = null;

    public mixed $topic = null;

    public mixed $captchaDisplay = null;

    public mixed $unsentFields = null;

    /**
     * The field to publish the reply later: for a logged-in user only.
     *
     * @var     boolean
     * @since   Kunena 8.0
     */
    public mixed $scheduleField = false;

    /**
     * The value of that field after a post which was refused.
     *
     * @var     string
     * @since   Kunena 8.0
     */
    public mixed $scheduledTime = '';

    /**
     * The time zone in which the date of that field is read.
     *
     * @var     string
     * @since   Kunena 8.0
     */
    public mixed $scheduleTimezone = '';

    /**
     * The fields of a post which was refused, or of a draft: the form takes their poll (poll_title, poll_options,
     * poll_time_to_live), their uploads (files), their tags and their language.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    public mixed $savedFields = [];

    /**
     * Prepare topic reply form.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $id    = $this->input->getInt('id');
        $mesid = $this->input->getInt('mesid');
        $quote = $this->input->getBool('quote', false);

        $saved = $this->app->getUserState('com_kunena.postfields');

        // Not the fields of an edit (they name their message): the text of a refused edit came into a new post.
        if (!empty($saved['mesid'])) {
            $saved = null;
        }

        $this->me        = KunenaUserHelper::getMyself();
        $this->ktemplate = KunenaFactory::getTemplate();

        if (!$mesid) {
            $this->topic = KunenaTopicHelper::get($id);
            $parent      = KunenaMessageHelper::get($this->topic->first_post_id);
        } else {
            $parent      = KunenaMessageHelper::get($mesid);
            $this->topic = $parent->getTopic();
        }

        // Not the fields of another topic (a reply which was refused): they kept the draft of the address out of the form, which was empty then.
        if ((int) ($saved['_topic'] ?? -1) !== (int) $this->topic->id) {
            $saved = null;
        }

        // The draft of the address, when the fields are not in the session any more (the form was loaded again): the form was empty, and
        // its next save wrote that over the draft.
        $saved = $saved ?: KunenaDraftHelper::getFormFields($this->input->getInt('draftid', 0), (int) KunenaUserHelper::getMyself()->userid);

        // Only the fields of a reply of this topic (TopicController::post() keeps its topic with them): the fields of a refused
        // reply of another topic (a quick reply refused by the flood protection) filled this form, its private part too.
        if ($saved && (int) ($saved['_topic'] ?? -1) !== (int) $this->topic->id) {
            $saved = null;
        }

        unset($saved['_topic']);

        if ($this->config->readOnly) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), '401');
        }

        $doc = $this->app->getDocument();

        foreach ($doc->_links as $key => $value) {
            if (\is_array($value)) {
                if (\array_key_exists('relation', $value)) {
                    if ($value['relation'] == 'canonical') {
                        $canonicalUrl               = $this->topic->getUrl();
                        $doc->_links[$canonicalUrl] = $value;
                        unset($doc->_links[$key]);
                        break;
                    }
                }
            }
        }

        $uri = KunenaSocialMeta::canonicalUrl($this->topic->getUrl());
        $doc->addHeadLink($uri, 'canonical');

        $this->category = $this->topic->getCategory();

        if ($parent->isAuthorised('reply') && $this->me->canDoCaptcha()) {
            $this->captchaDisplay = KunenaTemplate::getInstance()->getCaptcha();
            $this->captchaEnabled = true;
        } else {
            $this->captchaEnabled = false;
        }

        $parent->tryAuthorise('reply');

        $arrayanynomousbox = [];
        $arraypollcatid    = [];
        $this->ktemplate->addScriptOptions('com_kunena.arrayanynomousbox', $arrayanynomousbox);
        $this->ktemplate->addScriptOptions('com_kunena.pollcategoriesid', $arraypollcatid);

        // Run event.
        $params = new Registry();
        $params->set('ksource', 'kunena');
        $params->set('kunena_view', 'topic');
        $params->set('kunena_layout', 'reply');

        PluginHelper::importPlugin('kunena');

        $prepareEvent = new KunenaPrepareEvent('onKunenaPrepare', [
            'context' => 'kunena.topic',
            'subject' => $this->topic,
            'params'  => $params,
            'page'    => 0,
        ]);
        $this->app->getDispatcher()->dispatch('onKunenaPrepare', $prepareEvent);

        $this->headerText = Text::_('COM_KUNENA_BUTTON_MESSAGE_REPLY') . ': ' . $this->topic->subject;

        // Can user edit topic icons? The icons of the set of the category, as in the forms of a new topic and of an edit: without
        // it the list was looked for in a folder which does not exist, and it was empty (the field was not shown).
        if ($this->config->topicIcons && $this->topic->isAuthorised('edit')) {
            $this->ktemplate->setCategoryIconset($this->topic->getCategory()->iconset ?: 'default');
            $this->topicIcons = $this->ktemplate->getTopicIcons(false, KunenaTopicAnswer::iconOfForm($this->topic, $saved));
        }

        list($this->topic, $this->message) = $parent->newReply($saved ? $saved : ['quote' => $quote], $parent->userid);
        $this->action                      = 'post';

        // Multi-quote: the messages of the topic which the user chose (quotes=12,15,18) are quoted in the new reply.
        $quoteIds = KunenaMessageQuotes::parseIds($this->input->getString('quotes', ''));

        if (!$saved && $quoteIds) {
            $quotes = KunenaMessageQuotes::build(KunenaMessageHelper::getMessages($quoteIds, 'none'), (int) $this->topic->id);

            if ($quotes !== '') {
                $this->message->message = $quotes;
            }
        }

        $this->privateMessage       = new KunenaPrivateMessage();
        $this->privateMessage->body = $saved ? $saved['private'] : $this->privateMessage->body;

        $this->allowedExtensions = KunenaAttachmentHelper::getExtensions($this->category);

        $this->postAnonymous        = $saved ? $saved['anonymous'] : !empty($this->category->postAnonymous);

        // The box as the member left it in a reply which failed (as the form of a new topic does): it took his setting again, so a
        // member who ticked it found it empty (or the other way round) after a refused captcha.
        if ($saved) {
            $this->subscriptionsChecked = $saved['subscribe'];
        } elseif ($this->me->canSubscribe == -1) {
            $this->subscriptionsChecked = $this->config->subscriptionsChecked == 1;
        } else {
            $this->subscriptionsChecked = $this->me->canSubscribe;
        }

        // The poll and the uploads of the fields, for the dialog of the editor and the list of files (they were lost with a refused post).
        $this->savedFields = $saved ?: [];

        // Fields restored after a failed post exist only in this form; a draft keeps its own copy.
        $this->unsentFields = !empty($saved) && $this->input->getInt('draftid', 0) === 0;

        // A logged-in user can publish the reply later. The date is read in his time zone, as the dates are shown to him.
        $this->scheduleField = $this->me->exists();

        if ($this->scheduleField) {
            $this->scheduledTime    = (string) ($saved['scheduled_time'] ?? '');
            $this->scheduleTimezone = (string) $this->app->getIdentity()->getParam('timezone', $this->app->get('offset', 'UTC'));
        }

        // Only the fields which this form took: the fields of another topic stay for the form of their topic.
        if ($saved) {
            $this->app->setUserState('com_kunena.postfields', null);
        }

        $this->canSubscribe = $this->canSubscribe();

        $this->editorType = $this->ktemplate->params->get('editorType');

        $this->selectcatlist = false;

        $this->UserCanPostImage = $this->me->checkUserAllowedLinksImages();

        /** @var HtmlDocument $doc */
        $this->doc = $this->app->getDocument();
        $this->wa  = $this->doc->getWebAssetManager();
    }

    /**
     * Can user subscribe to the topic?
     *
     * @return  boolean
     *
     * @throws Exception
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
