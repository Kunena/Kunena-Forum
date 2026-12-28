<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    User
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\User;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\QueryInterface;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Forum\Libraries\Tables\KunenaUserBans;
use stdClass;

/**
 * Class \Kunena\Forum\Libraries\User\Ban
 *
 * @property int    $id
 * @property int    $userid
 * @property string $ip
 * @property int    $blocked
 * @property string $expiration
 * @property int    $created_by
 * @property string $created_time
 * @property string $reason_private
 * @property string $reason_public
 * @property int    $modified_by
 * @property string $modified_time
 * @property array  $comments
 * @property array  $params
 * @since   Kunena 6.0
 */
class KunenaBan
{
    /**
     * @var int
     * @since   Kunena 6.0
     */
    public int $id = 0;

    /**
     * @var int
     * @since   Kunena 6.0
     */
    public int $userid = 0;

    /**
     * @var string
     * @since   Kunena 6.0
     */
    public string $ip = '';

    /**
     * @var int
     * @since   Kunena 6.0
     */
    public int $blocked = 0;

    /**
     * @var string
     * @since   Kunena 6.0
     */
    public string $expiration = '';

    /**
     * @var int
     * @since   Kunena 6.0
     */
    public int $created_by = 0;

    /**
     * @var string
     * @since   Kunena 6.0
     */
    public string $created_time = '';

    /**
     * @var string
     * @since   Kunena 6.0
     */
    public string $reason_private = '';

    /**
     * @var string
     * @since   Kunena 6.0
     */
    public string $reason_public = '';

    /**
     * @var int
     * @since   Kunena 6.0
     */
    public int $modified_by = 0;

    /**
     * @var string
     * @since   Kunena 6.0
     */
    public string $modified_time = '';

    /**
     * @var array
     * @since   Kunena 6.0
     */
    public array $comments = [];

    /**
     * @var array
     * @since   Kunena 6.0
     */
    public array $params = [];

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const int ANY = 0;

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const int ACTIVE = 1;

    /**
     * @var     array|KunenaBan[]
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $_instancesByUserid = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $_instancesByIP = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $_useridcache = [];

    /**
     * The bans in force of IP addresses without a user, by address, null when they are not read.
     *
     * @var     KunenaBan[]|null
     * @since   Kunena 8.0
     */
    private static ?array $ipBans = null;

    /**
     * @var     Date|null
     * @since   Kunena 6.0
     */
    protected static mixed $_now = null;

    /**
     * @var     User|null
     * @since   Kunena 6.0
     */
    protected static mixed $_my = null;

    /**
     * @var     DatabaseDriver|null
     * @since   Kunena 6.0
     */
    protected mixed $_db = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $_exists = false;

    /**
     * Constructor
     *
     * @access  protected
     *
     * @param   int|null  $identifier  identifier
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($identifier = null)
    {
        if (self::$_now === null) {
            self::$_now = new Date();
        }

        if (self::$_my === null) {
            self::$_my = Factory::getApplication()->getIdentity();
        }

        // Always load the data -- if item does not exist: fill empty data
        $this->load($identifier);
        $this->_db = Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * @param   string  $comment  comment
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function addComment(string $comment): void
    {
        if (!empty($comment)) {
            $c                = new stdClass();
            $c->userid        = self::$_my->id;
            $c->time          = self::$_now->toSql();
            $c->comment       = $comment;
            $this->comments[] = $c;
        }
    }

    /**
     * Do the ban for the specified user from site or forum
     *
     * @param   int|null     $userid          userid
     * @param   string|null  $ip              The address IP of the user
     * @param   int          $banlevel        Set if the user from forum or from site, from forum is set to 0 and from site is set to 1
     * @param   mixed        $expiration      The expiration date of the ban, if no date is specified the ban is set for lifetime
     * @param   string       $reason_private  The private reason
     * @param   string       $reason_public   The public reason
     * @param   string       $comment         Set a comment for others moderators
     *
     * @return void
     * @since Kunena 1.6
     */
    public function ban($userid = null, $ip = null, $banlevel = 0, $expiration = null, $reason_private = '', $reason_public = '', $comment = ''): void
    {
        $this->userid  = \intval($userid) > 0 ? (int) $userid : null;
        // VARCHAR(128): an address is shorter, a longer text was an error of the database.
        $this->ip      = $ip ? mb_substr(trim((string) $ip), 0, 128) : '';
        $this->blocked = (int) $banlevel;
        $this->setExpiration($expiration);
        $this->reason_private = (string) $reason_private;
        $this->reason_public  = (string) $reason_public;

        if (!empty($comment)) {
            $this->addComment($comment);
        }
    }

    /**
     * @param   mixed  $data  data
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function bind($data): void
    {
        foreach ((array) $data as $property => $value) {
            if (!\is_null($value) && !\in_array($property, ['comments', 'params'])) {
                $this->$property = $value;
            }
        }

        // Both are arrays: a JSON object ("{}", or parameters with keys) decoded as an object was a TypeError, and the ban
        // could not be loaded at all.
        $comments       = !empty($data['comments']) ? json_decode((string) $data['comments']) : [];
        $params         = !empty($data['params']) ? json_decode((string) $data['params'], true) : [];
        $this->comments = \is_array($comments) ? $comments : [];
        $this->params   = \is_array($params) ? $params : [];
    }

    /**
     * @param   int  $userid  userid
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    private static function cacheUserid($userid): void
    {
        if ($userid > 0) {
            self::$_useridcache[$userid] = $userid;
        }
    }

    /**
     * Whether the user of the request may ban this user.
     *
     * @param   bool  $byRule  The ban follows from a rule (the warnings, which the moderators of the category may give), not from the
     *                         right of the user to ban: the user need not be a global moderator. The checks of the banned user stay.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function canBan(bool $byRule = false): bool
    {
        $userid = $this->userid;
        $me     = KunenaUserHelper::getMyself();
        $user   = KunenaUserHelper::get($userid);

        if (!$byRule && !$me->isModerator()) {
            throw new KunenaException(Text::_('COM_KUNENA_MODERATION_ERROR_NOT_MODERATOR'));
        }

        if (!$user->exists()) {
            throw new KunenaException(Text::sprintf('COM_KUNENA_LIB_USER_BAN_ERROR_NOT_USER', $userid));
        }

        if ($userid == $me->userid) {
            throw new KunenaException(Text::_('COM_KUNENA_LIB_USER_BAN_ERROR_YOURSELF'));
        }

        if ($user->isAdmin()) {
            throw new KunenaException(Text::sprintf('COM_KUNENA_LIB_USER_BAN_ERROR_ADMIN', $user->getName()));
        }

        // A moderator or administrator of any category, not only a global one: a moderator of one category banned (with warnings
        // which reach the limit) the moderators of the others.
        if ($user->isModeratorAnywhere() && !$me->isAdmin()) {
            throw new KunenaException(Text::sprintf('COM_KUNENA_LIB_USER_BAN_ERROR_MODERATOR', $user->getName()));
        }

        return true;
    }

    /**
     * The ban in force of an IP address without a user (a ban of a user is not one of the others who share his address), or null.
     *
     * @param   string  $ip  The address of the visitor.
     *
     * @return  KunenaBan|null
     *
     * @since   Kunena 8.0
     */
    public static function getBanOfIp(string $ip): ?KunenaBan
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) !== false ? (string) inet_pton($ip) : '';

        if ($packed === '') {
            return null;
        }

        // Asked for every category of a page: the list of the banned addresses is read once.
        if (self::$ipBans === null) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__kunena_users_banned'))
                ->where($db->quoteName('ip') . ' <> ' . $db->quote(''))
                ->where('(' . $db->quoteName('userid') . ' IS NULL OR ' . $db->quoteName('userid') . ' = 0)')
                ->order($db->quoteName('id') . ' ASC');

            self::$ipBans = [];

            foreach ($db->setQuery($query)->loadAssocList() as $row) {
                $address = trim((string) $row['ip']);

                if (filter_var($address, FILTER_VALIDATE_IP) === false) {
                    continue;
                }

                // Without a user the property of the class, a number, is 0.
                $ban = new self();
                $ban->bind(['userid' => 0] + $row);
                $ban->_exists = true;

                if ($ban->isEnabled()) {
                    // An IPv6 address has more than one way to write it.
                    self::$ipBans[(string) inet_pton($address)] = $ban;
                }
            }
        }

        return self::$ipBans[$packed] ?? null;
    }

    /**
     * Method to delete the \Kunena\Forum\Libraries\User\Ban object from the database
     *
     * @access  public
     *
     * @return  boolean  True on success
     *
     * @since   Kunena 1.6
     */
    public function delete(): bool
    {
        // Create the user table object
        $table = $this->getTable();

        try {
            $result = $table->delete($this->id);
        } catch (Exception $e) {
            throw new KunenaException($e->getMessage());
        }

        return $result;
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function exists(): bool
    {
        return $this->_exists;
    }

    /**
     * The number of the active bans of getBannedUsers().
     *
     * @return  integer
     *
     * @since   Kunena 8.0
     */
    public static function countBannedUsers(): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        try {
            return (int) $db->setQuery(self::bannedUsersQuery()->clear('order')->clear('select')->select('COUNT(*)'))->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return 0;
        }
    }

    /**
     * The active bans of the users who exist, the newest first.
     *
     * @return  QueryInterface
     *
     * @since   Kunena 8.0
     */
    private static function bannedUsersQuery(): QueryInterface
    {
        $db  = Factory::getContainer()->get('DatabaseDriver');
        $now = new Date();

        return $db->createQuery()
            ->select('b.*')
            ->from($db->quoteName('#__kunena_users_banned', 'b'))
            ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('b.userid'))
            ->where($db->quoteName('b.expiration') . ' = ' . $db->quote('9999-12-31 23:59:59'))
            ->orWhere($db->quoteName('b.expiration') . ' > ' . $db->quote($now->toSql()))
            ->order($db->quoteName('b.created_time') . ' DESC, ' . $db->quoteName('b.id') . ' DESC');
    }

    /**
     * @param   int  $start  start
     * @param   int  $limit  limit
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getBannedUsers($start = 0, $limit = 50): array
    {
        $c     = __CLASS__;
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = self::bannedUsersQuery();
        $query->setLimit($limit, $start);
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $list = [];

        foreach ($results as $ban) {
            $instance = new $c();
            $instance->bind($ban);
            $instance->_exists = true;
            self::storeInstance($instance);
            $list[$instance->userid] = $instance;
        }

        return $list;
    }

    /**
     * Return ban creation date.
     *
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getCreationDate(): KunenaDate
    {
        return KunenaDate::getInstance($this->created_time);
    }

    /**
     * @return  KunenaUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCreator(): KunenaUser
    {
        return KunenaUserHelper::get((int) $this->created_by);
    }

    /**
     * Return ban expiration date.
     *
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getExpirationDate(): KunenaDate
    {
        return KunenaDate::getInstance($this->expiration);
    }

    /**
     * Returns the global \Kunena\Forum\Libraries\User\Ban object, only creating it if it doesn't already exist.
     *
     * @access  public
     *
     * @param   int|null  $identifier  The ban object to be loaded
     *
     * @return KunenaBan|null The ban object.
     *
     * @since   Kunena 1.6
     */
    public static function getInstance($identifier = null): ?KunenaBan
    {
        $c = __CLASS__;

        if (\intval($identifier) < 1) {
            return new $c();
        }

        if (!isset(self::$_instances[$identifier])) {
            $instance = new $c($identifier);
            self::storeInstance($instance);
        }

        return isset(self::$_instances[$identifier]) ? self::$_instances[$identifier] : null;
    }

    /**
     * Returns the global \Kunena\Forum\Libraries\User\Ban object, only creating it if it doesn't already exist.
     *
     * @access  public
     *
     * @param   string|null  $identifier  The IP address of the ban to load.
     * @param   bool  $create      create
     *
     * @return KunenaBan|null The ban object.
     *
     * @since   Kunena 1.6
     */
    public static function getInstanceByIP($identifier = null, $create = false): ?KunenaBan
    {
        $c = __CLASS__;

        if (empty($identifier)) {
            return new $c();
        }

        if (!isset(self::$_instancesByIP[$identifier])) {
            $instance = new $c();
            $instance->loadByIP($identifier);
            self::storeInstance($instance);
        }

        return $create || !empty(self::$_instancesByIP[$identifier]->id) ? self::$_instancesByIP[$identifier] : null;
    }

    /**
     * Returns the global \Kunena\Forum\Libraries\User\Ban object, only creating it if it doesn't already exist.
     *
     * @access  public
     *
     * @param   int|null  $identifier  The ban object to be loaded
     * @param   bool      $create      create
     *
     * @return KunenaBan|null The ban object.
     *
     * @since   Kunena 1.6
     */
    public static function getInstanceByUserid($identifier = null, $create = false): ?KunenaBan
    {
        $c = __CLASS__;

        if (\intval($identifier) < 1) {
            return new $c();
        }

        if (!isset(self::$_instancesByUserid[$identifier])) {
            $instance = new $c();
            $instance->loadByUserid($identifier);
            self::storeInstance($instance);
        }

        return $create || !empty(self::$_instancesByUserid[$identifier]->id) ? self::$_instancesByUserid[$identifier] : null;
    }

    /**
     * Return ban modification date.
     *
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getModificationDate(): KunenaDate
    {
        return KunenaDate::getInstance($this->modified_time);
    }

    /**
     * @return  KunenaUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getModifier(): KunenaUser
    {
        return KunenaUserHelper::get((int) $this->modified_by);
    }

    /**
     * Method to get the ban table object
     *
     * This function uses a static variable to store the table name of the user table to
     * it instantiates. You can call this function statically to set the table name if
     * needed.
     *
     * @access    public
     *
     * @param   string  $type    The user table name to be used
     * @param   string  $prefix  The user table prefix to be used
     *
     * @return    object  The user table object
     *
     * @since     Kunena 1.6
     */
    public function getTable($type = 'Kunena\\Forum\\Libraries\\Tables\\', $prefix = 'KunenaUserBans'): object
    {
        static $tabletype = null;

        // Set a custom table type is defined
        if ($tabletype === null || $type != $tabletype['name'] || $prefix != $tabletype['prefix']) {
            $tabletype['name']   = $type;
            $tabletype['prefix'] = $prefix;
        }

        // Create the user table object
        $db          = Factory::getContainer()->get(DatabaseInterface::class);
        $tableObject = new KunenaUserBans($db);

        return $tableObject;
    }

    /**
     * @return  KunenaUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUser(): KunenaUser
    {
        return KunenaUserHelper::get((int) $this->userid);
    }

    /**
     * @param   int  $userid  userid
     *
     * @return  array
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function getUserHistory(int $userid): array
    {
        if (!$userid) {
            return [];
        }

        $c  = __CLASS__;
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_users_banned'))
            ->where($db->quoteName('userid') . ' = ' . $db->quote($userid))
            ->order($db->quoteName('id') . ' DESC');
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $list = [];

        foreach ($results as $ban) {
            $instance = new $c();
            $instance->bind($ban);
            $instance->_exists = true;
            self::storeInstance($instance);
            $list[] = $instance;
        }

        return $list;
    }

    /**
     * The active bans of several users in one query, as getInstanceByUserid() loads the ban of one user: the page of a topic asks for
     * the ban of the author of each message (the button "ban" of the moderators), one query for each author.
     *
     * @param   int[]  $userids  The users.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function loadByUserids(array $userids): void
    {
        $ids = [];

        foreach ($userids as $userid) {
            $userid = (int) $userid;

            if ($userid > 0 && !isset(self::$_instancesByUserid[$userid])) {
                $ids[$userid] = $userid;
            }
        }

        if (!$ids) {
            return;
        }

        // The active bans, as KunenaUserBans::loadByUserid() selects them: no end, or an end after now; the latest of a user.
        $db       = Factory::getContainer()->get('DatabaseDriver');
        $now      = new Date();
        $nullDate = $db->getNullDate() ? $db->quote($db->getNullDate()) : 'NULL';
        $query    = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__kunena_users_banned'))
            ->where($db->quoteName('userid') . ' IN (' . implode(',', $ids) . ')')
            ->where('(' . $db->quoteName('expiration') . ' = ' . $nullDate . ' OR ' . $db->quoteName('expiration') . ' > ' . $db->quote($now->toSql()) . ')')
            ->order($db->quoteName('id') . ' DESC');

        try {
            $results = (array) $db->setQuery($query)->loadAssocList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return;
        }

        $c = __CLASS__;

        foreach ($results as $ban) {
            if (!isset($ids[(int) $ban['userid']])) {
                continue;
            }

            unset($ids[(int) $ban['userid']]);
            $instance = new $c();
            $instance->bind($ban);
            $instance->_exists = true;
            self::storeInstance($instance);
        }

        // A user without a ban: an empty ban of the user, as getInstanceByUserid() keeps it, so the user is not looked up again.
        foreach ($ids as $userid) {
            $instance         = new $c();
            $instance->userid = $userid;
            self::storeInstance($instance);
        }
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function isEnabled(): bool
    {
        if ($this->isLifetime()) {
            return true;
        }

        // No end (a NULL column, which bind() leaves out): not active, as in the list of the bans. A string is never null.
        if ($this->expiration === '') {
            return false;
        }

        $expiration = new Date($this->expiration);

        if ($expiration->toUnix() > self::$_now->toUnix()) {
            return true;
        }

        return false;
    }

    /**
     * Did the ban itself block the account of Joomla? Not when the account was blocked already at that time (the note
     * "blockedByForum" of the ban is 0 then). A ban without the note is of before it was kept: it counts as a block of the forum.
     *
     * @param   mixed  $params  The parameters of the ban (an array, or the JSON text of the table).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function forumBlocked(mixed $params): bool
    {
        if (\is_string($params)) {
            $params = json_decode($params, true);
        }

        return !\is_array($params) || !isset($params['blockedByForum']) || (int) $params['blockedByForum'] === 1;
    }

    /**
     * Did a ban of the user which ended block the account, and is it not lifted yet (the task marks an ended ban with a change at or
     * after its end)?
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function isBlockedByEndedBan(): bool
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__kunena_users_banned'))
            ->where($db->quoteName('userid') . ' = ' . (int) $this->userid)
            ->where($db->quoteName('id') . ' <> ' . (int) $this->id)
            ->where($db->quoteName('blocked') . ' = 1')
            ->where($db->quoteName('expiration') . ' <= ' . $db->quote((new Date())->toSql()))
            ->where('(' . $db->quoteName('modified_time') . ' IS NULL OR ' . $db->quoteName('modified_time') . ' < ' . $db->quoteName('expiration') . ')');

        return array_any((array) $db->setQuery($query)->loadColumn(), static fn ($params) => self::forumBlocked($params));
    }

    /**
     * Was the ban, as it is stored now (before the save of the changes), a block which is in force? Then the forum blocked the
     * account of Joomla, and the end of the block unblocks it.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function wasBlocking(): bool
    {
        if (!$this->id) {
            return false;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['blocked', 'expiration']))
            ->from($db->quoteName('#__kunena_users_banned'))
            ->where($db->quoteName('id') . ' = ' . (int) $this->id);
        $db->setQuery($query);
        $stored = $db->loadObject();

        if (!$stored || (int) $stored->blocked !== 1) {
            return false;
        }

        $before             = clone $this;
        $before->expiration = $stored->expiration;

        return $before->isEnabled();
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function isLifetime(): bool
    {
        return $this->expiration == '9999-12-31 23:59:59';
    }

    /**
     * Method to load a \Kunena\Forum\Libraries\User\Ban object by ban id
     *
     * @access          public
     *
     * @param   int  $id  The ban id of the item to load
     *
     * @return    boolean True on success
     *
     * @throws Exception
     * @since           Kunena 1.6
     */
    public function load($id): bool
    {
        // Create the user table object
        $table = $this->getTable();

        // Load the KunenaTableUser object based on the user id
        $exists = false;

        try {
            // KunenaTable::load() gives true for an empty id (nothing to load), which is no ban.
            if (!empty($id)) {
                $exists = (bool) $table->load($id);
            }
        } catch (Exception $e) {
            KunenaError::displayDatabaseError($e);
        }

        $this->bind($table->getProperties());
        $this->_exists = $exists;

        return (bool) $exists;
    }

    /**
     * Method to load a \Kunena\Forum\Libraries\User\Ban object by user id
     *
     * @access  public
     *
     * @param   string  $ip    ip
     * @param   int     $mode  \Kunena\Forum\Libraries\User\Ban::ANY or \Kunena\Forum\Libraries\User\Ban::ACTIVE
     *
     * @return  boolean  True on success
     *
     * @since   Kunena 1.6
     */
    public function loadByIP(string $ip, $mode = self::ACTIVE): bool
    {
        // Create the user table object
        $table = $this->getTable();

        // Load the KunenaTableUser object based on the user id
        $exists = $table->loadByIP($ip, $mode);
        $this->bind($table->getProperties());
        $this->_exists = $exists;

        return $exists;
    }

    /**
     * Method to load a \Kunena\Forum\Libraries\User\Ban object by user id
     *
     * @access  public
     *
     * @param   int  $userid  The user id of the user to load
     * @param   int  $mode    \Kunena\Forum\Libraries\User\Ban::ANY or \Kunena\Forum\Libraries\User\Ban::ACTIVE
     *
     * @return  boolean            True on success
     *
     * @since   Kunena 1.6
     */
    public function loadByUserid(int $userid, $mode = self::ACTIVE): bool
    {
        // Create the user table object
        $table = $this->getTable();

        // Load the KunenaTableUser object based on the user id
        $exists = $table->loadByUserid($userid, $mode);
        $this->bind($table->getProperties());
        $this->_exists = $exists;

        return $exists;
    }

    /**
     * Method to save the \Kunena\Forum\Libraries\User\Ban object to the database
     *
     * @access  public
     *
     * @param   boolean  $updateOnly  Save the object only if not a new ban
     * @param   bool     $byRule      The ban follows from a rule (see canBan()).
     *
     * @return  boolean True on success
     *
     * @throws  Exception
     * @since   Kunena 1.6
     */
    public function save($updateOnly = false, bool $byRule = false): bool
    {
        if ($this->id || !$this->userid || $updateOnly) {
            return $this->store($updateOnly, $byRule);
        }

        // A double click on "Ban" (two requests which both read that the user is not banned) stored two bans: the end of one of them told
        // that the user is no longer banned, and the other one still held.
        return (bool) KunenaMessageLock::run(
            Factory::getContainer()->get('DatabaseDriver'),
            'ban.' . (int) $this->userid,
            function () use ($byRule): bool {
                if ($this->isEnabled() && $this->getTable()->loadByUserid((int) $this->userid)) {
                    KunenaFactory::loadLanguage('com_kunena', 'site');

                    throw new KunenaException(Text::_('COM_KUNENA_USER_BAN_ALREADY'));
                }

                return $this->store(false, $byRule);
            },
            false
        );
    }

    /**
     * Save the ban, see save().
     *
     * @param   boolean  $updateOnly  Save the object only if not a new ban
     * @param   bool     $byRule      The ban follows from a rule (see canBan()).
     *
     * @return  boolean True on success
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function store(bool $updateOnly, bool $byRule): bool
    {
        try {
            $this->canBan($byRule);
        } catch (Exception $e) {
            throw new KunenaException($e->getMessage());
        }

        if (!$this->id) {
            // If we have new ban, add creation date and user if they do not exist
            if (!$this->created_time) {
                $now                = new Date();
                $this->created_time = $now->toSql();
            }

            if (!$this->created_by) {
                $my               = Factory::getApplication()->getIdentity();
                $this->created_by = $my->id;
            }
        }

        // Create the user table object
        $table = $this->getTable();

        $data = [
            'id'             => $this->id,
            'userid'         => $this->userid,
            'ip'             => $this->ip,
            'blocked'        => $this->blocked,
            'expiration'     => $this->expiration ?: null,
            'created_by'     => $this->created_by,
            'created_time'   => $this->created_time,
            'reason_private' => $this->reason_private,
            'reason_public'  => $this->reason_public,
            'modified_by'    => $this->modified_by,
            'modified_time'  => $this->modified_time ?: null,
            'comments'       => json_encode($this->comments),
            'params'         => json_encode($this->params),
        ];

        $table->bind($data);

        // Check and store the object.
        try {
            $table->check();
        } catch (Exception $e) {
            throw new KunenaException($e->getMessage());
        }

        // Are we creating a new ban
        $isnew = !$this->_exists;

        // If we aren't allowed to create new ban, return
        if ($isnew && $updateOnly) {
            return true;
        }

        if (!$isnew) {
            $table->exists(true);
        }

        if ($this->userid) {
            $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($this->userid);

            // Change user block also in Joomla
            if (!$user) {
                throw new KunenaException("User {$this->userid} does not exist!");
            }

            if ($this->isEnabled()) {
                $app = Factory::getApplication();
                $app->logout((int) $this->userid);
            }

            // Only a block of the forum blocks the account of Joomla, and only the end of such a block unblocks it: a ban
            // leaves the account as it is (it unblocked an account which an administrator had blocked in Joomla).
            $blocks    = $this->isEnabled() && (int) $this->blocked === 1;
            $blockedBy = !$isnew && $this->wasBlocking();

            // Whether this ban blocked the account is kept with the ban: an account which was blocked already (by an
            // administrator, or a registration which waits for its activation) was unblocked when the block of the forum
            // ended, though the forum had never blocked it. A ban of before this was kept has no note: it unblocks as before.
            // Joomla tells a refused save of the account by false (the check of its table, a user plugin): the ban is then not
            // stored, else the forum said "User blocked" while the user could still log in (and the end of a block was done while
            // the account stayed blocked).
            if ($blocks && !$user->block) {
                $user->block = 1;

                if (!$user->save()) {
                    throw new KunenaException(Text::_('COM_KUNENA_LIB_USER_BAN_ERROR_BLOCK_ACCOUNT'));
                }

                $this->params['blockedByForum'] = 1;
            } elseif ($blocks && !isset($this->params['blockedByForum'])) {
                // Not by an administrator when a ban which ended blocked it, and the task has not lifted the block yet: the account stayed
                // blocked for good after the end of this ban.
                $this->params['blockedByForum'] = $this->isBlockedByEndedBan() ? 1 : 0;
            } elseif (!$blocks && $blockedBy && $user->block && self::forumBlocked($this->params)) {
                $user->block = 0;

                if (!$user->save()) {
                    throw new KunenaException(Text::_('COM_KUNENA_LIB_USER_BAN_ERROR_UNBLOCK_ACCOUNT'));
                }
            }

            $table->params = json_encode($this->params);

            // Change user state also in #__kunena_users
            $profile         = KunenaFactory::getUser($this->userid);
            $profile->banned = $this->expiration;
            $profile->save(true);
        }

        // Store the ban data in the database
        try {
            $result = $table->store();
        } catch (Exception $e) {
            throw new KunenaException($e->getMessage());
        }

        // Set the id for the \Kunena\Forum\Libraries\User\Ban object in case we created a new ban.
        if ($result && $isnew) {
            $this->load($table->id);
            self::storeInstance($this);
        }

        return $result;
    }

    /**
     * @param   mixed   $expiration  expiration
     * @param   string  $comment     comment
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function setExpiration($expiration, $comment = ''): void
    {
        // Cannot change expiration if ban is not enabled
        if (!$this->isEnabled() && $this->id) {
            return;
        }

        if (!$expiration || $expiration == '0000-00-00 00:00:00') {
            $this->expiration = '9999-12-31 23:59:59';
        } else {
            $date             = new Date($expiration);
            $this->expiration = $date->toUnix() > self::$_now->toUnix() ? $date->toSql() : self::$_now->toSql();
        }

        if ($this->_exists) {
            $this->modified_time = self::$_now->toSql();
            $this->modified_by   = self::$_my->id;
        }

        if (!empty($comment)) {
            $this->addComment($comment);
        }
    }

    /**
     * @param   string|null  $public   public
     * @param   string|null  $private  private
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function setReason($public = null, $private = null): void
    {
        $set = false;

        if ($public !== null && $public != $this->reason_public) {
            $this->reason_public = (string) $public;
            $set                 = true;
        }

        if ($private !== null && $private != $this->reason_private) {
            $this->reason_private = (string) $private;
            $set                  = true;
        }

        if ($this->_exists && $set) {
            $this->modified_time = self::$_now->toSql();
            $this->modified_by   = self::$_my->id;
        }
    }

    /**
     * @param   KunenaBan  $instance  instance
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    private static function storeInstance(KunenaBan $instance): void
    {
        // Fill userid cache
        self::cacheUserid($instance->userid);
        self::cacheUserid($instance->created_by);
        self::cacheUserid($instance->modified_by);

        foreach ($instance->comments as $comment) {
            self::cacheUserid($comment->userid);
        }

        if ($instance->id) {
            self::$_instances[$instance->id] = $instance;
        }

        if ($instance->userid && ($instance->isEnabled() || !$instance->id)) {
            self::$_instancesByUserid[$instance->userid] = $instance;
        }

        if ($instance->ip && ($instance->isEnabled() || !$instance->id)) {
            self::$_instancesByIP[$instance->ip] = $instance;
        }
    }

    /**
     * @param   string  $comment  comment
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function unBan($comment = ''): void
    {
        // Cannot change expiration if ban is not enabled
        if (!$this->isEnabled()) {
            return;
        }

        $this->expiration    = self::$_now->toSql();
        $this->modified_time = self::$_now->toSql();
        $this->modified_by   = self::$_my->id;

        if (!empty($comment)) {
            $this->addComment($comment);
        }
    }
}
