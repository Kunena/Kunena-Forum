<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Category
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Category;

\defined('_JEXEC') or die();

use Exception;
use InvalidArgumentException;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUser;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Route\KunenaFeedLink;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Throwable;

/**
 * Class \Kunena\Forum\Libraries\Forum\Category\Category
 *
 * @property int     $id
 * @property int     $parentid
 * @property string  $name
 * @property string  $alias
 * @property string  $icon
 * @property int     $icon_id
 * @property int     $locked
 * @property string  $accesstype
 * @property int     $access
 * @property int     $pubAccess
 * @property int     $pubRecurse
 * @property int     $adminAccess
 * @property int     $adminRecurse
 * @property int     $ordering
 * @property integer $published
 * @property string  $channels
 * @property int     $checked_out
 * @property string  $checked_out_time
 * @property int     $review
 * @property int     $allowAnonymous
 * @property int     $postAnonymous
 * @property int     $hits
 * @property string  $description
 * @property string  $headerdesc
 * @property string  $topictemplate
 * @property string  $class_sfx
 * @property int     $allowPolls
 * @property string  $topicOrdering
 * @property string  $iconset
 * @property int     $numTopics
 * @property int     $numPosts
 * @property int     $last_topic_id
 * @property int     $last_post_id
 * @property int     $last_post_time
 * @property mixed   $params
 * @property int     $allowRatings
 *
 * @since   Kunena 6.0
 */
class KunenaCategory extends KunenaDatabaseObject
{
    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $actions = [
        'none'                              => [],
        'read'                              => ['Read'],
        'subscribe'                         => ['Read', 'CatSubscribe', 'NotBanned', 'NotSection'],
        'moderate'                          => ['Read', 'NotBanned', 'Moderate'],
        'admin'                             => ['NotBanned', 'Admin'],
        'topic.read'                        => ['Read'],
        'topic.create'                      => ['Read', 'GuestWrite', 'NotBanned', 'NotIpBanned', 'NotSection', 'Unlocked', 'Channel'],
        'topic.reply'                       => ['Read', 'GuestWrite', 'NotBanned', 'NotIpBanned', 'NotSection', 'Unlocked'],
        'topic.edit'                        => ['Read', 'NotBanned', 'Unlocked'],
        'topic.move'                        => ['Read', 'NotBanned', 'Moderate', 'Channel'],
        'topic.approve'                     => ['Read', 'NotBanned', 'Moderate'],
        'topic.delete'                      => ['Read', 'NotBanned', 'Moderate'],
        'topic.undelete'                    => ['Read', 'NotBanned', 'Moderate'],
        'topic.permdelete'                  => ['Read', 'NotBanned', 'Moderate'],
        'topic.favorite'                    => ['Read', 'NotBanned', 'Favorite'],
        'topic.subscribe'                   => ['Read', 'NotBanned', 'Subscribe'],
        'topic.sticky'                      => ['Read', 'NotBanned', 'Moderate'],
        'topic.lock'                        => ['Read', 'NotBanned', 'Moderate'],
        'topic.status'                      => ['Read', 'NotBanned', 'Moderate'],
        'topic.rate'                        => ['Read', 'NotBanned'],
        'topic.poll.read'                   => ['Read', 'Poll'],
        'topic.poll.create'                 => ['Read', 'GuestWrite', 'NotBanned', 'Unlocked', 'Poll'],
        'topic.poll.edit'                   => ['Read', 'NotBanned', 'Unlocked', 'Poll', 'Vote'],
        'topic.poll.delete'                 => ['Read', 'NotBanned', 'Unlocked', 'Poll', 'Vote'],
        'topic.poll.vote'                   => ['Read', 'NotBanned', 'Unlocked', 'Poll', 'Vote'],
        'topic.post.read'                   => ['Read'],
        'topic.post.reply'                  => ['Read', 'GuestWrite', 'NotBanned', 'NotIpBanned', 'NotSection', 'Unlocked'],
        'topic.post.thankyou'               => ['Read', 'NotBanned', 'Unlocked'],
        'topic.post.unthankyou'             => ['Read', 'NotBanned', 'Unlocked'],
        'topic.post.edit'                   => ['Read', 'NotBanned', 'Unlocked'],
        'topic.post.move'                   => ['Read', 'NotBanned', 'Moderate', 'Channel'],
        'topic.post.approve'                => ['Read', 'NotBanned', 'Moderate'],
        'topic.post.delete'                 => ['Read', 'NotBanned', 'Unlocked'],
        'topic.post.undelete'               => ['Read', 'NotBanned', 'Moderate'],
        'topic.post.permdelete'             => ['Read', 'NotBanned', 'Moderate'],
        'topic.post.attachment.read'        => ['Read'],
        'topic.post.attachment.createimage' => ['Read', 'GuestWrite', 'NotBanned', 'Unlocked', 'UploadImage'],
        'topic.post.attachment.createfile'  => ['Read', 'GuestWrite', 'NotBanned', 'Unlocked', 'UploadFile'],
        'topic.post.attachment.delete'      => ['NotBanned'],
        'topic.post.attachment.private'     => ['NotBanned'],
        // topic.post.attachment.delete and .private ask no Read and no Unlocked on purpose: the attachment checks its uploader (or a
        // moderator) itself, and a user removes his own files from the list of his profile also when their topic is locked or he
        // may not read their category any more (an edit of a locked topic is refused by the edit itself).
        // topic.post.permdelete is as topic.permdelete: the rule Permdelete of the message and of the topic (an administrator, or a
        // moderator when the option allows it) decides. With 'Admin' a moderator with that option deleted one message with its
        // button, but not several messages in a list of posts.
    ];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $id;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $level = 0;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $parentid = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $published = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $numTopics = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $numPosts = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $last_post_time = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $checked_out = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $name = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $alias = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $accessname = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $accesstype = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $locked = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $indent = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $icon = null;

    /**
     * @var     int
     * @since   Kunena 6.0
     */
    public mixed $icon_id = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $class_sfx = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $access = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $review = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $allowPolls = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $allowAnonymous = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $postAnonymous = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $topicOrdering = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $allowRatings = null;

    /**
     * The language of the category: all (*) or the code of a content language of Joomla.
     *
     * @var     string
     * @since   Kunena 8.0
     */
    public mixed $language = '*';

    /**
     * The original values of the fields which got a translation for the language of the page (name, description and
     * headerdesc). Those are saved, not the translated ones.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected mixed $_translated = [];

    /**
     * @var boolean|string|void
     * @since Kunena 6.0
     */
    public mixed $parent = null;

    /**
     * @var boolean|string|void
     * @since Kunena 6.0
     */
    public mixed $rssURL = null;

    /**
     * @var array
     * @since Kunena 6.0
     */
    public mixed $moderators = null;

    /**
     * @var     Registry|array|string|null  The parameters: the JSON of the database, an array, or the Registry made of them.
     * @since   Kunena 6.4
     */
    public mixed $params = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $typeAlias = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $pubAccess = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $pubRecurse = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $adminAccess = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $adminRecurse = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $ordering = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $channels = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $checked_out_time = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $hits = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $description = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $headerdesc = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $iconset = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $last_topic_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $last_post_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $topictemplate = null;

    /**
     * @var     string
     * @since   Kunena 7.0.6
     */
    public mixed $aliases_all = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $authorised = [];

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected mixed $_aliases = null;

    /**
     * @var     mixed|null
     * @since   Kunena 6.0
     */
    protected mixed $_alias = null;

    /**
     * Is the alias made from the name (the alias was empty when the category was saved)?
     *
     * @var     boolean
     * @since   Kunena 8.0
     */
    protected mixed $autoAlias = false;

    /**
     * @var     false|array
     * @since   Kunena 6.0
     */
    protected mixed $_channels = false;

    /**
     * @var     integer|false
     * @since   Kunena 6.0
     */
    protected mixed $_topics = false;

    /**
     * @var     integer|false
     * @since   Kunena 6.0
     */
    protected mixed $_posts = false;

    /**
     * @var     KunenaCategory|false
     * @since   Kunena 6.0
     */
    protected mixed $_lastcat = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authcache = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authfcache = [];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $_new = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_table = 'KunenaCategories';

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $hold = null;

    /**
     * Whether save() orders the categories again: not for the save of the counts of the category (update()), whose order did not
     * change.
     *
     * @since   Kunena 8.0
     */
    private bool $reorderOnSave = true;

    /**
     * @param   mixed|array  $properties  properties
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function __construct($properties = null)
    {
        if (!empty($this->id)) {
            $this->_exists = true;
        } elseif ($properties !== null) {
            $this->setProperties($properties);
        }

        $registry = new Registry();

        if (!empty($this->params)) {
            $registry->loadString($this->params);
        }

        $this->params = $registry;

        if (!$this->_name) {
            $this->_name = static::class;
        }

        $this->_alias = $this->alias ?? '';
    }

    /**
     * @param   string  $alias  alias
     *
     * @return  boolean|null
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function addAlias(string $alias)
    {
        if (!$this->exists()) {
            return false;
        }

        $alias = KunenaRoute::stringURLSafe($alias);

        if (!$alias) {
            $alias = $this->id;
        }

        $check = $this->checkAlias($alias);

        // Cannot add alias?
        if ($check === false) {
            return false;
        }

        // Did alias change?
        if ($check === true) {
            return true;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = "REPLACE INTO #__kunena_aliases (alias, type, item) VALUES ({$db->quote($alias)},'catid',{$db->quote($this->id)})";
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return null;
    }

    /**
     * Add moderator to this category.
     *
     * @example if ($category->isAuthorised('admin')) $category->addModerator($user);
     *
     * @param   mixed  $user  user
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function addModerator($user = null): bool
    {
        return $this->setModerator($user, true);
    }

    /**
     * Add multiple moderators to this category.
     *
     * @example if ($category->isAuthorised('admin')) $category->addModerators(array($user1, $user2, $user3));
     *
     * @param   array  $users  users
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function addModerators($users = []): void
    {
        if (empty($users)) {
            return;
        }

        foreach ($users as $user) {
            $user_inst = KunenaUserHelper::get($user);
            $this->setModerator($user_inst, true);
        }
    }

    /**
     * Show the translation of the name and the descriptions: the values of the category are replaced for this request,
     * the originals are kept to be saved.
     *
     * @param   object|null  $translation  Row with name, description and headerdesc, null for no translation.
     *
     * @since   Kunena 8.0
     */
    public function applyTranslation(?object $translation): void
    {
        foreach (KunenaCategoryTranslation::FIELDS as $field) {
            $value = trim((string) ($translation->{$field} ?? ''));

            if ($value === '') {
                continue;
            }

            if (!\array_key_exists($field, $this->_translated)) {
                $this->_translated[$field] = $this->{$field};
            }

            $this->{$field} = $value;
        }
    }

    /**
     * The name which the category was saved with, also while its translation is shown.
     *
     * @since   Kunena 8.0
     */
    public function getOriginalName(): string
    {
        return (string) ($this->_translated['name'] ?? $this->name);
    }

    /**
     * Put back the values which the translation of the page replaced (name, description, header): for a form which edits the
     * category, which saves what it shows.
     *
     * @since   Kunena 8.0
     */
    public function removeTranslation(): void
    {
        foreach ($this->_translated as $field => $original) {
            $this->{$field} = $original;
        }

        $this->_translated = [];
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseAdmin(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that user is admin
        if (!$user->userid) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_MODERATION_ERROR_NOT_ADMIN'), 401);
        }

        if (!$user->isAdmin($this)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_MODERATION_ERROR_NOT_ADMIN'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseCatSubscribe(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if user is guest and they can create or reply topics
        $config = KunenaFactory::getConfig();

        if (!$config->allowSubscriptions || $config->categorySubscriptions == 'disabled') {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_SUBSCRIPTIONS'), 403);
        }

        if ($user->userid == 0) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_SUBSCRIPTIONS'), 401);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseChannel(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if category is alias
        $channels = $this->getChannels('none');

        if (!isset($channels[$this->id])) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_IS_ALIAS'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseFavorite(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if user is guest and they can create or reply topics
        if (!KunenaFactory::getConfig()->allowFavorites) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_FAVORITES'), 403);
        }

        if ($user->userid == 0) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_FAVORITES'), 401);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseGlobalModerate(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that user is a global moderator
        if (!$user->userid) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_NOT_GLOBAL_MODERATOR'), 401);
        }

        if (!$user->isModerator()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_NOT_GLOBAL_MODERATOR'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseGuestWrite(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if user is guest and they can create or reply topics
        if ($user->userid == 0 && !KunenaFactory::getConfig()->pubWrite) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN'), 401);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseModerate(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that user is moderator
        if (!$user->userid) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_NOT_MODERATOR'), 401);
        }

        if (!$user->isModerator($this)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_NOT_MODERATOR'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseNotBanned(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        $banned = $user->isBanned();

        if ($banned) {
            $banned = KunenaBan::getInstanceByUserid($user->userid, true);

            if (!$banned->isLifetime()) {
                return new KunenaExceptionAuthorise(Text::sprintf('COM_KUNENA_POST_ERROR_USER_BANNED_NOACCESS_EXPIRY', KunenaDate::getInstance($banned->expiration)->toKunena()), 403);
            }

            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_USER_BANNED_NOACCESS'), 403);
        }

        return null;
    }

    /**
     * A banned IP address writes nothing (such a ban was in the list of the bans only, and a guest of the address went on writing). Only
     * the visitor himself has the address of the request, and a moderator does not lock himself out.
     *
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    protected function authoriseNotIpBanned(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Only the guests: such a ban comes from an old version, is not in the list of the banned users, and would stop all the members
        // behind the address of a provider.
        if ($user->userid || KunenaUserHelper::getMyself()->userid) {
            return null;
        }

        $ban = KunenaBan::getBanOfIp(KunenaUserHelper::getUserIp());

        if (!$ban instanceof KunenaBan) {
            return null;
        }

        if (!$ban->isLifetime()) {
            return new KunenaExceptionAuthorise(Text::sprintf('COM_KUNENA_POST_ERROR_USER_BANNED_NOACCESS_EXPIRY', KunenaDate::getInstance($ban->expiration)->toKunena()), 403);
        }

        return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_USER_BANNED_NOACCESS'), 403);
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseNotSection(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if category is not a section
        if ($this->isSection()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_IS_SECTION'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authorisePoll(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if polls are enabled at all
        if (!KunenaFactory::getConfig()->pollEnabled) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_POLLS_DISABLED'), 403);
        }

        // Check if polls are not enabled in this category
        if (!$this->allowPolls) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_POLLS_NOT_ALLOWED'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseRead(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // The categories are those of this user (a notification asks for a subscriber, not for the user who is logged in).
        $catids = KunenaAccess::getInstance()->getAllowedCategories($user);

        // Checks if user can read category
        if (!$this->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 404);
        }

        // On a multilingual site a category of another language is not shown, and a category of another forum of the site neither:
        // to the visitor, the language and the forum are those of his page. Not to another user (the subscriber of an e-mail, which
        // the scheduler sends in the request of any visitor): the e-mails of the other languages were dropped as sent.
        if ($user->userid == KunenaUserHelper::getMyself()->userid) {
            if (!KunenaMultilanguage::isVisible($this->language)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 404);
            }

            $scope = KunenaCategoryHelper::getForumScope();

            if ($scope !== null && !isset($scope[$this->id])) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 404);
            }
        }

        if (empty($catids[$this->id])) {
            if ($user->exists()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
            }

            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseSubscribe(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if user is guest and they can create or reply topics
        $config = KunenaFactory::getConfig();

        if (!$config->allowSubscriptions || $config->topicSubscriptions == 'disabled') {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_SUBSCRIPTIONS'), 403);
        }

        if ($user->userid == 0) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_SUBSCRIPTIONS'), 401);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseUnlocked(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that category is not locked or that user is a moderator
        if ($this->locked && (!$user->userid || !$user->isModerator($this))) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_CATEGORY_LOCKED'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function authoriseUpload(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if attachments are allowed
        if (KunenaAttachmentHelper::getExtensions($this, $user) === false) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_UPLOAD_NOT_ALLOWED'), 403);
        }

        return null;
    }

    /**
     * An image may be attached in the category (the image types of the user here). createimage and createfile asked Upload, which
     * is true when images or files are allowed: a file uploaded in a category where the user may attach files went into a post of
     * a category where he may attach images only.
     *
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    protected function authoriseUploadImage(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        if (KunenaAttachmentHelper::getImageExtensions($this, $user) === false) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_UPLOAD_NOT_ALLOWED'), 403);
        }

        return null;
    }

    /**
     * A file which is no image may be attached in the category (the file types of the user here), see authoriseUploadImage().
     *
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    protected function authoriseUploadFile(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        if (KunenaAttachmentHelper::getFileExtensions($this, $user) === false) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_CATEGORY_AUTHORISE_FAILED_UPLOAD_NOT_ALLOWED'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     */
    protected function authoriseVote(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if user is guest
        if ($user->userid == 0) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POLL_NOT_LOGGED'), 401);
        }

        return null;
    }

    /**
     * @param   array|null  $src      src
     *
     * @param   array|null  $fields   fields
     *
     * @param   bool        $include  include
     *
     * @return  boolean  True on success.
     * @see     KunenaDatabaseObject::bind()
     *
     * @since   Kunena 6.0
     */
    public function bind(?array $src = null, ?array $fields = null, $include = false): bool
    {
        if (isset($src['channels']) && \is_array($src['channels'])) {
            // The forms send an empty value too: a browser sends nothing for a list without a choice, and the old channels stayed.
            $src['channels'] = implode(',', array_filter($src['channels'], static fn ($channel): bool => (string) $channel !== ''));
        }

        $result = parent::bind($src, $fields, $include);

        // A field which is given is saved as it is given, not the value which it had before the translation of the page was put on
        // it: the name, the description and the header edited in the form of the forum of a multilingual site were not saved.
        foreach (array_keys((array) $src) as $field) {
            unset($this->_translated[$field]);
        }

        // A category without a set of topic icons (the column is empty) uses the default set: the pages and the icons need a name.
        // The name of one folder of media/kunena/topic_icons, nothing else: the name is a part of paths and of the address of the
        // images of the topics, and an administrator of one category saved a text with a quote in it, which closed the src of
        // the image for every reader of the list (the form offers the folders, the save took any text).
        if (empty($this->iconset) || preg_match('/^[\w\-]+$/D', (string) $this->iconset) !== 1) {
            $this->iconset = 'default';
        }

        if (!($this->params instanceof Registry)) {
            $registry = new Registry();

            if (\is_array($this->params)) {
                $registry->loadArray($this->params);
            } else {
                $registry->loadString($this->params);
            }

            $this->params = $registry;
        }

        return $result;
    }

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected function buildInfo(): void
    {
        if ($this->_topics !== false) {
            return;
        }

        $this->_topics  = 0;
        $this->_posts   = 0;
        $this->_lastcat = $this;

        $categories[$this->id] = $this;

        $categories += $this->getChannels();
        $categories += KunenaCategoryHelper::getChildren($this->id);

        // On a multilingual site the topics which the lists show: "56 topics" stood over a list of the 41 in the language of the page.
        $counts = KunenaCategoryHelper::getLanguageCounts();

        foreach ($categories as $category) {
            $category->buildInfo();
            $lastCategory  = $category->getLastCategory();
            $this->_topics += $category->_topics ?: ($counts === null ? max($category->numTopics, 0) : $counts[$category->id]['topics'] ?? 0);
            $this->_posts += $category->_posts ?: ($counts === null ? max($category->numPosts, 0) : $counts[$category->id]['posts'] ?? 0);

            // A child where the users see only their own topics, and the newest topic is of somebody else: it is not shown (getLastTopic()), and
            // this category had "No topics" in the place of its own last post.
            if (
                $lastCategory->shownLastPostTime() && $this->_lastcat->shownLastPostTime() < $lastCategory->shownLastPostTime()
                && (!$lastCategory->params->get('ownTopicsOnly') || KunenaTopicHelper::get($lastCategory->getShownLastTopicId())->isAuthorised('read'))
            ) {
                $this->_lastcat = $lastCategory;
            }
        }
    }

    /**
     * @see     KunenaDatabaseObject::check()
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function check(): bool
    {
        $this->alias = trim((string) $this->alias);

        // An alias which is made from the name can start with the id of the category (the setting of the SEF).
        $this->autoAlias = empty($this->alias);

        if (empty($this->alias)) {
            // Not the translation of the page which saves it first (a new post does).
            $this->alias = $this->getOriginalName();
        }

        if ($this->alias != $this->_alias) {
            // Room in the column (191 characters) for the id and for the number of freeAlias(): a longer alias, also one made from a long name,
            // was an error of the database, and the form of the category was lost.
            $this->alias = trim(mb_substr(KunenaRoute::stringURLSafe($this->alias), 0, 175), '-');

            // The id makes the alias of a new category unique: it is added after the first save (see saveInternal).
            if ($this->autoAlias && KunenaConfig::getInstance()->categoryAliasId) {
                if ($this->exists()) {
                    $this->alias = $this->withId($this->alias);
                } else {
                    return true;
                }
            }

            try {
                $free = $this->checkAlias($this->alias);
            } catch (Exception $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            // An alias of another category or a reserved word (the name of a view or a layout): the category was saved with it, its
            // address opened the other category or the view, and the alias table still named the other one. An alias which the
            // administrator typed is refused; an alias made from the name (a second category "General") takes the next free one.
            if ($free === false) {
                if (!$this->autoAlias) {
                    throw new KunenaException(Text::sprintf('COM_KUNENA_LIB_FORUM_CATEGORY_ERROR_ALIAS_RESERVED', $this->alias));
                }

                $this->alias = $this->freeAlias($this->alias);
            }
        }

        return true;
    }

    /**
     * The first free alias after the one given (general-2, general-3...), for an alias made from the name which is taken.
     *
     * @param   string  $alias  The alias which is taken.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function freeAlias(string $alias): string
    {
        for ($i = 0; $i < 100; $i++) {
            $alias = StringHelper::increment($alias, 'dash');

            if ($this->checkAlias($alias) !== false) {
                return $alias;
            }
        }

        throw new KunenaException(Text::sprintf('COM_KUNENA_LIB_FORUM_CATEGORY_ERROR_ALIAS_RESERVED', $alias));
    }

    /**
     * @param   string  $alias  alias
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function checkAlias(string $alias)
    {
        // Check if category is already using the alias.
        if ($this->_alias && $this->_alias == $alias) {
            return true;
        }

        // Check if alias is valid in current configuration.
        if (KunenaRoute::stringURLSafe($alias) != $alias) {
            return false;
        }

        // The names of the views and the layouts are reserved whatever the table of the aliases has: only the sample data puts
        // them there (and not "attachment" nor "inbox"). A category "Attachment" took the address of every attachment.
        if (isset(KunenaRoute::$views[strtolower($alias)]) || isset(KunenaRoute::$layouts[strtolower($alias)])) {
            return false;
        }

        $item = KunenaRoute::resolveAlias($alias);

        // Is alias free to be used?
        if ($item === []) {
            // The database takes "schon" and "schön" (Unicode aliases) for the same key, which PHP does not: the alias was free here, and the
            // save replaced the one of the other category, whose page was gone.
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->select([$db->quoteName('type'), $db->quoteName('item')])
                ->from($db->quoteName('#__kunena_aliases'))
                ->where($db->quoteName('alias') . ' = ' . $db->quote($alias));
            $same  = $db->setQuery($query)->loadObject();

            return !$same || ($same->type === 'catid' && (int) $same->item === (int) $this->id) ? 'insert' : false;
        }

        // Fail if alias is reserved or used by another category.
        if (empty($item['catid']) || $item['catid'] != $this->id) {
            return false;
        }

        return 'update';
    }

    /**
     * Method to check in the \Kunena\Forum\Libraries\Forum\Category\Category object.
     *
     * @return  boolean  True on success.
     *
     * @since   Kunena 1.6
     */
    public function checkIn(): bool
    {
        if (!$this->_exists) {
            return true;
        }

        // Create the user table object
        $table = $this->getTable();
        $table->bind($this->getTableProperties());
        $table->exists($this->_exists);
        $result = $table->checkIn();

        // Assuming all is well at this point lets bind the data
        $params = $this->params;
        $this->setProperties($table->getProperties());
        $this->params = $params;

        //$options = ['defaultgroup' => 'com_kunena'];
        //$cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', $options);
        // $cache->clean('categories');

        return $result;
    }

    /**
     * Method to check out the \Kunena\Forum\Libraries\Forum\Category\Category object.
     *
     * @param   integer  $who  who
     *
     * @return  boolean  True if checked out by somebody else.
     *
     * @since   Kunena 1.6
     */
    public function checkout(int $who): bool
    {
        if (!$this->_exists) {
            return false;
        }

        // Create the user table object
        $table = $this->getTable();
        $table->bind($this->getTableProperties());
        $table->exists($this->_exists);
        $result = $table->checkout($who);

        // Assuming all is well at this point lets bind the data
        $params = $this->params;
        $this->setProperties($table->getProperties());
        $this->params = $params;

        return $result;
    }

    /**
     * Delete this category and all related information from the database.
     *
     * @return  boolean  True on success
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function delete(): bool
    {
        if (!$this->exists()) {
            return true;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        // The parent of the category as it is now, for its subcategories below: a category deleted after its parent (the list of
        // the backend deletes both, the parent first) has its new parent in the database only, and they went to the deleted one.
        $parentid = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('parentid'))
                ->from($db->quoteName('#__kunena_categories'))
                ->where($db->quoteName('id') . ' = ' . (int) $this->id),
        )->loadResult();
        $parentid = $parentid === null ? (int) $this->parentid : (int) $parentid;

        // An unpublished category hides everything below it. Its subcategories are shown again when they get the parent of the deleted one.
        $shown = [];

        for ($below = (int) $this->published === 1 ? [] : [(int) $this->id]; $below; $shown = array_merge($shown, $below)) {
            $below = array_diff(array_map(intval(...), (array) $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__kunena_categories'))
                    ->whereIn($db->quoteName('parentid'), $below),
            )->loadColumn()), $shown, [(int) $this->id]);
        }

        // The subcategories go to the parent of the deleted category. They kept the deleted one as their parent: they were in no
        // list of the forum any more, and a post in one of them ended in an error.
        // Before the category itself: when the delete was stopped halfway they had no parent, and Diagnostics could only delete them.
        // They come after the categories which are there, in their own order: with their old numbers (1, 2...) they went above them. (The highest number
        // is read in a query around it: MySQL does not read the table which it updates.)
        $last = $db->createQuery()
            ->select('MAX(' . $db->quoteName('ordering') . ') AS ' . $db->quoteName('last'))
            ->from($db->quoteName('#__kunena_categories'))
            ->where($db->quoteName('parentid') . ' = ' . $parentid);
        $children = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['id', 'parentid', 'ordering']))
                ->from($db->quoteName('#__kunena_categories'))
                ->where($db->quoteName('parentid') . ' = ' . (int) $this->id),
        )->loadObjectList();
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_categories'))
            ->set($db->quoteName('parentid') . ' = ' . $parentid)
            ->set(
                $db->quoteName('ordering') . ' = ' . $db->quoteName('ordering')
                . ' + COALESCE((SELECT ' . $db->quoteName('last') . ' FROM (' . $last . ') AS ' . $db->quoteName('siblings') . '), 0)',
            )
            ->where($db->quoteName('parentid') . ' = ' . (int) $this->id);
        $db->setQuery($query)->execute();

        // The subscriptions and read marks of topics which are in another category already belong to those topics: a merge of categories
        // which was stopped while a topic moved, and run again, deleted them.
        foreach (['#__kunena_user_topics', '#__kunena_user_read'] as $table) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName($table, 'a')
                . ' INNER JOIN ' . $db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('a.topic_id')
                . ' SET ' . $db->quoteName('a.category_id') . ' = ' . $db->quoteName('t.category_id')
                . ' WHERE ' . $db->quoteName('a.category_id') . ' = ' . (int) $this->id
                . ' AND ' . $db->quoteName('t.category_id') . ' <> ' . (int) $this->id,
            )->execute();
        }

        try {
            if (!parent::delete()) {
                return false;
            }
        } finally {
            // Refused (a plugin, the database): the subcategories stay where they were, a hidden category still hides them.
            if ($this->exists()) {
                foreach ($children as $child) {
                    $db->updateObject('#__kunena_categories', $child, 'id');
                }
            }
        }

        $access = KunenaAccess::getInstance();
        $access->clearCache();

        $catid  = $db->quote($this->id);

        // The moderators of the category, whose flag of moderator is worked out again after their rows are deleted below: it stayed
        // set for a user who moderated only this category (and the user page of the backend then offered him the global right).
        $moderators = array_map(intval(...), (array) $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('user_id'))
                ->from($db->quoteName('#__kunena_user_categories'))
                ->where($db->quoteName('category_id') . ' = ' . $catid)
                ->where($db->quoteName('role') . ' = 1'),
        )->loadColumn());

        $simple = [
            // Aliases, user topics, user categories, user read
            ['#__kunena_aliases', 'item', $db->quoteName('type') . ' = ' . $db->quote('catid')],
            ['#__kunena_user_topics', 'category_id', null],
            ['#__kunena_user_categories', 'category_id', null],
            ['#__kunena_user_read', 'category_id', null],
            // The translations of the name and the descriptions (7.2)
            ['#__kunena_categories_translations', 'category_id', null],
        ];
        $queries = [];

        // The files of the messages go with them (their row, and the file on the disk when the row is gone): they stayed, as rows
        // without a message and as files which the site serves without the protection.
        $mesids = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__kunena_messages'))
                ->where($db->quoteName('catid') . ' = ' . $catid),
        )->loadColumn();

        foreach (KunenaAttachmentHelper::getByMessage(array_map(intval(...), $mesids), 'none') as $attachment) {
            $attachment->delete();
        }

        $deletedTopics = KunenaTopicHelper::withoutShadows($db, $db->quoteName('category_id') . ' = ' . $catid);

        // The ratings of the topics and their Joomla tags (7.2): the rows would stay for topics which are gone.
        $topicIds = $db->createQuery();
        $topicIds->select($db->quoteName('tr.id'))
            ->from($db->quoteName('#__kunena_topics', 'tr'))
            ->where($db->quoteName('tr.category_id') . ' = ' . $catid);

        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_rate'))
            ->where($db->quoteName('topic_id') . ' IN (' . $topicIds . ')');
        $queries[] = $query;

        $query = $db->createQuery();
        $query->delete($db->quoteName('#__contentitem_tag_map'))
            ->where($db->quoteName('type_alias') . ' = ' . $db->quote('com_kunena.topic'))
            ->where($db->quoteName('content_item_id') . ' IN (' . $topicIds . ')');
        $queries[] = $query;

        $messageIds = $db->createQuery();
        $messageIds->select($db->quoteName('mm.id'))
            ->from($db->quoteName('#__kunena_messages', 'mm'))
            ->where($db->quoteName('mm.catid') . ' = ' . $catid);

        foreach ($simple as [$table, $column, $extra]) {
            $query = $db->createQuery();
            $query->delete($db->quoteName($table))
                ->where($db->quoteName($column) . ' = ' . $catid);

            if ($extra) {
                $query->where($extra);
            }

            $queries[] = $query;
        }

        // Delete thank yous
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_thankyou'))
            ->where($db->quoteName('postid') . ' IN (' . $messageIds . ')');
        $queries[] = $query;

        // Delete the record of the rewarded thank yous
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_thankyou_rewards'))
            ->where($db->quoteName('message_id') . ' IN (' . $messageIds . ')');
        $queries[] = $query;

        // Delete reactions
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_reactions'))
            ->where($db->quoteName('message_id') . ' IN (' . $messageIds . ')');
        $queries[] = $query;

        // Delete the edit history
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_messages_history'))
            ->where($db->quoteName('message_id') . ' IN (' . $messageIds . ')');
        $queries[] = $query;

        // Delete the posts collected for the digests
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_digest'))
            ->where($db->quoteName('message_id') . ' IN (' . $messageIds . ')');
        $queries[] = $query;

        // Delete the bookmarks
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_bookmarks'))
            ->where($db->quoteName('message_id') . ' IN (' . $messageIds . ')');
        $queries[] = $query;

        // Delete poll users, poll options and polls
        foreach ([['#__kunena_polls_users', 'pollid'], ['#__kunena_polls_options', 'pollid'], ['#__kunena_polls', 'id']] as [$table, $column]) {
            $pollIds = $db->createQuery();
            $pollIds->select($db->quoteName('tt.poll_id'))
                ->from($db->quoteName('#__kunena_topics', 'tt'))
                ->where($db->quoteName('tt.category_id') . ' = ' . $catid)
                ->where($db->quoteName('tt.moved_id') . ' = 0');

            $query = $db->createQuery();
            $query->delete($db->quoteName($table))
                ->where($db->quoteName($column) . ' IN (' . $pollIds . ')');
            $queries[] = $query;
        }

        // Delete the private messages of the posts (their text was left in the database for good, shown nowhere)
        $queries[] = KunenaPrivateMessage::deleteOfMessagesQuery((string) $messageIds);

        // Delete message texts
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_messages_text'))
            ->where($db->quoteName('mesid') . ' IN (' . $messageIds . ')');
        $queries[] = $query;

        // Delete messages
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('catid') . ' = ' . $catid);
        $queries[] = $query;

        // Delete the shadows which the topics left in other categories: links to a page which is gone. (The list of the topics is made in a
        // query around it: MySQL does not read the table from which it deletes.)
        $topicIds = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('category_id') . ' = ' . $catid);
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('moved_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM (' . $topicIds . ') AS ' . $db->quoteName('gone') . ')');
        $queries[] = $query;

        // Delete topics
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('category_id') . ' = ' . $catid);
        $queries[] = $query;

        foreach ($queries as $query) {
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        KunenaTopicHelper::tellDeleted($deletedTopics);
        KunenaUserHelper::recount();
        KunenaMessageThankyouHelper::recount();

        $access->clearCache();

        foreach ($moderators as $userid) {
            // Read again: a user loaded before in the request has the flag of then.
            $user = KunenaUserHelper::get($userid, true);

            if ($user->exists() && (int) $user->moderator !== (int) !empty($access->getModeratorStatus($user))) {
                $user->moderator = (int) !empty($access->getModeratorStatus($user));
                $user->save();
            }
        }

        // The own icon image of the category (7.2).
        KunenaCategoryIcon::delete((int) $this->id);

        $this->id = null;
        KunenaCategoryHelper::register($this);

        // Smart Search did not have the messages of the subcategories which are shown again, until its whole index was made again.
        if ($shown !== []) {
            foreach ($shown as $id) {
                KunenaCategoryHelper::get($id, true);
            }

            try {
                KunenaMessageHelper::indexAgain((array) $db->setQuery(
                    $db->createQuery()
                        ->select($db->quoteName('id'))
                        ->from($db->quoteName('#__kunena_messages'))
                        ->whereIn($db->quoteName('catid'), $shown),
                )->loadColumn());
            } catch (Throwable) {
                // The category is deleted: the index of the search can be made again in Smart Search.
            }
        }

        return true;
    }

    /**
     * @param   string  $alias  alias
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function deleteAlias(string $alias): bool
    {
        // Do not delete valid alias.
        if (StringHelper::strtolower($this->alias) == StringHelper::strtolower($alias)) {
            return false;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->delete()
            ->from($db->quoteName('#__kunena_aliases'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('catid'))
            ->andWhere($db->quoteName('item') . ' = ' . $db->quote($this->id))
            ->andWhere($db->quoteName('alias') . ' = ' . $db->quote($alias));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return (bool) $db->getAffectedRows();
    }

    /**
     * @param   string  $field  Field to be displayed.
     *
     * @return  integer|string
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function displayField(string $field)
    {
        return match ($field) {
            'id'            => \intval($this->id),
            'name'          => KunenaParser::parseText((string) $this->name, '', 'category_name'),
            'icon'          => KunenaParser::parseText((string) $this->name, '', 'category_icon'),
            'description'   => KunenaParser::parseBBCode((string) $this->{$field}, '', '', '', 'category_description'),
            'topictemplate' => KunenaParser::parseBBCode((string) $this->{$field}, '', '', '', 'category_topictemplate'),
            'headerdesc'    => KunenaParser::parseBBCode((string) $this->{$field}, '', '', '', $this->isSection() ? 'section_headerdesc' : 'category_headerdesc'),
            default         => '',
        };
    }

    /**
     * This function formats a number to n significant digits when above
     * 10,000. Starting at 10,000 the output changes to 10k, starting
     * at 1,000,000 the output switches to 1m. Both k and m are defined
     * in the language file. The significant digits are used to limit the
     * number of digits displayed when in 10k or 1m mode.
     *
     * @param   int  $number     Number to be formated
     * @param   int  $precision  Significant digits for output
     *
     * @return  float|integer|string
     *
     * @since   Kunena 6.0
     */
    public function formatLargeNumber(int $number, $precision = 3)
    {
        // Do we need to reduce the number of significant digits?
        if ($number >= 10000) {
            // Round the number to n significant digits
            $number = round($number, -1 * \intval((log10($number) + 1)) + $precision);
        }

        if ($number < 10000) {
            $output = $number;
        } elseif ($number >= 1000000) {
            $output = $number / 1000000 . Text::_('COM_KUNENA_MILLION');
        } else {
            $output = $number / 1000 . Text::_('COM_KUNENA_THOUSAND');
        }

        return $output;
    }

    /**
     * Get users, who can administrate this category.
     *
     * @param   bool  $includeGlobal  include global
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getAdmins($includeGlobal = true): array
    {
        $access   = KunenaAccess::getInstance();
        $userlist = [];

        if (!empty($this->id)) {
            $userlist = $access->getAdmins($this->id);
        }

        if ($includeGlobal) {
            $userlist += $access->getAdmins();
        }

        return $userlist;
    }

    /**
     * @return array|null Array of Kunena aliases.
     *
     * @since   Kunena 6.0
     */
    public function getAliases(): ?array
    {
        if ($this->_aliases === null) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select('*')
                ->from($db->quoteName('#__kunena_aliases'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('catid'))
                ->andWhere($db->quoteName('item') . ' = ' . $db->quote($this->id));
            $db->setQuery($query);
            $this->_aliases = (array) $db->loadObjectList('alias');
        }

        return $this->_aliases;
    }

    /**
     * @return  $this
     *
     * @since   Kunena 6.0
     */
    public function getCategory(): self
    {
        return $this;
    }

    /**
     * @param   string  $action  action
     *
     * @return  KunenaCategory|KunenaCategory[]
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getChannels($action = 'read')
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        if ($this->_channels === false) {
            $this->_channels         = [];
            $this->_channels['none'] = [];

            if (empty($this->channels) || $this->channels == $this->id) {
                // No channels defined
                $this->_channels['none'][$this->id] = $this;
            } else {
                // Fetch all channels
                /** @var array<array-key, int> $ids */
                $ids = array_flip(explode(',', $this->channels));

                if (isset($ids[0]) || isset($ids['THIS'])) {
                    // Handle current category
                    $this->_channels['none'][$this->id] = $this;
                }

                if ($ids !== []) {
                    // More category channels
                    $this->_channels['none'] += KunenaCategoryHelper::getCategories(array_keys($ids), false, 'none');
                }

                if (isset($ids['CHILDREN'])) {
                    // Children category channels
                    // The children without a check ('none', as the list says): the action was given as the key of the option, so the
                    // default (what the visitor may read) left out the children he may not read from the list of all the channels.
                    $this->_channels['none'] += KunenaCategoryHelper::getChildren($this->id, 1, ['action' => 'none']);
                }

                // The categories which it showed are deleted: it shows its own topics again. It had no topics and took no new ones.
                if (!$this->_channels['none'] && !isset($ids['CHILDREN'])) {
                    $this->_channels['none'][$this->id] = $this;
                }
            }
        }

        if (!isset($this->_channels[$action])) {
            $this->_channels[$action] = [];

            foreach ($this->_channels['none'] as $channel) {
                if (($channel->id == $this->id && $action == 'read') || $channel->isAuthorised($action, null, false)) {
                    $this->_channels[$action][$channel->id] = $channel;
                }
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $this->_channels[$action];
    }

    /**
     * Returns list of children of this category.
     *
     * @param   int  $levels  How many levels to search.
     *
     * @return  array    List of \Kunena\Forum\Libraries\Forum\Category\Category objects.
     *
     * @since   Kunena 6.0
     */
    public function getChildren($levels = 0): array
    {
        return KunenaCategoryHelper::getChildren($this->id, $levels);
    }

    /**
     * Returns the published subcategories of this category, at any depth, which the user may subscribe to.
     *
     * @param   KunenaUser|null  $user  The user, the current user when null.
     *
     * @return  KunenaCategory[]  Keyed by category id.
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    public function getSubscribableChildren(?KunenaUser $user = null): array
    {
        $user     ??= KunenaUserHelper::getMyself();
        $children = [];

        // Every descendant is checked on its own rights: a category which fails the check does not hide its subcategories.
        foreach (KunenaCategoryHelper::getChildren($this->id, -1, ['action' => 'none']) as $id => $child) {
            if (!$child->tryAuthorise('subscribe', $user, false)) {
                $children[$id] = $child;
            }
        }

        return $children;
    }

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getIcon(): string
    {
        return KunenaFactory::getTemplate()->getCategoryIcon($this);
    }

    /**
     * Returns the global \Kunena\Forum\Libraries\Forum\Category\Category object.
     *
     * @param   mixed  $identifier  The category id to load.
     * @param   bool   $reload      Force reload from the database.
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getInstance($identifier = null, $reload = false): self
    {
        return KunenaCategoryHelper::get($identifier, $reload);
    }

    /**
     * The category with the newest post: this one or one of its children (buildInfo() starts with this one).
     *
     * @return  KunenaCategory
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getLastCategory()
    {
        $this->buildInfo();

        return $this->_lastcat;
    }

    /**
     * The topic with the newest post of this category (without its children) which the lists of the page show: on a multilingual site the one of
     * the language of the page or of all languages. The index had the French subject beside the number of the English topics.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getShownLastTopicId(): int
    {
        $counts = KunenaCategoryHelper::getLanguageCounts();

        return $counts === null ? (int) $this->last_topic_id : $counts[$this->id]['last'] ?? 0;
    }

    /**
     * The time of the last post of that topic.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function shownLastPostTime(): int
    {
        $counts = KunenaCategoryHelper::getLanguageCounts();

        return $counts === null ? (int) $this->last_post_time : $counts[$this->id]['time'] ?? 0;
    }

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getLastTopic(): KunenaTopic
    {
        $topic = KunenaTopicHelper::get($this->getLastCategory()->getShownLastTopicId());

        // The last topic is shown only to those who may read it: a category where the users only see their own topics, or a
        // last topic which is not in a category the user may see.
        if ($topic->exists() && !$topic->isAuthorised('read')) {
            return KunenaTopicHelper::get(0);
        }

        return $topic;
    }

    /**
     * @param   bool  $children  children
     * @param   bool  $xhtml     xhtml
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function getMarkReadUrl($children = false, $xhtml = true): string
    {
        if (!KunenaUserHelper::getMyself()->exists()) {
            return false;
        }

        $children = $children ? "&children=1" : '';
        $catid    = $this->id ? "&catid={$this->id}" : '';
        $token    = '&' . Session::getFormToken() . '=1';

        return (string) KunenaRoute::_("index.php?option=com_kunena&view=category&task=markread{$catid}{$children}{$token}", $xhtml);
    }

    /**
     * Get users, who can moderate this category.
     *
     * @param   bool  $includeGlobal  include global
     * @param   bool  $objects        objects
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getModerators($includeGlobal = true, $objects = true): array
    {
        $access   = KunenaAccess::getInstance();
        $userlist = [];

        if (!empty($this->id)) {
            $userlist += $access->getModerators($this->id);
        }

        if ($includeGlobal) {
            $userlist += $access->getModerators();
        }

        if ($userlist === []) {
            return $userlist;
        }

        $userlist = array_keys($userlist);

        return $objects ? KunenaUserHelper::loadUsers($userlist) : array_combine($userlist, $userlist);
    }

    /**
     * Returns new topics count from this category for current user.
     *
     * The lists of categories count them for all their categories at once (KunenaCategoryHelper::getNewTopics()); a category which
     * no list counted counts its own the first time (it gave nothing). It is 0 for a guest and when the forum does not show the
     * new topics.
     *
     * @param   mixed  $count  Internal parameter to set new count.
     *
     * @return integer  New topics count.
     *
     * @since   Kunena 6.0
     */
    public function getNewCount($count = null)
    {
        if ($count !== null) {
            $this->_new = $count;
        } elseif ($this->_new === null && $this->exists()) {
            // 0 first: getNewTopics() sets the count, and leaves it when there is nothing to count.
            $this->_new = 0;
            KunenaCategoryHelper::getNewTopics([(int) $this->id]);
        }

        return (int) $this->_new;
    }

    /**
     * @param   mixed  $user  user
     *
     * @since   Kunena 6.0
     */
    public function getNewTopicCategory($user = null): self
    {
        foreach ($this->getChannels() as $category) {
            if ($category->isAuthorised('topic.create', $user)) {
                return $category;
            }
        }

        $categories = KunenaCategoryHelper::getChildren(\intval($this->id), -1, ['action' => 'topic.create']);

        foreach ($categories as $category) {
            if ($category->isAuthorised('topic.create', null)) {
                return $category;
            }
        }

        return new self();
    }

    /**
     * @param   bool  $xhtml  xhtml
     *
     * @return  boolean|string|null
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getNewTopicUrl($xhtml = true)
    {
        if (!$this->getNewTopicCategory()->exists()) {
            return false;
        }

        $catid = $this->id ? "&catid={$this->id}" : '';

        return KunenaRoute::_("index.php?option=com_kunena&view=topic&layout=create{$catid}", $xhtml);
    }

    /**
     * The topics of a category whose last post is older than the time (the oldest first): the topics which purge() and trash()
     * take. The time is a condition of its own, not only of the caller (else a caller which gives only the time takes every topic).
     *
     * @param   DatabaseInterface  $db           The database.
     * @param   int                $catid        The category.
     * @param   int                $time         The time: the topics of a last post before it.
     * @param   string             $where        More conditions (SQL which starts with AND), from the prune of the tools.
     * @param   int                $limit        The most topics.
     * @param   bool               $skipDeleted  Leave out the deleted topics (the trash): 2 and 3, which the trash gives (it took
     *                                           them again, the oldest first, and trashed nothing new past its limit).
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function getOldTopicIds(DatabaseInterface $db, int $catid, int $time, string $where = '', int $limit = 1000, bool $skipDeleted = false): array
    {
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_topics', 'tt'))
            ->where($db->quoteName('tt.category_id') . ' = ' . $catid)
            ->where($db->quoteName('tt.last_post_time') . ' < ' . $time)
            ->order($db->quoteName('tt.last_post_time') . ' ASC');

        if ($skipDeleted) {
            $query->where($db->quoteName('tt.hold') . ' NOT IN (2, 3)');
        }

        // The conditions of the caller start with AND: a condition of their own (where() joins them with AND).
        $where = trim((string) preg_replace('/^\s*AND\b/i', '', $where));

        if ($where !== '') {
            $query->where($where);
        }
        $query->setLimit($limit);

        return array_map(intval(...), (array) $db->setQuery($query)->loadColumn());
    }

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getParent(): self
    {
        return KunenaCategoryHelper::get(\intval($this->parentid));
    }

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getPosts(): int
    {
        $this->buildInfo();

        return $this->_posts;
    }

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getReplies(): int
    {
        $this->buildInfo();

        return max($this->_posts - $this->_topics, 0);
    }

    /**
     * Method which  return the RSS feed URL for the actual category
     *
     * @param   bool|string  $xhtml  xhtml
     *
     * @return  boolean|string|void
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getRSSUrl($xhtml = true)
    {
        if (KunenaFactory::getConfig()->enableRss) {
            $params = '&catid=' . (int) $this->id;

            if (Factory::getContainer()->get(SiteApplication::class)->get('sef_suffix')) {
                return KunenaRoute::_("index.php?option=com_kunena&view=category&format=feed&layout=feed{$params}") . '?format=feed&type=' . KunenaFeedLink::type();
            }

            return KunenaRoute::_('index.php?option=com_kunena&view=category&format=feed&type=' . KunenaFeedLink::type() . "&layout=feed{$params}", $xhtml);
        }

        return;
    }

    /**
     * Get published state in text.
     *
     * @since   Kunena 4.0
     */
    public function getState(): string
    {
        switch ($this->hold) {
            case 0:
                return 'published';
            case 1:
                return 'unapproved';
            case 2:
            case 3:
                return 'deleted';
        }

        return 'unknown';
    }

    /**
     * Get if the user has subscribed on this category.
     *
     * @param   mixed  $userid  userid
     *
     * @since   Kunena 2.0
     * @throws  Exception
     */
    public function getSubscribed($userid = null): bool
    {
        if (!$this->exists()) {
            return false;
        }

        if (!$userid) {
            return false;
        }

        $userCategory = KunenaCategoryUserHelper::get($this->id, $userid);

        return (bool) $userCategory->subscribed;
    }

    /**
     * Get the table relevant properties. Override for your specific Object
     *
     * @return array    Assocative array with the propertie values of table
     *
     * @since   Kunena 6.4
     */
    protected function getTableProperties(): array
    {
        $properties = [
            'id'               => $this->id,
            'parentid'         => $this->parentid,
            'name'             => $this->name,
            'alias'            => $this->alias,
            'icon'             => $this->icon,
            'icon_id'          => $this->icon_id,
            'locked'           => $this->locked,
            'accesstype'       => $this->accesstype,
            'access'           => $this->access,
            'pubAccess'        => $this->pubAccess,
            'pubRecurse'       => $this->pubRecurse,
            'adminAccess'      => $this->adminAccess,
            'adminRecurse'     => $this->adminRecurse,
            'ordering'         => $this->ordering,
            'published'        => $this->published,
            'channels'         => $this->channels,
            'checked_out'      => $this->checked_out,
            'checked_out_time' => $this->checked_out_time,
            'review'           => $this->review,
            'allowAnonymous'   => $this->allowAnonymous,
            'postAnonymous'    => $this->postAnonymous,
            'hits'             => $this->hits,
            'description'      => $this->description,
            'headerdesc'       => $this->headerdesc,
            'topictemplate'    => $this->topictemplate,
            'class_sfx'        => $this->class_sfx,
            'allowPolls'       => $this->allowPolls,
            'topicOrdering'    => $this->topicOrdering,
            'iconset'          => $this->iconset,
            'numTopics'        => $this->numTopics,
            'numPosts'         => $this->numPosts,
            'last_topic_id'    => $this->last_topic_id,
            'last_post_id'     => $this->last_post_id,
            'last_post_time'   => $this->last_post_time,
            'params'           => $this->params,
            'allowRatings'     => $this->allowRatings,
            'language'         => $this->language ?: '*',
        ];

        // The translation of the page is only for showing: save the real values.
        foreach ($this->_translated as $field => $original) {
            $properties[$field] = $original;
        }

        return $properties;
    }

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getTopics(): int
    {
        $this->buildInfo();

        return $this->_topics;
    }

    /**
     * @param   mixed     $category  Fake category (or null).
     * @param   int|null  $action    Limitstart.
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getUri($category = null, $action = null): Uri
    {
        if (!$category) {
            $category = $this;
        } else {
            $category = KunenaCategoryHelper::get($category);
        }

        $uri = Uri::getInstance("index.php?option=com_kunena&view=category&catid={$category->id}");

        if ((string) $action === (string) (int) $action) {
            $uri->setVar('limitstart', $action);
        }

        return $uri;
    }

    /**
     * @param   mixed  $category  Fake category (or null).
     * @param   bool   $xhtml     True if URL needs to be escaped for XHTML.
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getUrl($category = null, $xhtml = true)
    {
        $category = $category ? KunenaCategoryHelper::get($category) : $this;

        return KunenaRoute::getCategoryUrl($category, $xhtml);
    }

    /**
     * Returns object containing user information from this category.
     *
     * @param   mixed  $user  user
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getUserInfo($user = null): KunenaCategoryUser
    {
        return KunenaCategoryUserHelper::get($this->id, $user);
    }

    /**
     * Are the replies hidden for guests (they are asked to log in to see the answers): the setting of the category, or when the category
     * has none (empty), the global setting of the forum.
     *
     * @since   Kunena 8.0
     */
    public function hidesRepliesForGuests(): bool
    {
        $value = $this->params instanceof Registry ? $this->params->get('teaser', '') : '';

        if ($value === '' || $value === null) {
            return (bool) KunenaConfig::getInstance()->teaser;
        }

        return (bool) (int) $value;
    }

    /**
     * Returns true if user is authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     *
     * @throws Exception
     *@since   Kunena 4.0
     */
    public function isAuthorised($action = 'read', ?KunenaUser $user = null): bool
    {
        if (KunenaFactory::getConfig()->readOnly) {
            // Nothing changes in read-only mode. The rights of a moderator and of an administrator of the category stay what they are: they
            // also decide what somebody may see, and an administrator manages the categories in the backend (all was refused there).
            if (!\in_array($action, ['topic.read', 'read', 'moderate', 'admin'], true)) {
                return false;
            }
        }

        return !$this->tryAuthorise($action, $user, false);
    }

    /**
     * The language for the address of a page of a category of one language, on a multilingual site, when the address is made outside of the pages
     * of that language.
     *
     * @return  string  Like "&lang=fr". Empty: the category opens in every language.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getLanguageQuery(): string
    {
        $language = (string) $this->language;

        if (\in_array($language, ['', KunenaMultilanguage::ALL], true) || !Multilanguage::isEnabled()) {
            return '';
        }

        // The short code ("fr"): the language filter knows the languages of an address by it.
        $sef = (string) (LanguageHelper::getLanguages('lang_code')[$language]->sef ?? '');

        return $sef !== '' ? '&lang=' . rawurlencode($sef) : '';
    }

    /**
     * Method to check if an item is checked out.
     *
     * @param   int  $userid  userid
     *
     * @since   Kunena 1.6
     */
    public function isCheckedOut(int $userid): bool
    {
        if (!$this->_exists) {
            return false;
        }

        // Create the user table object
        $table = $this->getTable();
        $table->bind($this->getTableProperties());
        $table->exists($this->_exists);

        return $table->isCheckedOut($userid);
    }

    /**
     * May the members post anonymously in the category. Not where the users see only their own topics: an anonymous topic has no author, so its
     * starter could never open it again nor read the answers.
     *
     * @since   Kunena 8.0
     */
    public function allowsAnonymous(): bool
    {
        return $this->allowAnonymous && !$this->params->get('ownTopicsOnly');
    }

    /**
     * @since   Kunena 6.0
     */
    public function isSection(): bool
    {
        return $this->parentid == 0;
    }

    /**
     * @see     KunenaDatabaseObject::load()
     *
     * @param   int|null  $id  id
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function load($id = null): bool
    {
        $exists = parent::load($id);

        if (!$this->_saving) {
            $this->_alias = $this->alias;
        }

        $registry = new Registry();

        if ($this->params) {
            $registry->loadString($this->params);
        }

        $this->params = $registry;

        // Register category if it exists
        if ($exists) {
            KunenaCategoryHelper::register($this);
        }

        return $exists;
    }

    /**
     * @param   array|null  $fields      fields
     * @param   mixed       $user        user
     * @param   array|null  $safefields  safefields
     *
     * @throws Exception
     *@since   Kunena 6.0
     */
    public function newTopic(?array $fields = null, $user = null, ?array $safefields = null): array
    {
        // The category which gets the topic: this one, or another one (a category can send its new topics to another category,
        // and the caller can name one). The review of that category decides whether the first post waits for approval: it was the
        // review of this category, so a topic sent into a moderated category through a category without review was published.
        $target          = isset($safefields['category_id']) ? KunenaCategoryHelper::get((int) $safefields['category_id']) : $this->getNewTopicCategory($user);
        $catid           = $safefields['category_id'] ?? $target->id;
        $target          = $target->exists() ? $target : $this;
        $user            = KunenaUserHelper::get($user);
        $message         = new KunenaMessage();
        $message->catid  = $catid;
        $message->name   = $user->getName('');
        $message->userid = $user->userid;
        $message->ip     = !empty(KunenaUserHelper::getUserIp()) ? KunenaUserHelper::getUserIp() : '';
        $message->hold   = $target->review ? (int) !$target->isAuthorised('moderate', $user) : 0;

        if ($safefields) {
            $message->bind($safefields);
        }

        if ($fields) {
            $message->bind($fields, ['name', 'email', 'subject', 'message'], true);
        }

        $topic              = new KunenaTopic();
        $topic->category_id = $catid;
        $topic->hold        = KunenaForum::TOPIC_CREATION;
        $topic->rating      = 0;
        $topic->params      = '';

        if ($safefields) {
            $topic->bind($safefields);
        }

        if ($fields) {
            $topic->bind($fields, ['subject', 'icon_id'], true);
        }

        $message->setTopic($topic);

        return [$topic, $message];
    }

    /**
     * Purge old topics from this category. Removes topics from the database.
     *
     * @param   int    $time    time
     * @param   array  $params  params
     * @param   int    $limit   limit
     *
     * @return  integer  Number of purged topics.
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function purge(int $time, $params = [], $limit = 1000): int
    {
        if (!$this->exists()) {
            return 0;
        }

        $where = isset($params['where']) ? (string) $params['where'] : '';
        $ids   = [];

        try {
            $ids = self::getOldTopicIds(Factory::getContainer()->get('DatabaseDriver'), (int) $this->id, $time, $where, (int) $limit);
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        if ($ids === []) {
            return 0;
        }

        $count = KunenaTopicHelper::delete($ids);

        KunenaUserHelper::recount();
        // The thank yous of the messages are deleted with them: the counters of their authors (a delete of one topic counts them
        // again too) kept them, until the recount of the tools.
        KunenaMessageThankyouHelper::recount();
        KunenaCategoryHelper::recountBatch($this->id);
        KunenaAttachmentHelper::cleanup();

        return $count;
    }

    /**
     * Remove moderator from this category.
     *
     * @example if ($category->isAuthorised('admin')) $category->removeModerator($user);
     *
     * @param   mixed  $user  user
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function removeModerator($user = null): bool
    {
        return $this->setModerator($user, false);
    }

    /**
     * @see     KunenaDatabaseObject::saveInternal()
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function saveInternal(): bool
    {
        // Reorder categories
        $table = $this->getTable();
        $table->bind($this->getTableProperties());
        $table->exists($this->_exists);

        // The alias made from the name of a new category gets its id now: the id exists after the first save.
        if ($this->autoAlias && KunenaConfig::getInstance()->categoryAliasId && $this->exists()) {
            $withId = $this->withId($this->alias);

            if ($withId !== $this->alias) {
                $this->alias = $withId;

                $db    = Factory::getContainer()->get('DatabaseDriver');
                $query = $db->createQuery()
                    ->update($db->quoteName('#__kunena_categories'))
                    ->set($db->quoteName('alias') . ' = ' . $db->quote($withId))
                    ->where($db->quoteName('id') . ' = ' . (int) $this->id);
                $db->setQuery($query)->execute();
            }
        }

        // Update alias
        $success = $this->addAlias($this->alias);

        if ($success) {
            $this->_alias = $this->alias;
        }

        if ($this->reorderOnSave) {
            $table->reOrder();
            $this->ordering = $table->ordering;
        }

        // Clear cache
        $access = KunenaAccess::getInstance();
        $access->clearCache();

        KunenaCacheHelper::clear();

        return true;
    }

    /**
     * Add or remove moderator from this category.
     *
     * @example if ($category->isAuthorised('admin')) $category->setModerator($user, true);
     *
     * @param   mixed  $user   KunenaUser object
     *
     * @param   bool   $value  value
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function setModerator($user = null, $value = false): bool
    {
        return KunenaAccess::getInstance()->setModerator($this, $user, $value);
    }

    /**
     * Subscribe / Unsubscribe user to this category.
     *
     * @param   boolean  $value  True for subscribe, false for unsubscribe.
     * @param   mixed    $user   user
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function subscribe($value = true, $user = null): bool
    {
        $userCategory             = KunenaCategoryUserHelper::get($this->id, $user);
        $userCategory->subscribed = (int) $value;

        if (!$userCategory->params) {
            $userCategory->params = '';
        }

        $saved = false;

        try {
            $saved = $userCategory->save();
        } catch (Exception $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $saved;
    }

    /**
     * @param   int  $count  count
     *
     * @return  string
     *
     * @since   Kunena 5.0.13
     */
    public function totalCount(int $count)
    {
        if ($count) {
            if ($count > 1) {
                return Text::plural('COM_KUNENA_X_TOPICS_MORE', $this->formatLargeNumber($count));
            }

            return Text::plural('COM_KUNENA_X_TOPICS_1', $count);
        }

        return Text::_('COM_KUNENA_X_TOPICS_0');
    }

    /**
     * Trash old topics in this category: their state becomes deleted.
     *
     * @param   int    $time    time
     * @param   array  $params  params
     * @param   int    $limit   limit
     *
     * @return  integer  Number of trashed topics.
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function trash(int $time, $params = [], $limit = 1000): int
    {
        if (!$this->exists()) {
            return 0;
        }

        $where = isset($params['where']) ? (string) $params['where'] : '';
        $ids   = [];

        try {
            $ids = self::getOldTopicIds(Factory::getContainer()->get('DatabaseDriver'), (int) $this->id, $time, $where, (int) $limit, true);
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        if ($ids === []) {
            return 0;
        }

        $count = KunenaTopicHelper::trash($ids);

        // The posts of the users in these topics (the count of a user is the sum of them): the trash changes the messages in the
        // database only, so every author kept the posts of his trashed topics (and his rank) until a recount of the tools.
        KunenaTopicUserHelper::recount($ids);
        KunenaUserHelper::recount();
        KunenaCategoryHelper::recountBatch($this->id);

        return $count;
    }

    /**
     * Throws an exception if user isn't authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     * @param   bool             $throw   throw
     *
     * @return  KunenaExceptionAuthorise|boolean
     *
     * @throws Exception
     *@since   Kunena 4.0
     */
    public function tryAuthorise($action = 'read', ?KunenaUser $user = null, $throw = true)
    {
        // Special case to ignore authorisation.
        if ($action == 'none') {
            return false;
        }

        // Load user if not given.
        $user ??= KunenaUserHelper::getMyself();

        // Optimise read access check.
        if ($action == 'read') {
            $exception = $this->authoriseRead($user);

            if ($throw && $exception instanceof KunenaExceptionAuthorise) {
                throw $exception;
            }

            return $exception;
        }

        // A user without an id (null) is a guest in the caches.
        $userid = $user->userid ?? 0;

        // Use local authentication cache to speed up the authentication calls.
        if (empty($this->_authcache[$userid][$action])) {
            // Unknown action - throw invalid argument exception.
            if (!isset(self::$actions[$action])) {
                throw new InvalidArgumentException(Text::sprintf('COM_KUNENA_LIB_AUTHORISE_INVALID_ACTION', $action), 500);
            }

            // Load custom authorisation from the plugins (except for admins and moderators).
            if (!$user->isModerator($this) && !isset($this->authorised[$userid])) {
                $this->authorised[$userid] = KunenaAccess::getInstance()->authoriseActions($this, $userid);
            }

            $forced = $this->authorised[$userid][$action] ?? null;

            if ($forced instanceof KunenaExceptionAuthorise) {
                // A plugin refuses the action with its own reason.
                $this->_authcache[$userid][$action] = $forced;
            } elseif ($forced === false) {
                // Plugin forces authorisation to fail.
                $this->_authcache[$userid][$action] = new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $user->userid ? 403 : 401);
            } else {
                // Do the authorisation.
                $this->_authcache[$userid][$action] = null;

                foreach (self::$actions[$action] as $function) {
                    if (!isset($this->_authfcache[$userid][$function])) {
                        $authFunction                          = 'authorise' . $function;
                        $this->_authfcache[$userid][$function] = $this->{$authFunction}($user);
                    }

                    $error = $this->_authfcache[$userid][$function];

                    if ($error) {
                        $this->_authcache[$userid][$action] = $error;
                        break;
                    }
                }
            }
        }

        $exception = $this->_authcache[$userid][$action];

        // Throw or return the exception.
        if ($throw && $exception) {
            throw $exception;
        }

        return $exception;
    }

    /**
     * @param   KunenaTopic  $topic       topic
     * @param   int          $topicdelta  topicdelta
     * @param   int          $postdelta   postdelta
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function update(KunenaTopic $topic, $topicdelta = 0, $postdelta = 0): bool
    {
        if (!$topic->id) {
            return false;
        }

        if (!$topicdelta && !$postdelta) {
            return $this->updateFrom($topic, 0, 0);
        }

        // One change of the counts at a time, from the numbers of now, as in the topic: two posts which were sent together in the
        // category were counted as one.
        $db = Factory::getContainer()->get('DatabaseDriver');

        return KunenaMessageLock::run($db, 'category.' . (int) $this->id, function () use ($db, $topic, $topicdelta, $postdelta): bool {
            $columns = ['numTopics', 'numPosts', 'last_topic_id', 'last_post_id', 'last_post_time'];
            $query   = $db->createQuery()
                ->select($db->quoteName($columns))
                ->from($db->quoteName('#__kunena_categories'))
                ->where($db->quoteName('id') . ' = ' . (int) $this->id);

            foreach ($db->setQuery($query)->loadAssoc() ?: [] as $column => $value) {
                // The save compares with the numbers of now: one which was the same as the loaded one after the change was not written.
                $this->{$column} = $this->_row[$column] = (int) $value;
            }

            return $this->updateFrom($topic, (int) $topicdelta, (int) $postdelta);
        }, false);
    }

    /**
     * @param   KunenaTopic  $topic       topic
     * @param   int          $topicdelta  topicdelta
     * @param   int          $postdelta   postdelta
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function updateFrom(KunenaTopic $topic, int $topicdelta, int $postdelta): bool
    {
        $update = false;

        if ($topicdelta || $postdelta) {
            // Update topic and post count
            $this->numTopics += $topicdelta;
            $this->numPosts += $postdelta;
            $update          = true;
        }

        if (
            $topic->exists() && $topic->hold == 0 && $topic->moved_id == 0 && $topic->category_id == $this->id
            && ($this->last_post_time < $topic->last_post_time || ($this->last_post_time == $topic->last_post_time && $this->last_post_id <= $topic->last_post_id))
        ) {
            // If topic has new post or last topic changed, we need to update cache
            $this->last_topic_id  = $topic->id;
            $this->last_post_id   = $topic->last_post_id;
            $this->last_post_time = $topic->last_post_time;
            $update               = true;
        } elseif ($this->last_topic_id == $topic->id) {
            // If last topic/post got moved or deleted, we need to find last post
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select('*')
                ->from($db->quoteName('#__kunena_topics'))
                ->where($db->quoteName('category_id') . ' = ' . $db->quote($this->id))
                ->andWhere($db->quoteName('hold') . ' = 0')
                ->andWhere($db->quoteName('moved_id') . ' = 0')
                // The newest post by its time, as above and in the recount: the id of a post is not its order in time (a scheduled
                // reply keeps its id and gets the time when it is published).
                ->order([$db->quoteName('last_post_time') . ' DESC', $db->quoteName('last_post_id') . ' DESC']);
            $query->setLimit(1);
            $db->setQuery($query);

            try {
                $lastTopic = $db->loadObject();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            if ($lastTopic) {
                $this->last_topic_id  = $lastTopic->id;
                $this->last_post_id   = $lastTopic->last_post_id;
                $this->last_post_time = $lastTopic->last_post_time;
                $update               = true;
            } else {
                $this->numTopics      = 0;
                $this->numPosts       = 0;
                $this->last_topic_id  = 0;
                $this->last_post_id   = 0;
                $this->last_post_time = 0;
                $update               = true;
            }
        }

        if (!$update) {
            return true;
        }

        // The counts only: the order of the categories stays. The flag is set back after the save (it stayed set, and the next save
        // of the object, after a move to another place, did not order the categories again).
        $this->reorderOnSave = false;

        try {
            return $this->save();
        } finally {
            $this->reorderOnSave = true;
        }
    }

    /**
     * The alias with the id of the category in front of it (12-general); the alias made of the id only when the name gives none.
     *
     * @param   string  $alias  The alias, made from the name.
     *
     * @since   Kunena 8.0
     */
    protected function withId(string $alias): string
    {
        $prefix = $this->id . '-';

        if ($alias === '' || $alias === (string) $this->id) {
            return (string) $this->id;
        }

        return str_starts_with($alias, $prefix) ? $alias : $prefix . $alias;
    }
}
