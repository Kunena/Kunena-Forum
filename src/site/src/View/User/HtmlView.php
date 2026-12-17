<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Views
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\View\User;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Event\KunenaPrepareEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\View\KunenaView;

/**
 * Topics View
 *
 * @since   Kunena 6.0
 */
class HtmlView extends KunenaView
{
    public mixed $config = null;

    public mixed $me = null;

    public mixed $state = null;

    public mixed $embedded = null;

    public mixed $topic = null;

    public mixed $position = null;

    /**
     * @var false|float
     * @since Kunena 6.0
     */
    public mixed $pages = null;

    /**
     * @var integer
     * @since Kunena 6.0
     */
    public mixed $message_position = null;

    public mixed $module = null;

    public mixed $firstUserName = null;

    public mixed $firstPostTime = null;

    public mixed $firstPostAuthor = null;

    /**
     * @var string
     * @since Kunena 6.0
     */
    public mixed $categoryLink = null;

    /**
     * @var boolean
     * @since Kunena 6.0
     */
    public mixed $cache = null;

    public mixed $category = null;

    public mixed $topics = null;

    public mixed $messages = null;

    public mixed $layout = null;

    /**
     * @var string
     * @since Kunena 6.0
     */
    public mixed $moreUri = null;

    /**
     * @var boolean|string
     * @since Kunena 6.0
     */
    public mixed $URL = null;

    public mixed $message_ordering = null;

    /**
     * @var false
     * @since Kunena 6.0
     */
    public mixed $actionMove = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    public mixed $total = null;

    public mixed $params = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    public mixed $topicActions = null;

    /**
     * @var array
     * @since   Kunena 7.1
     */
    protected array $userTypeCache = [];

    /**
     * @var array
     * @since   Kunena 7.1
     */
    protected array $avatarCache = [];

    /**
     * @var array
     * @since   Kunena 7.1
     */
    protected array $categoryLinkCache = [];

    /**
     * @var array
     * @since   Kunena 7.1
     */
    protected array $userObjectCache = [];

    /**
     * @param   string|null  $tpl  tpl
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayDefault($tpl = null)
    {
        $this->layout           = 'default';
        $model                  = $this->getModel();
        $this->params           = $this->state->get('params');
        $this->Itemid           = $model->getItemid();
        $this->topics           = $model->getTopics();
        $this->total            = $model->getTotal();
        $this->topicActions     = $model->getTopicActions();
        $this->actionMove       = $model->getActionMove();
        $this->message_ordering = $this->me->getMessageOrdering();

        $this->URL = KunenaRoute::_();

        if ($this->embedded) {
            $this->moreUri = 'index.php?option=com_kunena&view=topics&layout=default&mode=' . $this->state->get('list.mode');
            $userid        = $this->state->get('user');

            if ($userid) {
                $this->moreUri .= "&userid={$userid}";
            }
        }

        $this->_prepareDocument();

        $this->render('Topic/List', $tpl);
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- the name of every view of Kunena (and of Joomla's components)
    protected function _prepareDocument()
    {
    }

    /**
     * @param   string|null  $tpl  tpl
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayUser($tpl = null)
    {
        $this->layout           = 'user';
        $this->params           = $this->state->get('params');
        $model                  = $this->getModel();
        $this->topics           = $model->getTopics();
        $this->total            = $model->getTotal();
        $this->topicActions     = $model->getTopicActions();
        $this->actionMove       = $model->getActionMove();
        $this->message_ordering = $this->me->getMessageOrdering();

        $this->URL = KunenaRoute::_();

        if ($this->embedded) {
            $this->moreUri = 'index.php?option=com_kunena&view=topics&layout=user&mode=' . $this->state->get('list.mode');
            $userid        = $this->state->get('user');

            if ($userid) {
                $this->moreUri .= "&userid={$userid}";
            }
        }

        $this->_prepareDocument();

        $this->render('Topic/List', $tpl);
    }

    /**
     * @param   string|null  $tpl  tpl
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayPosts($tpl = null)
    {
        $this->layout           = 'posts';
        $model                  = $this->getModel();
        $this->params           = $this->state->get('params');
        $this->messages         = $model->getMessages();
        $this->topics           = $model->getTopics();
        $this->total            = $model->getTotal();
        $this->postActions      = $this->fromModel('PostActions');
        $this->actionMove       = false;
        $this->message_ordering = $this->me->getMessageOrdering();

        $this->URL = KunenaRoute::_();

        if ($this->embedded) {
            $this->moreUri = 'index.php?option=com_kunena&view=topics&layout=posts&mode=' . $this->state->get('list.mode');
            $userid        = $this->state->get('user');

            if ($userid) {
                $this->moreUri .= "&userid={$userid}";
            }
        }

        $this->_prepareDocument();

        $this->render('Message/List', $tpl);
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayRows()
    {
        if ($this->layout == 'posts') {
            $this->displayPostRows();
        } else {
            $this->displayTopicRows();
        }
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayPostRows()
    {
        $this->lasttopic = null;
        $this->position  = 0;
        $templateHash    = $this->getTemplateMD5();

        // Run events
        $params = new Registry();
        $params->set('ksource', 'kunena');
        $params->set('kunena_view', 'user');
        $params->set('kunena_layout', 'posts');

        PluginHelper::importPlugin('kunena');

        foreach ($this->messages as $message) {
            $prepareEvent = new KunenaPrepareEvent('onKunenaPrepare', [
                'context' => 'kunena.messages',
                'subject' => $message,
                'params'  => $params,
                'page'    => 0,
            ]);
            $this->app->getDispatcher()->dispatch('onKunenaPrepare', $prepareEvent);
        }

        foreach ($this->messages as $message) {
            $this->position++;
            $this->topic    = $message->getTopic();
            $this->category = $this->topic->getCategory();
            $usertype       = $this->getCurrentUserTypeByCategory((int) $this->category->id);

            $this->cache      = true;
            $this->cachekey   = "{$templateHash}.{$usertype}.t{$this->topic->id}.p{$message->id}";
            $this->cachegroup = 'com_kunena.posts';

            // The cache of the old views stays off: they run only for a Kunena template without pages (Agora, Aurelia and
            // the templates built on them have pages), and the key of a copy has neither the options nor the template.
            $contents = false; // $cache->get($cachekey, $cachegroup);

            if (!$contents) {
                $this->categoryLink     = $this->getCategoryBreadcrumb($this->category);
                $this->postAuthor       = $this->getUserObject((int) $message->userid);
                $this->firstPostAuthor  = $this->topic->getfirstPostAuthor();
                $this->firstPostTime    = $this->topic->first_post_time;
                $this->firstUserName    = $this->topic->first_post_guest_name;
                $this->module           = $this->getModulePosition('kunena_topic_' . $this->position);
                $this->message_position = $this->topic->posts - ($this->topic->unread ? $this->topic->unread - 1 : 0);
                $this->pages            = ceil($this->topic->getTotal() / $this->config->messagesPerPage);

                if ($this->config->avatarOnCategory) {
                    $this->topic->avatar = $this->getAvatarForUser((int) $this->topic->last_post_userid);
                }

                $contents = $this->loadTemplateFile('row');

                if ($usertype == 'guest') {
                    $contents = preg_replace_callback('|\[K=(\w+)(?:\:([\w_-]+))?\]|', [$this, 'fillTopicInfo'], $contents);
                }
            }

            if ($usertype != 'guest') {
                $contents = preg_replace_callback('|\[K=(\w+)(?:\:([\w_-]+))?\]|', [$this, 'fillTopicInfo'], $contents);
            }

            echo $contents;
            $this->lasttopic = $this->topic;
        }
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function displayTopicRows()
    {
        $lasttopic      = null;
        $this->position = 0;
        $templateHash   = $this->getTemplateMD5();

        // Run events
        $params = new Registry();
        $params->set('ksource', 'kunena');
        $params->set('kunena_view', 'user');
        $params->set('kunena_layout', 'topics');

        PluginHelper::importPlugin('kunena');

        $prepareEvent = new KunenaPrepareEvent('onKunenaPrepare', [
            'context' => 'kunena.topics',
            'subject' => $this->topics,
            'params'  => $params,
            'page'    => 0,
        ]);
        $this->app->getDispatcher()->dispatch('onKunenaPrepare', $prepareEvent);

        foreach ($this->topics as $this->topic) {
            $this->position++;
            $this->category = $this->topic->getCategory();
            $usertype       = $this->getCurrentUserTypeByCategory((int) $this->category->id);

            $this->cache = true;
            $cachekey    = "{$templateHash}.{$usertype}.t{$this->topic->id}.p{$this->topic->last_post_id}";
            $cachegroup  = 'com_kunena.topics';

            // The cache of the old views stays off: they run only for a Kunena template without pages (Agora, Aurelia and
            // the templates built on them have pages), and the key of a copy has neither the options nor the template.
            $contents = false; // $cache->get($cachekey, $cachegroup);

            if (!$contents) {
                $this->categoryLink     = $this->getCategoryBreadcrumb($this->category);
                $this->firstPostAuthor  = $this->topic->getfirstPostAuthor();
                $this->firstPostTime    = $this->topic->first_post_time;
                $this->firstUserName    = $this->topic->first_post_guest_name;
                $this->lastPostAuthor   = $this->topic->getLastPostAuthor();
                $this->lastPostTime     = $this->topic->last_post_time;
                $this->lastUserName     = $this->topic->last_post_guest_name;
                $this->module           = $this->getModulePosition('kunena_topic_' . $this->position);
                $this->message_position = $this->topic->posts - ($this->topic->unread ? $this->topic->unread - 1 : 0);
                $this->pages            = ceil($this->topic->getTotal() / $this->config->messagesPerPage);

                if ($this->config->avatarOnCategory) {
                    $this->topic->avatar = $this->getAvatarForUser((int) $this->topic->last_post_userid);
                }

                if (\is_object($lasttopic) && $lasttopic->ordering != $this->topic->ordering) {
                    $this->spacing = 1;
                } else {
                    $this->spacing = 0;
                }

                $contents = $this->loadTemplateFile('row');

                if ($usertype == 'guest') {
                    $contents = preg_replace_callback('|\[K=(\w+)(?:\:([\w_-]+))?\]|', [$this, 'fillTopicInfo'], $contents);
                }
            }

            if ($usertype != 'guest') {
                $contents = preg_replace_callback('|\[K=(\w+)(?:\:([\w_-]+))?\]|', [$this, 'fillTopicInfo'], $contents);
            }

            echo $contents;
            $lasttopic = $this->topic;
        }
    }

    /**
     * @param   array  $matches  matches
     *
     * @return  mixed|string|void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function fillTopicInfo($matches)
    {
        switch ($matches[1]) {
            case 'ROW':
                return $matches[2] . ($this->position && 1 ? 'odd' : 'even') . ($this->topic->ordering ? " {$matches[2]}sticky" : '');
            case 'TOPIC_ICON':
                return $this->topic->getIcon();
            case 'TOPIC_NEW_COUNT':
                return $this->topic->unread ? $this->getTopicLink($this->topic, 'unread', '<sup class="kindicator-new">(' . $this->topic->unread . ' ' . Text::_('COM_KUNENA_A_GEN_NEWCHAR') . ')</sup>') : '';
            case 'DATE':
                $date = new KunenaDate($matches[2]);

                return $date->toSpan('config_postDateFormat', 'config_postDateFormatHover');
        }
    }

    /**
     * @param   int  $categoryId  Category id
     *
     * @return  string
     */
    protected function getCurrentUserTypeByCategory(int $categoryId): string
    {
        if (!\array_key_exists($categoryId, $this->userTypeCache)) {
            $this->userTypeCache[$categoryId] = $this->me->getType($categoryId, true);
        }

        return $this->userTypeCache[$categoryId];
    }

    /**
     * @param   int  $userId  User id
     *
     * @return  mixed
     *
     * @throws  Exception
     */
    protected function getUserObject(int $userId)
    {
        if (!\array_key_exists($userId, $this->userObjectCache)) {
            $this->userObjectCache[$userId] = KunenaFactory::getUser($userId);
        }

        return $this->userObjectCache[$userId];
    }

    /**
     * @param   int  $userId  User id
     *
     * @return  string
     *
     * @throws  Exception
     */
    protected function getAvatarForUser(int $userId): string
    {
        if (!\array_key_exists($userId, $this->avatarCache)) {
            $this->avatarCache[$userId] = $this->getUserObject($userId)->getAvatarImage('klist-avatar', 'list');
        }

        return $this->avatarCache[$userId];
    }

    /**
     * @param   KunenaCategory  $category  Category object
     *
     * @return  string
     */
    protected function getCategoryBreadcrumb(KunenaCategory $category): string
    {
        $cacheKey = (int) $category->id;

        if (!\array_key_exists($cacheKey, $this->categoryLinkCache)) {
            $parent = $category->getParent();

            // getParent() gives an empty category for a section, never null: the link had an empty name.
            if ($parent->exists()) {
                $this->categoryLinkCache[$cacheKey] = $this->getCategoryLink($parent) . ' / ' . $this->getCategoryLink($category);
            } else {
                $this->categoryLinkCache[$cacheKey] = $this->getCategoryLink($category);
            }
        }

        return $this->categoryLinkCache[$cacheKey];
    }
}
