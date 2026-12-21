<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Message.Thankyou
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Message\Thankyou;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;

/**
 * Class \Kunena\Forum\Libraries\Forum\Message\MessageThankyou
 *
 * @property int    $targetuserid
 * @property string $time
 * @property int    $postid
 *
 * @property int $userid
 * @since   Kunena 6.0
 */
class KunenaMessageThankyou
{
    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected $id = 0;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $users = [];

    /**
     * @internal
     *
     * @param   int  $id  id
     *
     * @since   Kunena 6.0
     */
    public function __construct(int $id)
    {
        $this->id = (int) $id;
    }

    /**
     * @param   int     $userid  userid
     * @param   string  $time    time
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function addUser(int $userid, string $time): void
    {
        $this->users[$userid] = $time;
    }

    /**
     * Delete thank you from the database.
     *
     * @param   mixed  $user  user
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function delete($user): bool
    {
        $user = KunenaFactory::getUser($user);

        if (!$user->exists()) {
            throw new KunenaException(Text::_('COM_KUNENA_THANKYOU_LOGIN'));
        }

        if (!$this->exists($user->userid)) {
            throw new KunenaException(Text::_('COM_KUNENA_THANKYOU_NOT_PRESENT'));
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');

        // The user who got the thank you, as it was stored: the author of the message now can be another one (a post made
        // anonymous has no author, user 0), and his counter was lowered while the one of the thanked user stayed.
        $query = $db->createQuery()
            ->select($db->quoteName('targetuserid'))
            ->from($db->quoteName('#__kunena_thankyou'))
            ->where($db->quoteName('postid') . ' = ' . (int) $this->id)
            ->where($db->quoteName('userid') . ' = ' . (int) $user->userid);
        $target = (int) $db->setQuery($query)->loadResult();

        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_thankyou'))
            ->where($db->quoteName('postid') . ' = ' . $db->quote($this->id))
            ->andWhere($db->quoteName('userid') . ' = ' . $db->quote($user->userid));
        $db->setQuery($query);
        $db->execute();

        // Removed by another request in the meantime (a double click): not removed a second time, the caller logged it and took the
        // points of the activity integrations off again.
        if (!$db->getAffectedRows()) {
            throw new KunenaException(Text::_('COM_KUNENA_THANKYOU_NOT_PRESENT'));
        }

        if (!$target) {
            return true;
        }

        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_users'))
            ->set($db->quoteName('thankyou') . ' = thankyou-1')
            ->where($db->quoteName('userid') . ' = ' . $target)
            ->where($db->quoteName('thankyou') . ' > 0');
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return true;
    }

    /**
     * Check if the user has already said thank you.
     *
     * @param   int  $userid  userid
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function exists(int $userid): bool
    {
        return isset($this->users[(int) $userid]);
    }

    /**
     * @param   mixed  $identifier  identifier
     * @param   bool   $reload      reload
     *
     * @return  KunenaMessage
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getInstance($identifier = null, $reload = false): KunenaMessage
    {
        return KunenaMessageHelper::get($identifier, $reload);
    }

    /**
     * Get all users who have given thank you to this message.
     *
     * @return  array List of userid=>time.
     *
     * @since   Kunena 6.0
     */
    public function getList(): array
    {
        return $this->users;
    }

    /**
     * @param   KunenaMessage  $message  message
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function internalSavethankyou(KunenaMessage $message): bool
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_users'))
            ->set($db->quoteName('thankyou') . ' = thankyou+1')
            ->where($db->quoteName('userid') . ' = ' . $db->quote($message->userid));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return true;
    }

    /**
     * Save a thank you.
     *
     * @param   mixed  $user  user
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function save($user): bool
    {
        $user    = KunenaFactory::getUser($user);
        $message = KunenaMessageHelper::get($this->id);

        if (!$user->exists()) {
            throw new KunenaException(Text::_('COM_KUNENA_THANKYOU_LOGIN'));
        }

        if ($user->userid == $message->userid) {
            throw new KunenaException(Text::_('COM_KUNENA_THANKYOU_NOT_YOURSELF'));
        }

        if ($this->exists($user->userid)) {
            throw new KunenaException(Text::_('COM_KUNENA_THANKYOU_ALLREADY'));
        }

        if ($user->isBanned()) {
            throw new KunenaException(Text::_('COM_KUNENA_POST_ERROR_USER_BANNED_NOACCESS'));
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $time  = Factory::getDate();
        $query = $db->createQuery();
        $query->insert($db->quoteName('#__kunena_thankyou'))
        ->set($db->quoteName('postid') . ' = ' . $db->quote($this->id) . ', ' . $db->quoteName('userid') . ' = ' . $db->quote($user->userid) . ',' . $db->quoteName('targetuserid') . ' = ' . $db->quote($message->userid) . ',' . $db->quoteName('time') . ' = ' . $db->quote($time->toSql()));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            // The thank you of another request of the user was stored in the meantime (a double click): the key of the table refuses
            // the second one. It is not saved, which the caller passes over in silence; it was "Kunena internal error" and a fatal
            // error in the log.
            if (stripos($e->getMessage(), 'Duplicate') === false) {
                KunenaError::displayDatabaseError($e);
            }

            return false;
        }

        $this->internalSavethankyou($message);

        return true;
    }
}
