<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Topic.Poll
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Topic\Poll;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Tables\KunenaTable;
use Kunena\Forum\Libraries\Tables\TableKunenaPolls;
use Throwable;

/**
 * Class \Kunena\Forum\Libraries\Forum\Topic\TopicPoll
 *
 * @property int    $threadid
 * @property string $polltimetolive
 * @property int    $id
 * @property string $title
 * @since   Kunena 6.0
 */
class KunenaPoll
{
    public $id;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $_exists = false;

    /**
     * @var     DatabaseDriver|null
     * @since   Kunena 6.0
     */
    protected mixed $_db = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    protected mixed $_total = null;

    /**
     * @var     array|false
     * @since   Kunena 6.0
     */
    protected mixed $options = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $newOptions = false;

    /**
     * @var     int|false
     * @since   Kunena 6.0
     */
    protected mixed $usercount = false;

    /**
     * @var     array|false
     * @since   Kunena 6.0
     */
    protected mixed $users = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $myvotes = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $mytime = [];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $mylastvoteId = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $threadid = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $typeAlias = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $title = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $polltimetolive = null;

    /**
     * @param   int  $identifier  identifier
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($identifier = 0)
    {
        // Always load the topic -- if poll does not exist: fill empty data
        $this->_db = Factory::getContainer()->get('DatabaseDriver');
        $this->load($identifier);
    }

    /**
     * @param   array  $data   data
     * @param   array  $allow  allow
     *
     * @since   Kunena 6.0
     */
    public function bind(array $data, array $allow = []): void
    {
        if ($allow !== []) {
            $data = array_intersect_key($data, array_flip($allow));
        }

        foreach ($data as $property => $value) {
            $this->{$property} = $value;
        }
    }

    /**
     * The votes of the users for an option which the edit of the poll removed. A user whose only vote it was may vote again (his
     * row goes: he had voted, but for nothing which is counted); a user with more votes has one less, and no last vote any more.
     * The votes of a user for the options before his last one are not stored, so only his last vote can be taken back.
     *
     * @param   int  $option  The removed option.
     *
     * @since   Kunena 8.0
     */
    protected function dropVotesOf(int $option): void
    {
        $db     = $this->_db;
        $pollid = (int) $this->id;
        $voters = static fn () => $db->createQuery()
            ->where($db->quoteName('pollid') . ' = ' . $pollid)
            ->where($db->quoteName('lastvote') . ' = ' . $option);

        try {
            $db->setQuery($voters()->delete($db->quoteName('#__kunena_polls_users'))->where($db->quoteName('votes') . ' <= 1'))->execute();
            $db->setQuery(
                $voters()->update($db->quoteName('#__kunena_polls_users'))
                    ->set($db->quoteName('votes') . ' = ' . $db->quoteName('votes') . ' - 1')
                    ->set($db->quoteName('lastvote') . ' = 0'),
            )->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $this->myvotes = [];
        $this->mytime  = [];
    }

    /**
     * @param   int  $option  option
     * @param   int  $delta   delta
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function changeOptionVotes(int $option, int $delta): bool
    {
        // The number of an old option can be empty (NULL): the vote was stored, and not counted.
        if (!isset($this->options[$option])) {
            // Ignore non-existent options
            return true;
        }

        // Never below zero: a vote of before which was not counted can be changed.
        $this->options[$option]->votes = max(0, (int) $this->options[$option]->votes + $delta);

        // Change votes in the option
        $delta = \intval($delta);
        $query = $this->_db->createQuery();
        $query->update($this->_db->quoteName('#__kunena_polls_options'))
            ->set($this->_db->quoteName('votes') . ' = GREATEST(COALESCE(' . $this->_db->quoteName('votes') . ', 0) + ' . $delta . ', 0)')
            ->where($this->_db->quoteName('id') . ' = ' . $this->_db->quote($option));
        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_OPTION_SAVE_FAIL'), previous: $e);
        }

        return true;
    }

    /**
     * Method to delete the \Kunena\Forum\Libraries\Forum\Topic\TopicPoll object from the database.
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete(): bool
    {
        if (!$this->exists()) {
            return true;
        }

        $success = true;

        // Create the table object
        $table = $this->getTable();

        try {
            $table->delete($this->id);
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        $this->_exists = false;

        // Delete options
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_polls_options'))
            ->where($db->quoteName('pollid') . ' = ' . $db->quote($this->id));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
            $success = false;
        }

        // Delete votes
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_polls_users'))
            ->where($db->quoteName('pollid') . ' = ' . $db->quote($this->id));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
            $success = false;
        }

        // Remove poll from the topic. Only when the topic shows this poll: a poll left over from an old split names a topic which has another
        // one, and that topic lost its poll with all its votes.
        $topic = KunenaTopicHelper::get($this->threadid);

        if ($success && $topic->exists() && (int) $topic->poll_id === (int) $this->id) {
            $topic->poll_id = 0;

            try {
                $topic->save();
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }
        }

        return $success;
    }

    /**
     * @param   null|bool  $exists  exists
     *
     * @since   Kunena 6.0
     */
    public function exists($exists = null): bool
    {
        $return = $this->_exists;

        if ($exists !== null) {
            $this->_exists = $exists;
        }

        return $return;
    }

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Topic\Poll object.
     *
     * @param   mixed  $identifier  Poll to load - Can be only an integer.
     * @param   bool   $reset       reset
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance($identifier = null, $reset = false): self
    {
        return KunenaPollHelper::get($identifier, $reset);
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  integer
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getLastVoteId($user = null)
    {
        $user  = KunenaFactory::getUser($user);
        $query = $this->_db->createQuery();
        $query->select($this->_db->quoteName('lastvote'))
            ->from($this->_db->quoteName('#__kunena_polls_users'))
            ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->id))
            ->andWhere($this->_db->quoteName('userid') . ' = ' . $this->_db->quote($user->userid));
        $this->_db->setQuery($query);

        // An error of the database is no "not voted yet": the change of a vote was then counted for the old option too.
        $this->mylastvoteId = $this->_db->loadResult();

        return $this->mylastvoteId;
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  string|null  Date and time (UTC) of the last vote of the user.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getMyTime($user = null)
    {
        $user = KunenaFactory::getUser($user);

        // A user who never voted has the value null: it is loaded too, so check the key and not the value.
        if (!\array_key_exists($user->userid, $this->mytime)) {
            $query = $this->_db->createQuery();
            $query->select('MAX(lasttime)')
                ->from($this->_db->quoteName('#__kunena_polls_users'))
                ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->id))
                ->andWhere($this->_db->quoteName('userid') . ' = ' . $this->_db->quote($user->userid));
            $this->_db->setQuery($query);

            try {
                $this->mytime[$user->userid] = $this->_db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $this->mytime[$user->userid];
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  integer
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getMyVotes($user = null)
    {
        $user = KunenaFactory::getUser($user);

        // A user without votes has the value null: it is loaded too, so check the key and not the value.
        if (!\array_key_exists($user->userid, $this->myvotes)) {
            $query = $this->_db->createQuery();
            $query->select('SUM(' . $this->_db->quoteName('votes') . ')')
                ->from($this->_db->quoteName('#__kunena_polls_users'))
                ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->id))
                ->andWhere($this->_db->quoteName('userid') . ' = ' . $this->_db->quote($user->userid));
            $this->_db->setQuery($query);

            try {
                $this->myvotes[$user->userid] = $this->_db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $this->myvotes[$user->userid];
    }

    /**
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getOptions()
    {
        if ($this->options === false) {
            $query = $this->_db->createQuery();
            $query->select('*')
                ->from($this->_db->quoteName('#__kunena_polls_options'))
                ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->id))
                ->order($this->_db->quoteName('id'));
            $this->_db->setQuery($query);

            try {
                $this->options = (array) $this->_db->loadObjectList('id');
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $this->options;
    }

    /**
     * Method to get the polls table object.
     *
     * @param   string  $type    Polls table name to be used.
     * @param   string  $prefix  Polls table prefix to be used.
     *
     * @return  KunenaTable
     *
     * @since   Kunena 6.0
     */
    public function getTable($type = 'Kunena\\Forum\\Libraries\\Tables\\', $prefix = 'TableKunenaPolls')
    {
        static $tabletype = null;

        // Set a custom table type is defined
        if ($tabletype === null || $type != $tabletype ['name'] || $prefix != $tabletype ['prefix']) {
            $tabletype ['name']   = $type;
            $tabletype ['prefix'] = $prefix;
        }

        // Create the TableKunenaPolls table object
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return new TableKunenaPolls($db);
    }

    /**
     * Method to get the poll time to live.
     *
     * @since 3.0
     */
    public function getTimeToLive(): int
    {
        if (!empty($this->polltimetolive)) {
            return Factory::getDate($this->polltimetolive)->toUnix();
        }

        return 0;
    }

    /**
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function getTotal(): ?int
    {
        if (\is_null($this->_total)) {
            $this->_total = 0;
            $options      = $this->getOptions();

            foreach ($options as $option) {
                $this->_total += $option->votes;
            }
        }

        return $this->_total;
    }

    /**
     * @return  integer
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUserCount()
    {
        if ($this->usercount === false) {
            $query = $this->_db->createQuery();
            $query->select('COUNT(*)')
                ->from($this->_db->quoteName('#__kunena_polls_users'))
                ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->id))
                // Not who has no vote any more, because the option of his last vote was removed: his row stays for the number of changes which he used.
                ->where($this->_db->quoteName('lastvote') . ' > 0');
            $this->_db->setQuery($query);

            try {
                $this->usercount = (int) $this->_db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $this->usercount;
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
    public function getUsers($start = 0, $limit = 0)
    {
        if ($this->users === false) {
            $query = $this->_db->createQuery();
            $query->select('*')
                ->from($this->_db->quoteName('#__kunena_polls_users'))
                ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->id))
                ->where($this->_db->quoteName('lastvote') . ' > 0')
                ->order($this->_db->quoteName('lasttime') . ' DESC');
            $query->setLimit($limit, $start);
            $this->_db->setQuery($query);

            try {
                // Not in the votes of the users: getMyVotes() is the number of votes, not the row of the voter.
                $this->users = (array) $this->_db->loadObjectList('userid');
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $this->users;
    }

    /**
     * Method to load a \Kunena\Forum\Libraries\Forum\Topic\TopicPoll object by id.
     *
     * @param   int  $id  The poll id to be loaded.
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function load($id)
    {
        // Create the table object
        $table = $this->getTable();

        // Load the KunenaTable object based on id
        if (!$id || \is_array($id) || !($this->_exists = $table->load($id))) {
            return false;
        }

        // Assuming all is well at this point lets bind the data
        $this->bind($table->getProperties());

        return $this->_exists;
    }

    /**
     * Method to save the \Kunena\Forum\Libraries\Forum\Topic\TopicPoll object to the database.
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function save(): bool
    {
        // Are we creating a new poll
        $isnew = !$this->_exists;

        if ($isnew && empty($this->newOptions)) {
            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_SAVE_ERROR_NEW_AND_NO_OPTIONS'));
        }

        // Create the topics table object
        $table = $this->getTable();

        // The columns have 150 (title) and 100 (option) characters: a longer text was an error of a strict database and the poll
        // was not saved.
        $this->title = mb_substr(trim((string) $this->title), 0, 150);

        $properties = [
            'title'          => $this->title,
            'threadid'       => $this->threadid,
            'polltimetolive' => $this->polltimetolive,
        ];

        // The table object is new: without the number the update of an existing poll changed no row (a new title or end date
        // of the poll was lost while the options were saved).
        if (!$isnew) {
            $properties['id'] = (int) $this->id;
        }

        $table->bind($properties);
        $table->exists($this->_exists);

        // Store the topic data in the database
        try {
            $table->store();
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        // Set the id for the \Kunena\Forum\Libraries\Forum\Topic\Topic object in case we created a new topic.
        if ($isnew) {
            $this->load($table->id);
            $this->options = [];
        }

        if ($this->newOptions === false) {
            // Options have not changed: nothing left to do
            return true;
        }

        // Load old options for comparison
        $options = $this->getOptions();

        // Find deleted options
        foreach ($options as $key => $item) {
            if (!isset($this->newOptions[$key]) || $this->newOptions[$key] === '') {
                $query = $this->_db->createQuery();
                $query->delete($this->_db->quoteName('#__kunena_polls_options'))
                    ->where($this->_db->quoteName('id') . ' = ' . $this->_db->quote($key));
                $this->_db->setQuery($query);

                try {
                    $this->_db->execute();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                }

                $this->dropVotesOf((int) $key);
            }
        }

        // Create the new options in the order they were entered: the options are shown in the order of their id
        foreach ($this->getOptionsToCreate($this->newOptions, $options) as $value) {
            $query = $this->_db->createQuery();
            $query->insert($this->_db->quoteName('#__kunena_polls_options') . '(text, pollid, votes)')
                ->values($this->_db->quote($value) . ', ' . $this->_db->quote($this->id) . ' , 0');
            $this->_db->setQuery($query);

            try {
                $this->_db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        // Go though changed options
        foreach ($this->newOptions as $key => $value) {
            if ((string) $value === '') {
                // Ignore empty options
                continue;
            }

            // As texts: "1.0" and "1", or "08" and "8", are the same number, and the change of the option was not saved.
            if (isset($options[$key]) && (string) $options[$key]->text !== (string) $value) {
                // Option exists and has changed: update text
                $query = $this->_db->createQuery();
                $query->update($this->_db->quoteName('#__kunena_polls_options'))
                    ->set($this->_db->quoteName('text') . ' = ' . $this->_db->quote($value))
                    ->where($this->_db->quoteName('id') . ' = ' . $this->_db->quote($key));
                $this->_db->setQuery($query);

                try {
                    $this->_db->execute();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                }
            }
        }

        // Force reload on options
        $this->options = false;

        return true;
    }

    /**
     * The texts of the options to create, in the order they were entered: no sort of the keys, which put new10 before new2.
     *
     * @param   array  $newOptions  The submitted options, keyed by the id of an existing option or by a new key.
     * @param   array  $existing    The existing options of the poll, keyed by their id.
     *
     * @return  array  The non-empty texts whose key is not an existing option.
     *
     * @since   Kunena 8.0
     */
    protected function getOptionsToCreate(array $newOptions, array $existing): array
    {
        $create = [];

        foreach ($newOptions as $key => $value) {
            if ((string) $value !== '' && !isset($existing[$key])) {
                $create[] = $value;
            }
        }

        return $create;
    }

    /**
     * Save the vote on the poll option choose by the user, increase the number of votes of the user
     *
     * @param   int            $option   option
     * @param   KunenaTopic    $topic    topic
     * @param   bool           $change   change
     * @param   mixed          $user     user
     *
     * @throws Exception
     * @since   Kunena 7.0.6
     */
    public function saveVote(int $option, KunenaTopic $topic, $change = false, $user = null): bool
    {
        // The row of the voter and the number of the option together: a vote which was stopped in between was never counted, and the same
        // vote again is no change.
        $this->_db->transactionStart(true);

        try {
            $saved = $this->storeVote($option, $topic, $change, $user);
            $this->_db->transactionCommit(true);
        } catch (Throwable $e) {
            $this->_db->transactionRollback(true);
            // Read again: the numbers of the options in this object count the vote.
            $this->options = false;

            throw $e;
        }

        return $saved;
    }

    /**
     * Store the vote, see saveVote().
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function storeVote(int $option, KunenaTopic $topic, mixed $change, mixed $user): bool
    {
        if (!$this->exists()) {
            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_DOES_NOT_EXIST'));
        }

        $options = $this->getOptions();

        if (!isset($options[$option])) {
            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_OPTION_DOES_NOT_EXIST'));
        }

        $user = KunenaFactory::getUser($user);

        if (!$user->exists()) {
            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_USER_NOT_EXIST'));
        }

        if (!$topic->isAuthorised('poll.vote')) {
            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_NOT_AUTHORIZED'));
        }

        $lastVoteId = $this->getLastVoteId($user);
        $myvotes    = (int) $this->getMyVotes($user);
        $userid     = (int) $user->userid;

        // The same option again is no change: it took one of the votes of the user, and started the waiting time again.
        if ($change && $myvotes && (int) $lastVoteId === $option) {
            return true;
        }

        // Store the vote time in UTC like the other database dates (the user's own time zone would be stored otherwise).
        $now = Factory::getDate()->toSql();

        // The stored number of votes of the user changes below.
        unset($this->myvotes[$userid], $this->mytime[$userid]);

        // The row of the voter is written first, and the votes of the options change only when that row changed: two requests
        // at the same time found the same votes of the user, and each one counted its vote in the option.
        if (!$myvotes) {
            // First vote: the key of the table (pollid, userid) keeps one row of the user.
            /** @var list<int|string> $values */
            $values = [(int) $this->id, $userid, 1, $option, $this->_db->quote($now)];
            $query  = $this->_db->createQuery()
                ->insert($this->_db->quoteName('#__kunena_polls_users'))
                ->columns($this->_db->quoteName(['pollid', 'userid', 'votes', 'lastvote', 'lasttime']))
                ->values(implode(',', $values));
            $this->_db->setQuery($query);

            try {
                $this->_db->execute();
            } catch (ExecutionFailureException $e) {
                // The user voted in another request meanwhile.
                if (stripos($e->getMessage(), 'Duplicate') === false) {
                    KunenaError::displayDatabaseError($e);
                }

                throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_USER_INSERT_FAIL'), previous: $e);
            }

            $this->changeOptionVotes($option, 1);

            return true;
        }

        if ($change && isset($lastVoteId)) {
            // Change the vote: only when the last vote is still the one which was read. The number of votes counts the change too
            // (the limit "Maximum Number of Votes Per User"); the options still have one vote of the user, the last one.
            $query = $this->_db->createQuery()
                ->update($this->_db->quoteName('#__kunena_polls_users'))
                ->set($this->_db->quoteName('votes') . ' = ' . ($myvotes + 1))
                ->set($this->_db->quoteName('lastvote') . ' = ' . $option)
                ->set($this->_db->quoteName('lasttime') . ' = ' . $this->_db->quote($now))
                ->where($this->_db->quoteName('pollid') . ' = ' . (int) $this->id)
                ->where($this->_db->quoteName('userid') . ' = ' . $userid)
                ->where($this->_db->quoteName('lastvote') . ' = ' . (int) $lastVoteId);
        } else {
            // Additional vote without changing the previous one: only when the number of votes is still the one which was read.
            $query = $this->_db->createQuery()
                ->update($this->_db->quoteName('#__kunena_polls_users'))
                ->set($this->_db->quoteName('votes') . ' = ' . ($myvotes + 1))
                ->set($this->_db->quoteName('lastvote') . ' = ' . $option)
                ->set($this->_db->quoteName('lasttime') . ' = ' . $this->_db->quote($now))
                ->where($this->_db->quoteName('pollid') . ' = ' . (int) $this->id)
                ->where($this->_db->quoteName('userid') . ' = ' . $userid)
                ->where($this->_db->quoteName('votes') . ' = ' . $myvotes);
        }

        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_USER_UPDATE_FAIL'), previous: $e);
        }

        // Another request changed the votes of the user meanwhile.
        if ($this->_db->getAffectedRows() < 1) {
            throw new Exception(Text::_('COM_KUNENA_LIB_POLL_VOTE_ERROR_USER_UPDATE_FAIL'));
        }

        if ($change && isset($lastVoteId)) {
            $this->changeOptionVotes((int) $lastVoteId, -1);
        }

        $this->changeOptionVotes($option, 1);

        return true;
    }

    /**
     * Has a user used all his votes of a poll? Only when more than one vote is allowed ("Single Vote Only" is off): the votes of the
     * user, a changed vote included, reached "Maximum Number of Votes Per User" (no limit when it is not set).
     *
     * @param   integer  $votes    The votes of the user in the poll.
     * @param   boolean  $voteOne  "Single Vote Only".
     * @param   integer  $max      "Maximum Number of Votes Per User".
     *
     * @since   Kunena 8.0
     */
    public static function isOutOfVotes(int $votes, bool $voteOne, int $max): bool
    {
        return !$voteOne && $max > 0 && $votes >= $max;
    }

    /**
     * Filters and sets poll options.
     *
     * @param   array  $options  array(id=>name, id=>name)
     *
     * @since   Kunena 6.0
     */
    public function setOptions(array $options): void
    {
        $newOptions = [];

        foreach ($options as $key => $value) {
            // As it is typed, as the title (both are escaped where they are shown): the filter of HTML took a "<" for a tag, and the option
            // "<18" was saved as "18".
            $value = \is_scalar($value) ? mb_substr(trim((string) $value), 0, 100) : '';

            // Not empty(): the option "0" is a text too.
            if ($value !== '') {
                $newOptions[$key] = $value;
            }
        }

        // No more options than the configuration allows (the editor offers no more fields); a poll which has more already keeps
        // its number (the limit may have been lowered after it was made).
        $max = (int) KunenaFactory::getConfig()->pollNbOptions;

        if ($max > 0) {
            $newOptions = \array_slice($newOptions, 0, max($max, \count($this->getOptions())), true);
        }

        $this->newOptions = $newOptions;
    }
}
