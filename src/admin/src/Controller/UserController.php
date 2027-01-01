<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Controller;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Session\Session;
use Joomla\Input\Input;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaAvatarFiles;
use Kunena\Forum\Libraries\Tools\KunenaUserCleanup;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena User Controller
 *
 * @since   Kunena 3.0
 */
class UserController extends FormController
{
    /**
     * @var     null|string
     * @since   Kunena 6.0
     */
    protected mixed $baseurl = null;

    /**
     * @param   array                         $config   An optional associative array of configuration settings.
     * @param   MVCFactoryInterface|null      $factory  The factory.
     * @param   CMSApplicationInterface|null  $app      The CMSApplication for the dispatcher
     * @param   Input|null                    $input    Input
     *
     * @throws Exception
     * @since   Kunena 2.0
     *
     * @see     BaseController
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null, $app = null, $input = null)
    {
        parent::__construct($config, $factory, $app, $input);

        $this->baseurl = 'administrator/index.php?option=com_kunena&view=users';
    }

    /**
     * Method to save the form data.
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function save($key = null, $urlVar = null): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->saveInternal('save');

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Internal method to save a user
     *
     * @param   string  $type  type
     *
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function saveInternal(string $type): void
    {
        $newView      = $this->app->getInput()->getString('newView');
        $newRank      = $this->app->getInput()->getString('newRank');
        // As on the site: raw (the filter of a string cut the text at a "<"), and a line break of the browser is one character, as
        // the field counts it. Without the field (null) the signature stays.
        $signature    = $this->app->getInput()->post->get('signature', null, 'raw');
        $signature    = $signature === null ? null : str_replace("\r\n", "\n", (string) $signature);
        $deleteSig    = $this->app->getInput()->getInt('deleteSig');
        $moderator    = $this->app->getInput()->getInt('moderator');
        $uid          = $this->app->getInput()->getInt('uid');
        $deleteAvatar = $this->app->getInput()->getInt('deleteAvatar');
        $newOrder     = $this->app->getInput()->getInt('newOrder');
        $modCatids    = $moderator ? $this->app->getInput()->get('catid', [], 'array') : [];
        $modCatids    = ArrayHelper::toInteger($modCatids);
        KunenaFactory::loadLanguage('com_kunena.controllers', 'admin');

        if ($uid) {
            $user = KunenaFactory::getUser($uid);

            // Prepare variables
            // The maximum length of the option, as on the site (the field stops typing, a request can send more).
            $maxSig = (int) KunenaFactory::getConfig()->maxSig;

            if ($maxSig > 0 && mb_strlen((string) $signature) > $maxSig) {
                $signature = mb_substr((string) $signature, 0, $maxSig);
            }

            if ($deleteSig === 1) {
                $user->signature = '';
            } else {
                $user->signature = $signature;
            }

            // The texts as they are typed (escaped where they are shown): the filter of a string took a "<" for a tag.
            $user->personalText = (string) $this->app->getInput()->post->get('personalText', '', 'raw');
            $birthdate          = $this->app->getInput()->getString('birthdate');

            // The field writes the date in the format of the date picker (dd/mm/yyyy was an error of the date parser): a text which
            // is no date is no birthdate.
            $birthdate = $birthdate ? (KunenaDate::fromPicker($birthdate) ?? '1000-01-01') : '1000-01-01';

            // A day after today is no birthdate (the profile showed an age for it).
            if ($birthdate > Factory::getDate()->format('Y-m-d')) {
                $birthdate = '1000-01-01';
            }

            $user->birthdate             = $birthdate;
            $user->location              = trim((string) $this->app->getInput()->post->get('location', '', 'raw'));
            $user->gender                = $this->app->getInput()->getInt('gender', '');
            $user->websitename           = (string) $this->app->getInput()->post->get('websitename', '', 'raw');
            // The address has 50 characters in the database, as on the site: a longer one is not saved and the admin is told (the
            // save cleared the address of the user and said it was saved).
            $websiteurl = trim((string) $this->app->getInput()->getString('websiteurl'));

            if (mb_strlen($websiteurl) > 50) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_PROFILE_WEBSITE_TOO_LONG', 50), 'warning');
            } else {
                $user->websiteurl = $websiteurl;
            }
            $user->hideEmail             = $this->app->getInput()->getInt('hidemail');
            $user->showOnline            = $this->app->getInput()->getInt('showonline');
            // One of the choices of the form. Without the field, or with another number, the choice of the user stays (a
            // birthdate which he hides stays hidden).
            $displayAgeBirthdate         = $this->app->getInput()->getInt('displayagebirthdate', -1);
            $user->displayAgeBirthdate   = \in_array($displayAgeBirthdate, [0, 1, 2, 3], true) ? $displayAgeBirthdate : ($user->displayAgeBirthdate ?? 1);
            $user->canSubscribe          = $this->app->getInput()->getInt('cansubscribe');
            $user->userListtime          = $this->app->getInput()->getInt('userlisttime');
            $user->view                  = $newView;
            // One of the choices of the profile (0 the order of the forum, 1 the last post first, 2 the first post first).
            $user->ordering              = \in_array($newOrder, [0, 1, 2], true) ? $newOrder : 0;
            $user->rank                  = $newRank;

            if ($deleteAvatar === 1) {
                // The file of his upload too, as on the site (never a picture of the gallery, never a file outside the folder of
                // the avatars): it stayed in the media folder, at its address. And its resized copies.
                KunenaAvatarFiles::deleteUpload($user->avatar, (int) $user->userid);

                $user->avatar = '';
            }

            if (!$user->save()) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_PROFILE_SAVED_FAILED'), 'error');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_PROFILE_SAVED_SUCCESSFULLY'), 'success');
            }

            // The same rights for Save and Apply: Apply had a copy of the old loop, which took the rights in the sections away (the
            // list of the page has no sections).
            $this->setModerate($user, $modCatids);

            // "Moderator: No" is nowhere: a right in a section stayed, which the page does not show.
            if (!$moderator) {
                $this->takeSections($user);
            }

            if ($type !== 'save') {
                $this->setRedirect(KunenaRoute::_("administrator/index.php?option=com_kunena&view=user&layout=edit&userid={$uid}", false));
            }
        } else {
            // No user: back to the list with the reason (Apply gave an empty page, Save the list without a word).
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));
        }
    }

    /**
     * Set moderator rights on the user given
     *
     * @param   KunenaUser  $user       KunenaUser object
     * @param   array       $modCatids  modCatids
     *
     * @throws Exception
     * @since   Kunena 5.1
     */
    protected function setModerate(KunenaUser $user, array $modCatids): bool
    {
        // Update moderator rights
        $categories = KunenaCategoryHelper::getCategories(false, false, 'admin');

        // Not the sections: the list of the page has none (they cannot be chosen), so a right in a section was taken away.
        foreach ($categories as $category) {
            if ($category->isSection()) {
                continue;
            }

            $category->setModerator($user, \in_array($category->id, $modCatids));
        }

        // Global moderator is a special case
        if (KunenaUserHelper::getMyself()->isAdmin()) {
            KunenaAccess::getInstance()->setModerator(0, $user, \in_array(0, $modCatids));
        }

        return true;
    }

    /**
     * Take the rights of a moderator in the sections.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function takeSections(KunenaUser $user): void
    {
        foreach (KunenaCategoryHelper::getCategories(false, false, 'admin') as $category) {
            if ($category->isSection()) {
                $category->setModerator($user, false);
            }
        }
    }

    /**
     * Apply
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function applychanges(): void
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            // Back to the form (as save() goes back to the list): without a redirect the page was empty (no form, no toolbar).
            $this->setRedirect(KunenaRoute::_('administrator/index.php?option=com_kunena&view=user&layout=edit&userid=' . $this->app->getInput()->getInt('uid'), false));

            return;
        }

        $this->saveInternal('apply');
    }

    /**
     * Remove the category subscriptions checked on the edit page of the user
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function removecategorysubscriptions(): void
    {
        $this->removeSubscriptions('#__kunena_user_categories', 'category_id', 'catsubs', 'COM_KUNENA_USER_SELECTED_CAT_SUBSCRIPTIONS_REMOVED');
    }

    /**
     * Remove the topic subscriptions checked on the edit page of the user
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function removetopicsubscriptions(): void
    {
        $this->removeSubscriptions('#__kunena_user_topics', 'topic_id', 'topicsubs', 'COM_KUNENA_USER_SELECTED_TOPIC_SUBSCRIPTIONS_REMOVED');
    }

    /**
     * End the checked subscriptions of the user: only the rows of this user which are subscribed and have one of the checked
     * ids change, the other fields of the form are not saved.
     *
     * @param   string  $table   The table of the subscriptions
     * @param   string  $column  The column of the subscribed category or topic
     * @param   string  $field   The form field with the checked ids
     * @param   string  $done    The language key of the success message
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function removeSubscriptions(string $table, string $column, string $field, string $done): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        KunenaFactory::loadLanguage('com_kunena.controllers', 'admin');

        $uid = $this->app->getInput()->getInt('uid');

        if ($uid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $ids = ArrayHelper::toInteger($this->app->getInput()->get($field, [], 'array'));
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));

        $this->setRedirect(KunenaRoute::_("administrator/index.php?option=com_kunena&view=user&layout=edit&userid={$uid}", false));

        $changed = 0;

        if ($ids !== []) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->update($db->quoteName($table))
                ->set($db->quoteName('subscribed') . ' = 0')
                ->where($db->quoteName('user_id') . ' = ' . $uid)
                ->where($db->quoteName('subscribed') . ' > 0')
                ->whereIn($db->quoteName($column), $ids);
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                return;
            }

            $changed = $db->getAffectedRows();
        }

        if ($changed > 0) {
            $this->app->enqueueMessage(Text::_($done), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_NO_SUBSCRIPTIONS_SELECTED'), 'warning');
        }
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function moveMessages(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $catid = $this->app->getInput()->getInt('catid');
        // The users whom the page named. Those of the session are of the page which was opened last, in any tab: the messages of its users were
        // moved instead. (An overridden page does not send them.)
        $uids = $this->app->getInput()->post->get('cid', null, 'array') ?? (array) $this->app->getUserState('kunena.usermove.userids');
        $uids = array_filter(ArrayHelper::toInteger($uids), static fn (int $id): bool => $id > 0);

        $error = false;

        if ($uids !== []) {
            $target = KunenaCategoryHelper::get($catid);

            foreach ($uids as $id) {
                // All the messages of the user, the ones which wait for approval too (they stayed in the old category, and a topic of
                // the user was split instead of moved, because they were left in it).
                $messages = KunenaUserCleanup::messages((int) $id, ['recent', 'unapproved']);

                // The messages of the user which may be moved, grouped by topic.
                $topics        = [];
                $topicMessages = [];

                foreach ($messages as $message) {
                    try {
                        $message->tryAuthorise('move');
                    } catch (Exception $e) {
                        $this->app->enqueueMessage($e->getMessage(), 'error');
                        $error = true;

                        // Do not move a message the user is not allowed to move.
                        continue;
                    }

                    $topics[$message->thread]          = $message->getTopic();
                    $topicMessages[$message->thread][] = $message->id;
                }

                foreach ($topicMessages as $thread => $messageIds) {
                    $topic = $topics[$thread];

                    if ($topic->category_id == $target->id) {
                        continue;
                    }

                    // Only the messages of the user move: they split off into a new topic, or the whole topic moves when it has no other messages.
                    try {
                        $topic->move($target, $messageIds, false, '', false);
                    } catch (Exception $e) {
                        $this->app->enqueueMessage($e->getMessage(), 'error');
                        $error = true;
                    }
                }
            }
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$error) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_USERMES_MOVED_DONE'), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }
}
