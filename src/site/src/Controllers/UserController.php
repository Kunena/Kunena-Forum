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

namespace Kunena\Forum\Site\Controllers;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Rule\EmailRule;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Email\KunenaDigest;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Forum\Libraries\Event\KunenaAfterProfileUpdateEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\Karma\KunenaKarmaHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\Image\KunenaSvgSanitizer;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\Notification\KunenaPopupNotification;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaUserCleanup;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Forum\Libraries\User\KunenaAvatarGalleryName;
use Kunena\Forum\Libraries\User\KunenaAvatarPath;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserAccount;
use Kunena\Forum\Libraries\User\KunenaUserFollow;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Forum\Libraries\User\KunenaUserName;
use Kunena\Forum\Libraries\User\KunenaUserRankPolicy;
use Kunena\Forum\Libraries\User\KunenaUserSocials;
use Kunena\Forum\Libraries\User\KunenaUserWarnings;
use Kunena\Forum\Plugin\Kunena\Kunena\Helper\KunenaProfileKunena;
use RuntimeException;
use SimpleXMLElement;
use stdClass;
use Throwable;
use UnexpectedValueException;

/**
 * Kunena User Controller
 *
 * @property KunenaUser|null user user
 *
 * @since   Kunena 2.0
 */
class UserController extends KunenaController
{
    /**
     * The tasks which change the forum: refused in read-only mode (KunenaController::execute()).
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $readOnlyRefusedTasks = [
        'karmaup', 'karmadown', 'save', 'changerank', 'ban', 'warn', 'unwarn', 'status', 'statustext', 'upload', 'removeavatar',
        'delfile', 'ignore', 'follow', 'unfollow',
    ];

    public mixed $user = null;

    /**
     * The login form of the "registered users only" page posts the login task.
     *
     * @since   Kunena 8.0
     */
    protected array $regOnlyGuestTasks = ['login'];

    /**
     * @param   bool  $cachable   catchable
     * @param   bool  $urlparams  urlparams
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function display($cachable = false, $urlparams = false): BaseController
    {
        // Redirect profile to integrated component if profile integration is turned on
        $redirect = 1;
        $active   = $this->app->getMenu()->getActive();

        if (!empty($active)) {
            $params   = $active->getParams();
            $redirect = $params->get('integration', 1);
        }

        $layout = $this->app->getInput()->getCmd('layout', 'default');

        if ($redirect && $this->app->getInput()->getCmd('format', 'html') == 'html') {
            $profileIntegration = KunenaFactory::getProfile();

            if ($profileIntegration instanceof KunenaProfileKunena) {
                // Continue
            } elseif ($layout == 'default') {
                // The profile of the address in the component of the integration: it went to the profile of the visitor himself.
                $userid = $this->app->getInput()->getInt('userid');
                $url    = ($userid ? KunenaUserHelper::get($userid) : $this->me)->getUrl(false);
            } elseif ($layout == 'list') {
                $url = $profileIntegration->getUserListURL('', false);
            }

            if (!empty($url)) {
                $this->setRedirect($url);

                throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
            }
        }

        if ($layout == 'list') {
            if (!KunenaFactory::getConfig()->userlistAllowed && $this->app->getIdentity()->guest) {
                throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
            }
        }

        // Else the user does not exist.
        if (!$this->me) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_USER_UNKNOWN'), 404);
        }

        // The method says it returns the controller: without the return, PHP stopped with "Return value must be of type
        // BaseController, none returned" after the page was made.
        return parent::display();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function search()
    {
        $uri = new Uri('index.php?option=com_kunena&view=user&layout=list');

        $search     = $this->app->getInput()->getString('search', '');
        $limitstart = $this->app->getInput()->getInt('limitstart', 0);

        if ($search) {
            $uri->setVar('search', $search);
        }

        if ($limitstart) {
            $uri->setVar('limitstart', $limitstart);
        }

        $this->setRedirect(KunenaRoute::_($uri, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function change()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $layout = $this->app->getInput()->getString('topicLayout', 'default');
        $this->me->setTopicLayout($layout);
        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function karmaup()
    {
        $this->karma(1);
    }

    /**
     * @param   integer  $karmaDelta  karma delta
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function karma($karmaDelta): void
    {
        // Read only mode: karma is hidden like thank yous, but a request with a token still changed it.
        if ($this->config->readOnly) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_WARNING_READONLY'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Six hours, as the message says (it was 14400 seconds, four hours).
        $karma_delay = 21600;

        $userid = $this->app->getInput()->getInt('userid', 0);

        $target               = KunenaFactory::getUser($userid);
        $karma                = KunenaKarmaHelper::get(0);
        $karma->userid        = $this->me->userid;
        $karma->target_userid = $userid;

        // A banned user gives no karma (like he may not post).
        if (!$this->config->showKarma || !$this->me->exists() || $this->me->isBanned() || !$target->exists() || $karmaDelta == 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_ERROR_KARMA'), 'error');
            $this->setRedirectBack();

            return;
        }

        $self = $this->me->userid == $target->userid;

        if ($self && $karmaDelta > 0) {
            $karmaDelta = -10;
            $told       = 'COM_KUNENA_KARMA_SELF_INCREASE';
        } elseif ($self) {
            $told = 'COM_KUNENA_KARMA_SELF_DECREASE';
        } else {
            $told = $karmaDelta > 0 ? 'COM_KUNENA_KARMA_INCREASED' : 'COM_KUNENA_KARMA_DECREASED';
        }

        // The time of the last karma given by this user to the target, and the new karma, one request at a time: a double click gave it twice.
        try {
            $given = KunenaMessageLock::run(
                Factory::getContainer()->get(DatabaseInterface::class),
                'karma.' . (int) $this->me->userid . '.' . (int) $target->userid,
                function () use ($karma, $target, $karmaDelta, $karma_delay): bool {
                    $lastKarmaTime = $karma->getLastTimeKarma();

                    if (!$this->me->isModerator() && $lastKarmaTime && Factory::getDate()->toUnix() - $lastKarmaTime < $karma_delay) {
                        return false;
                    }

                    // The time first: without it there is no waiting time.
                    $karma->save();

                    return $target->addTo('karma', (int) $karmaDelta);
                },
            );
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$given) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_KARMA_WAIT'), 'warning');
            $this->setRedirectBack();

            return;
        }

        $this->app->enqueueMessage(Text::_($told), $self ? 'warning' : 'success');

        // Activity integration
        $activity = KunenaFactory::getActivityIntegration();
        $activity->onAfterKarma($target->userid, $this->me->userid, $karmaDelta);
        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function karmadown()
    {
        $this->karma(-1);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function save()
    {
        $errors = 0;
        $userid = $this->app->getInput()->getInt('userid');

        // A list in the request (userid[]=1) is no user.
        if (\is_array($userid)) {
            $userid = 0;
        }

        if (!Session::checkToken('post')) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ERROR_TOKEN'), 403);
        }

        // Check permission
        $moderator = KunenaUserHelper::getMyself()->isModerator();
        $my        = $this->app->getIdentity();

        if (!$moderator) {
            if ($userid != $my->id) {
                throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_PROFILE_NOT_MODERATOR_RIGHT'), 403);
            }
        }

        // Make sure that the user exists.
        if (!$this->me->exists()) {
            throw new KunenaExceptionAuthorise(Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN'), 403);
        }

        if (!$userid) {
            $this->user = $this->app->getIdentity();
        } else {
            $this->user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userid);
        }

        // The same rule as the form: a moderator does not change the profile of an administrator.
        KunenaUserHelper::get((int) $this->user->id)->tryAuthorise('edit');

        // The account of Joomla (the name, the e-mail address, the password) is changed by the user himself or an administrator;
        // a moderator changes the profile of the forum only.
        // The account of Joomla (name, e-mail address, password) of another user: for an administrator of the forum who may also
        // edit the users in Joomla (an administrator of the forum is not always one of the users, and the password of another
        // user is his account).
        $mayEditAccount = $this->user->id == $my->id || ($this->me->isAdmin() && $my->authorise('core.edit', 'com_users'));
        $success        = $mayEditAccount ? $this->saveUser() : true;

        if (!$success) {
            $errors++;
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_ACCOUNT_NOT_SAVED'), 'error');
        } elseif ($mayEditAccount && $this->app->getInput()->post->get('nickname', null, 'raw') !== null && $this->user->id) {
            // The nickname is a custom field of the Joomla users: it is saved with the account, by those who may change the account
            // (a moderator changed the nickname of a member with a request of his own: the form has it in the tab of the account,
            // which he does not see). The name of another member is no nickname (the posts would carry his name).
            $nickname = (string) $this->app->getInput()->post->get('nickname', '', 'raw');

            if (KunenaUserName::isTaken($nickname, (int) $this->user->id)) {
                $errors++;
                $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NICKNAME_TAKEN'), 'error');
            } elseif (!KunenaUserName::setDisplayName((int) $this->user->id, $nickname)) {
                // Not saved (the field of the nickname is gone, or the database refused it): the page said the profile was saved.
                $errors++;
                $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NICKNAME_NOT_SAVED'), 'error');
            }
        }

        // Save Kunena user.
        $this->saveProfile();
        $this->saveSettings();

        try {
            $success = $this->user->save();
        } catch (Exception $e) {
            $errors++;
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        PluginHelper::importPlugin('system');

        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
        $dispatcher->dispatch('OnKunenaAfterProfileUpdate', new KunenaAfterProfileUpdateEvent('OnKunenaAfterProfileUpdate', [$this->user, $success]));

        if ($errors) {
            // The form is shown again with what was typed, never with a password.
            if ($mayEditAccount) {
                $fields = [];

                foreach (['name', 'username', 'email', 'nickname'] as $field) {
                    $value = $this->app->getInput()->post->get($field, null, 'raw');

                    if (\is_string($value)) {
                        $fields[$field] = $value;
                    }
                }

                $this->app->setUserState('com_kunena.profile.refused', ['id' => (int) $this->user->id, 'fields' => $fields]);
            }

            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_PROFILE_SAVE_ERROR'), 500);
        }

        if ($this->user->userid == $this->me->userid) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_SAVED'), 'success');
            $edited_by_moderator = 0;
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_SAVED_BY_MODERATOR'), 'success');
            $edited_by_moderator = 1;
        }

        if ($this->config->logModeration) {
            $log = KunenaLog::LOG_USER_EDIT;

            KunenaLog::log(
                KunenaLog::TYPE_ACTION,
                $log,
                [
                    'edited_by_moderator' => $edited_by_moderator,
                ],
                null,
                null,
                $this->user,
            );
        }
    }

    /**
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function saveUser()
    {
        // We only allow users to edit few fields
        $allow = ['name', 'email', 'password', 'password2', 'params'];

        // The default of Joomla (no change of the username), as the form (UserEditUserDisplay).
        if (ComponentHelper::getParams('com_users')->get('change_login_name', 0)) {
            $allow[] = 'username';
        }

        // Clean request
        $post           = $this->app->getInput()->post->getArray();
        $post_password  = $this->app->getInput()->post->get('password', '', 'raw');
        $post_password2 = $this->app->getInput()->post->get('password2', '', 'raw');

        // No new password: both fields empty. A password in one field only is a mismatch, as two different ones (it was dropped, and
        // the page said that the profile was saved with the old password).
        if ($post_password === '' && $post_password2 === '') {
            unset($post['password'], $post['password2']);
        } else {
            // If we have parameters from com_users, use those instead.
            // Some of these may be empty for legacy reasons.
            $params = ComponentHelper::getParams('com_users');

            // Do a password safety check. As texts: "1000" and "1e3" are the same number, and the password was saved with a typing error.
            if ($post_password !== $post_password2) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_PASSWORD_MISMATCH'), 'error');

                return false;
            }

            if (\strlen($post_password) < $params->get('minimum_length')) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_PROFILE_PASSWORD_NOT_MINIMUM', $params->get('minimum_length')), 'error');

                return false;
            }

            $value = $post_password;

            if (!empty($params)) {
                $minimumLengthp    = $params->get('minimum_length');
                $minimumIntegersp  = $params->get('minimum_integers');
                $minimumSymbolsp   = $params->get('minimum_symbols');
                $minimumUppercasep = $params->get('minimum_uppercase');
                $minimumLowercasep = $params->get('minimum_lowercase');

                empty($minimumLengthp) ?: $minimumLength       = (int) $minimumLengthp;
                empty($minimumIntegersp) ?: $minimumIntegers   = (int) $minimumIntegersp;
                empty($minimumSymbolsp) ?: $minimumSymbols     = (int) $minimumSymbolsp;
                empty($minimumUppercasep) ?: $minimumUppercase = (int) $minimumUppercasep;
                empty($minimumLowercasep) ?: $minimumLowercase = (int) $minimumLowercasep;
            }

            // If the field is empty and not required, the field is valid.
            $valueLength = \strlen($value);

            // The messages are the ones of the password field of Joomla (joomla.ini): the keys of com_users which were used are
            // not in Joomla 6, and the user read the key instead of the rule.

            // Set a variable to check if any errors are made in password
            $validPassword = true;

            // We set a maximum length to prevent abuse since it is unfiltered.
            if ($valueLength > 4096) {
                $this->app->enqueueMessage(Text::_('JFIELD_PASSWORD_TOO_LONG'), 'error');

                $validPassword = false;
            }

            // We don't allow white space inside passwords
            $valueTrim = trim($value);

            if (\strlen($valueTrim) !== $valueLength) {
                $this->app->enqueueMessage(
                    Text::_('JFIELD_PASSWORD_SPACES_IN_PASSWORD'),
                    'error',
                );

                $validPassword = false;
            }

            // Minimum number of integers required
            if (!empty($minimumIntegers)) {
                $nInts = preg_match_all('/[0-9]/', $value);

                if ($nInts < $minimumIntegers) {
                    $this->app->enqueueMessage(
                        Text::plural('JFIELD_PASSWORD_NOT_ENOUGH_INTEGERS_N', $minimumIntegers),
                        'error',
                    );

                    $validPassword = false;
                }
            }

            // Minimum number of symbols required
            if (!empty($minimumSymbols)) {
                $nsymbols = preg_match_all('[\W]', $value);

                if ($nsymbols < $minimumSymbols) {
                    $this->app->enqueueMessage(
                        Text::plural('JFIELD_PASSWORD_NOT_ENOUGH_SYMBOLS_N', $minimumSymbols),
                        'error',
                    );

                    $validPassword = false;
                }
            }

            // Minimum number of upper case ASCII characters required
            if (!empty($minimumUppercase)) {
                $nUppercase = preg_match_all('/[A-Z]/', $value);

                if ($nUppercase < $minimumUppercase) {
                    $this->app->enqueueMessage(
                        Text::plural('JFIELD_PASSWORD_NOT_ENOUGH_UPPERCASE_LETTERS_N', $minimumUppercase),
                        'error',
                    );

                    $validPassword = false;
                }
            }

            // Minimum number of lower case ASCII characters required: the option of Joomla (as its password field checks it) was
            // left out.
            if (!empty($minimumLowercase)) {
                $nLowercase = preg_match_all('/[a-z]/', $value);

                if ($nLowercase < $minimumLowercase) {
                    $this->app->enqueueMessage(
                        Text::plural('JFIELD_PASSWORD_NOT_ENOUGH_LOWERCASE_LETTERS_N', $minimumLowercase),
                        'error',
                    );

                    $validPassword = false;
                }
            }

            // Minimum length option
            if (!empty($minimumLength)) {
                if (\strlen((string) $value) < $minimumLength) {
                    $this->app->enqueueMessage(
                        Text::plural('JFIELD_PASSWORD_TOO_SHORT_N', $minimumLength),
                        'error',
                    );

                    $validPassword = false;
                }
            }

            // If valid has violated any rules above return false.
            if (!$validPassword) {
                return false;
            }

            // The password which was checked, as it was typed: getArray() above filters each value as a text (it takes the value
            // as the name of its filter), which takes away tags and decodes entities. "Secret<b>Word42!" was stored as
            // "SecretWord42!", and the user could not log in with the password he chose.
            $post['password']  = $post_password;
            $post['password2'] = $post_password2;
        }

        $post = array_intersect_key($post, array_flip($allow));

        if ($post === []) {
            return true;
        }

        $username = $this->user->get('username');
        $user     = new KunenaUserAccount($this->user->id);

        // A new e-mail address follows the rule of the domains of com_users (allowed and refused domains), as the profile of Joomla:
        // the rule is one of the form of Joomla, which Kunena does not use, so an address of a refused domain was saved.
        if (isset($post['email']) && strcasecmp(trim((string) $post['email']), (string) $user->email) !== 0) {
            try {
                (new EmailRule())->test(new SimpleXMLElement('<field name="email" validDomains="com_users.domains"/>'), trim((string) $post['email']));
            } catch (UnexpectedValueException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                return false;
            }
        }

        // Bind the form fields to the user table and save. The user of Joomla says a refusal with false (and its error), not with an
        // exception: an e-mail address of another account, a taken username or an empty name was not saved, and the page said
        // "Profile saved". KunenaUserAccount throws the reason.
        try {
            $user->bindOrFail($post, Text::_('COM_KUNENA_PROFILE_ACCOUNT_NOT_SAVED'));
            $user->saveOrFail(true, Text::_('COM_KUNENA_PROFILE_ACCOUNT_NOT_SAVED'));
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');

            return false;
        }

        // A new password ends the other sessions of the user, as the profile of Joomla does: a session which another person had
        // (a stolen cookie, a computer of a library) stayed logged in after the user changed his password to end it.
        if (!empty($post['password'])) {
            UserHelper::destroyUserSessions((int) $user->id, true);
        }

        // Reload the user.
        if (KunenaUserHelper::getMyself()->userid == $this->user->id) {
            $this->user->load($this->user->id);
            $session = $this->app->getSession();
            $session->set('user', $this->user);

            // A changed username: the row of the session in the database has the name too (who is online, the sessions of the
            // users in the administrator).
            if ($username && $username !== $this->user->username) {
                $id    = (string) $session->getId();
                $name  = (string) $this->user->username;
                $query = $this->db->createQuery()
                    ->update($this->db->quoteName('#__session'))
                    ->set($this->db->quoteName('username') . ' = :username')
                    ->where($this->db->quoteName('session_id') . ' = :id')
                    ->bind(':username', $name)
                    ->bind(':id', $id);

                try {
                    $this->db->setQuery($query)->execute();
                } catch (Exception) {
                    // The sessions are kept elsewhere (another session handler): nothing to update.
                }
            }
        }

        return true;
    }

    /**
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function saveProfile(): void
    {
        $input  = $this->app->getInput();
        $method = $input->getMethod();
        // The user whose right to be edited save() has checked, not the user id of the form read once more: save() reads it from
        // the request and this read it from the POST fields only, so where the two differ (a cookie named userid, on a server
        // which puts the cookies in the request variables) the socials and the avatar of another user were changed.
        $user   = KunenaFactory::getUser((int) $this->user->id);

        // An account without a row in the forum (imported into the database): the socials below are only updated in their row, and a picture of
        // the gallery was refused.
        if (!$user->exists()) {
            $user->save();
        }

        if ($this->config->signature) {
            // The browser sends a line break as two characters, the field counts one: a signature of the full length lost its last
            // characters. The stored one may have either.
            $signature = str_replace("\r\n", "\n", (string) $input->{$method}->get('signature', '', 'raw'));

            if (!$this->me->checkUserAllowedLinksImages() && $signature != str_replace("\r\n", "\n", (string) $user->signature)) {
                // Never more than the greatest value of the option maxSig (config.xml) goes through the patterns: the time of some
                // of them grows with the square of the length, and a request can send a text of any length.
                $signature = mb_substr($signature, 0, 9999);
                $before    = $signature;

                // Every tag of a link, an image or an e-mail address, in any case and also without a value, then every address
                // with a scheme (as for a post): an image of an IP address or of a domain in other letters stayed.
                $signature = preg_replace('/\[(url|img|email)\b[^\]]*\].*?\[\/\1\s*\]/isu', '', $signature);
                $signature = preg_replace('#(?:https?|ftp)://(?:(?!\[/?[a-z]+(?:\](?!=)|[=\s]))\S)*+#iu', '', $signature);
                $signature = preg_replace('/\[url=([^\]]*)\](.*?)\[\/url\]/su', '', $signature);
                $signature = preg_replace('/\[img=([^\]]*)\](.*?)\[\/img\]/su', '', $signature);

                // And the addresses without a scheme.
                $signature = KunenaParser::removeAddresses((string) $signature);

                if ($signature !== $before) {
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_SAVED_WITHOUT_LINKS_IMAGES'), 'success');
                }
            }

            // The maximum length of the option (the form only stops typing, a request can send more).
            $maxSig = (int) $this->config->maxSig;

            if ($maxSig > 0 && mb_strlen($signature) > $maxSig) {
                $signature = mb_substr($signature, 0, $maxSig);
            }

            $user->signature = $signature;
        }

        // Save values entered by user for the social
        $socials = KunenaUserSocials::getInstance($user->userid);

        foreach ($socials as $key => $social) {
            // A website which the admin switched off keeps its value.
            if (!$socials->isEnabled($key)) {
                continue;
            }

            if ($input->{$method}->get('social' . $key, '', 'string') !== null) {
                $socials->{$key}->value = $input->{$method}->get('social' . $key, '', 'string');
            }
        }

        $socials->save();

        // Only with the personal text on, as the form shows its field: each save of the profile with the option off emptied the text
        // for good (it was there again when the option came back), and a request could still set one.
        if ($this->config->personal) {
            $user->personalText = $this->postedText('personalText');

            // The maximum length of the template (the form only stops typing, a request can send more).
            $maxPersonalText = (int) KunenaFactory::getTemplate()->params->get('maxPersonalText', 50);

            if ($maxPersonalText > 0 && mb_strlen($user->personalText) > $maxPersonalText) {
                $user->personalText = mb_substr($user->personalText, 0, $maxPersonalText);
            }
        }

        $birthdate = $input->{$method}->get('birthdate', '', 'string');

        if ($birthdate) {
            if ($birthdate == '11/30/-0001') {
                $birthdate = '1901/01/01';
            }

            // The field writes the date in the format of the date picker (dd/mm/yyyy was an error of the date parser and the
            // profile was not saved): a text which is no date is no birthdate.
            $birthdate = KunenaDate::fromPicker($birthdate) ?? '';

            // A day after today is no birthdate: only the field of the browser refused it (its "max").
            if ($birthdate && $birthdate > Factory::getDate()->format('Y-m-d')) {
                $birthdate = '';
            }
        }

        if (!$birthdate) {
            // No birthdate given: store the value which means "not set" (see the database default and the profile display).
            $birthdate = '1000-01-01';
        }

        $user->birthdate = $birthdate;
        $user->location  = trim($this->postedText('location'));
        // A choice of the form (unknown, male, female): another number was a database error, and the profile was not saved.
        $gender       = (int) $input->{$method}->get('gender', 0, 'int');
        $user->gender = \in_array($gender, [0, 1, 2], true) ? $gender : 0;

        $user->websitename = $this->postedText('websitename');
        $websiteurl        = trim((string) $input->{$method}->get('websiteurl', '', 'string'));

        // The address as the form shows it (getWebsiteURL() puts http:// before a stored address without one) is the stored one:
        // a stored address of 44 to 50 characters was too long with it, and every save of the profile said so.
        if ((string) $user->websiteurl !== '' && $websiteurl === $user->getWebsiteURL()) {
            $websiteurl = (string) $user->websiteurl;
        }

        // The address has 50 characters in the database: a longer one is not saved (a part of it would be a wrong link).
        if (mb_strlen($websiteurl) > 50) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_PROFILE_WEBSITE_TOO_LONG', 50), 'warning');
        } else {
            $user->websiteurl = $websiteurl;
        }

        // Save avatar from gallery
        $avatar_gallery = $input->{$method}->get('avatar_gallery', '', 'string');

        // Only an existing picture of the avatar gallery may be used: no other folders, no parent folder segments. And only when
        // the gallery is on (the option "Use Avatars Gallery" left out the form only).
        if (
            $this->config->allowAvatarGallery
            && !empty($avatar_gallery)
            && KunenaAvatarGalleryName::isAvatar($avatar_gallery)
            && is_file(KPATH_MEDIA . '/avatars/' . $avatar_gallery)
        ) {
            // The uploaded avatar of the user goes, as with a new upload: it stayed in the folder of the avatars (and its resized
            // copies) for good. deleteOldAvatars() deletes only an upload of this user, never a picture of the gallery.
            if ($user->avatar !== $avatar_gallery) {
                $this->deleteOldAvatars($user);
            }

            $user->avatar = $avatar_gallery;
        }
    }

    /**
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function saveSettings(): void
    {
        $this->user = KunenaFactory::getUser($this->app->getInput()->getInt('userid', 0));

        if ($this->app->getInput()->get('hidemail', null) === null) {
            return;
        }

        // The settings (hide the e-mail address, show the online status and the age, the e-mails of mentions) are the choices
        // of the user: a moderator who saves the profile of a user does not change them (he made the e-mail address public).
        $me = KunenaUserHelper::getMyself();

        if ((int) $this->user->userid !== (int) $me->userid && !$me->isAdmin()) {
            return;
        }

        // Only the choices of the form, else the default of the setting: another number (hidemail=200) was a database error (the
        // columns are small) and nothing of the profile was saved.
        $choice = fn (string $name, array $values, int $default): int => \in_array($this->app->getInput()->getInt($name, $default), $values, true)
            ? $this->app->getInput()->getInt($name, $default) : $default;

        $this->user->ordering            = $choice('messageordering', [0, 1, 2], 0);
        $this->user->hideEmail           = $choice('hidemail', [0, 1, 2], 1);
        $this->user->showOnline          = $choice('showonline', [0, 1], 1);
        $this->user->canSubscribe        = $choice('cansubscribe', [-1, 0, 1], -1);
        $this->user->userListtime        = $choice('userlisttime', [-2, -1, 0, 4, 8, 12, 24, 48, 168, 720, 8760], -2);
        // The name of the field of the form (the keys of the request are case-sensitive: displayAgeBirthdate was never sent).
        $this->user->displayAgeBirthdate = $choice('displayagebirthdate', [0, 1, 2, 3], 1);

        // The digest of the subscriptions: an e-mail for each post (the default) is stored as no value.
        if ($this->app->getInput()->get('digest', null) !== null) {
            $digest = KunenaDigest::clean($this->app->getInput()->getInt('digest', KunenaDigest::EACH));
            KunenaUserHelper::setJoomlaParam((int) $this->user->userid, KunenaDigest::PARAM, $digest === KunenaDigest::EACH ? null : $digest);
        }

        // The e-mail when the user is mentioned in a post: 1 (the default) is stored as no value.
        if ($this->app->getInput()->get('mentionemail', null) !== null) {
            KunenaUserHelper::setJoomlaParam((int) $this->user->userid, 'kunena_mention_email', $this->app->getInput()->getInt('mentionemail', 1) ? null : 0);
        }

        // The popups for mentions and replies: 1 (the default) is stored as no value.
        if ($this->app->getInput()->get('popupnotifications', null) !== null) {
            KunenaUserHelper::setJoomlaParam((int) $this->user->userid, 'kunena_popup_notifications', $this->app->getInput()->getInt('popupnotifications', 1) ? null : 0);
        }

        // The name which others see (when the users may choose it): -1 is the choice of the forum.
        if (KunenaUserName::userCanChoose() && $this->app->getInput()->get('namechoice', null) !== null) {
            $choice = $this->app->getInput()->getInt('namechoice', -1);

            KunenaUserName::setChoice((int) $this->user->userid, \in_array($choice, [0, 1, 2], true) ? $choice : null);
        }
    }

    /**
     * Give a special rank (or no rank) to a user, from the profile page.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function changeRank()
    {
        $user = KunenaFactory::getUser($this->app->getInput()->getInt('userid', 0));
        $url  = $user->exists() ? $user->getUrl(false) : KunenaRoute::_('index.php?option=com_kunena&view=user&layout=list', false);

        if (!Session::checkToken('post')) {
            $this->setRedirect($url, Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');

            return;
        }

        $rank    = $this->app->getInput()->getInt('rank', 0);
        // The rank which the user has may stay (also when it is a special rank no more).
        $allowed = [0, ...array_keys(KunenaUserRankPolicy::getAssignableRanks((int) $user->rank))];
        $refusal = KunenaUserRankPolicy::refusal(
            (int) $this->me->userid,
            (int) $user->userid,
            $this->me->isAdmin(),
            $this->me->isModerator(),
            $user->exists(),
            $user->isAdmin(),
            $rank,
            $allowed,
        );

        if ($refusal !== null) {
            $messages = [
                KunenaUserRankPolicy::USER => 'COM_KUNENA_USER_RANK_ERROR_USER',
                KunenaUserRankPolicy::RANK => 'COM_KUNENA_USER_RANK_ERROR_RANK',
            ];

            $this->setRedirect($url, Text::_($messages[$refusal] ?? 'COM_KUNENA_USER_RANK_ERROR_NOT_ALLOWED'), 'error');

            return;
        }

        $user->rank = $rank;

        if ($user->save()) {
            $this->setRedirect($url, Text::_('COM_KUNENA_USER_RANK_SAVED'), 'success');
        } else {
            $this->setRedirect($url, Text::_('COM_KUNENA_USER_RANK_SAVE_FAILED'), 'error');
        }
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function ban()
    {
        $user = KunenaFactory::getUser($this->app->getInput()->getInt('userid', 0));

        if (!$user->exists() || !Session::checkToken('post')) {
            $this->setRedirect($user->getUrl(false), Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');

            return;
        }

        $ban = KunenaBan::getInstanceByUserid($user->userid, true);

        try {
            $ban->canBan();
        } catch (Exception $e) {
            $this->setRedirect($user->getUrl(false), $e->getMessage(), 'error');

            return;
        }

        $ip             = $this->app->getInput()->getString('ip', '');
        $banlevel       = $this->app->getInput()->getInt('banlevel', 0);
        $expiration     = $this->app->getInput()->getString('expiration', '');
        $typedEnd       = $expiration;

        // The end is a time of the moderator, as the list of the bans shows it to him (else of the site): it was read as UTC, so a
        // ban of a moderator west of UTC ended hours early, or at once. The end of a ban for life is the same in every time zone.
        if (!str_starts_with($expiration, '9999-')) {
            $timezone   = (string) $this->app->getIdentity()->getParam('timezone', $this->app->get('offset', 'UTC'));
            $expiration = KunenaDate::fromDateTimeLocal($expiration, $timezone) ?? $expiration;
        }

        // The ban box of a message: a number of days (0 is permanent) instead of a date.
        $banDays = $this->app->getInput()->getInt('ban_days', -1);

        if ($expiration === '' && $banDays > 0) {
            $expiration = Factory::getDate('+' . min($banDays, 36500) . ' days')->toSql();
        }

        // Only administrators block the user from the whole site with the ban box of a message.
        if ($this->app->getInput()->getInt('quick', 0) && $banlevel && !$this->me->isAdmin()) {
            $banlevel = 0;
        }
        $reason_private = $this->postedText('reason_private');
        $reason_public  = $this->postedText('reason_public');
        $comment        = $this->postedText('comment');

        $banDelPosts     = $this->app->getInput()->getString('bandelposts', '');
        $banDelPostsPerm = $this->app->getInput()->getString('bandelpostsperm', '');
        $DelAvatar       = $this->app->getInput()->getString('delavatar', '');
        $DelSignature    = $this->app->getInput()->getString('delsignature', '');
        $DelProfileInfo  = $this->app->getInput()->getString('delprofileinfo', '');

        $delban = $this->app->getInput()->getString('delban', '');

        // The ban box of a message is for a user who is not banned (it is not shown for one): from a page opened before the ban,
        // it made the ban of another moderator a ban of a few days, unblocked the account and erased both reasons.
        if ($ban->id && $ban->isEnabled() && $this->app->getInput()->getInt('quick', 0)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_BAN_ALREADY'), 'warning');
            $this->setRedirect($user->getUrl(false));

            return;
        }

        // "Remove ban" while the ban is lifted already (a double click, another moderator): the request went on as a new ban, and banned the
        // user again with the end and the reasons of the old one.
        if ($delban !== '' && (!$ban->id || !$ban->isEnabled())) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_UNBANNED_DONE'), 'success');
            $this->setRedirect($user->getUrl(false));

            return;
        }

        // The form of the profile says which ban it shows (0 for a new one). From a page opened before another moderator banned the user,
        // "New ban" changed that ban: a block of the whole site became a ban of a day, and the account was open again. From one opened before
        // the ban was lifted, a changed reason banned the user again.
        $active = $ban->id && $ban->isEnabled() ? (int) $ban->id : 0;

        if ($this->app->getInput()->getInt('banid', $active) !== $active) {
            $this->app->enqueueMessage(Text::_($active ? 'COM_KUNENA_USER_BAN_ALREADY' : 'COM_KUNENA_USER_UNBANNED_DONE'), 'warning');
            $this->setRedirect($user->getUrl(false));

            return;
        }

        // Whether the user was banned before this change (for the mail below).
        $wasBanned = $ban->id && $ban->isEnabled();

        // A ban which the table refuses is a message (KunenaBan::save() throws the reason): the saves were outside of this try,
        // which was empty, so the moderator got an error page.
        $success = false;

        try {
            // An end in the past is a mistake (the wrong year): the ban had ended when it was saved, the user was not banned, but his posts
            // and his profile were deleted. In a ban which is there it may be meant (it ends the ban), but not with something to delete.
            $deletes = $banDelPosts || $banDelPostsPerm || $DelAvatar || $DelSignature || $DelProfileInfo;

            if (
                (!$ban->id || ($deletes && !$delban)) && $expiration !== '' && $expiration !== '0000-00-00 00:00:00'
                && Factory::getDate($expiration)->toUnix() <= time()
            ) {
                KunenaFactory::loadLanguage('com_kunena.templates');

                throw new Exception(Text::sprintf('JLIB_FORM_VALIDATE_FIELD_INVALID', Text::_('COM_KUNENA_BAN_EXPIRETIME')));
            }

            if (!$ban->id) {
                $ban->ban($user->userid, $ip, $banlevel, $expiration, $reason_private, $reason_public, $comment);
                $success = $ban->save();

                // Send report to stopforumspam
                $this->report($user->userid);
            } else {
                if ($delban) {
                    $ban->unBan($comment);
                    $success = $ban->save();
                } else {
                    $ban->blocked = $banlevel;
                    $ban->setExpiration($expiration, $comment);
                    $ban->setReason($reason_public, $reason_private);
                    $success = $ban->save();
                }
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if ($banlevel) {
            if ($ban->isEnabled()) {
                // Logged out only when the block is saved.
                if ($success) {
                    $this->app->logout($user->userid);
                }

                $message = Text::_('COM_KUNENA_USER_BLOCKED_DONE');
                $log     = KunenaLog::LOG_USER_BLOCK;
            } else {
                $message = Text::_('COM_KUNENA_USER_UNBLOCKED_DONE');
                $log     = KunenaLog::LOG_USER_UNBLOCK;
            }
        } else {
            if ($ban->isEnabled()) {
                $message = Text::_('COM_KUNENA_USER_BANNED_DONE');
                $log     = KunenaLog::LOG_USER_BAN;
            } else {
                $message = Text::_('COM_KUNENA_USER_UNBANNED_DONE');
                $log     = KunenaLog::LOG_USER_UNBAN;
            }
        }

        if ($success) {
            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    $log,
                    [
                        'expiration'     => $delban ? 'NOW' : $expiration,
                        'reason_private' => $reason_private,
                        'reason_public'  => $reason_public,
                        'comment'        => $comment,
                        'options'        => [
                            'resetProfile'   => (bool) $DelProfileInfo,
                            'resetSignature' => (bool) $DelSignature || $DelProfileInfo,
                            'deleteAvatar'   => (bool) $DelAvatar || $DelProfileInfo,
                            'deletePosts'    => (bool) $banDelPosts,
                            // The log said that no posts were deleted when only this box was ticked.
                            'deletePostsPerm' => (bool) $banDelPostsPerm,
                        ],
                    ],
                    null,
                    null,
                    $user,
                );
            }

            KunenaUserHelper::recountBanned();

            // The mail when the ban began or ended, not again at each change of an existing ban (a new end or reason sent "Your
            // account has just been banned" again); and only when the forum sends e-mails, to an address.
            if (
                $this->config->sendMailUserBanned && $this->config->sendEmails
                && $wasBanned !== $ban->isEnabled() && MailHelper::isEmailAddress((string) $user->email)
            ) {
                $this->sendMailWhenUserBannedAndUnbanned($user, $ban);
            }

            $this->app->enqueueMessage($message, 'success');
        }

        // The ban box of a message goes back to the page (of the same site) where it was opened.
        $return = $this->app->getInput()->getString('return', '');

        $this->setRedirect($return !== '' && KunenaRoute::isInternal($return) ? $return : $user->getUrl(false));

        // Without the ban nothing of the user is deleted: a refused ban (an end which is no date) still took his posts and his profile.
        if (!$success) {
            // The form opens again with what was typed: both reasons and the comment were gone. Not the boxes which delete something.
            if (!$this->app->getInput()->getInt('quick', 0)) {
                $this->app->setUserState('com_kunena.ban.refused', ['userid' => (int) $user->userid, 'fields' => [
                    'level'   => $banlevel,
                    'end'     => $typedEnd,
                    'public'  => $reason_public,
                    'private' => $reason_private,
                    'comment' => $comment,
                ]]);
            }

            return;
        }

        if (!empty($DelAvatar) || !empty($DelProfileInfo)) {
            $avatar_deleted = '';

            // Delete avatar from file system: only the upload of this user (Kunena 7.1, the stored value is a path which is not
            // trusted: never a gallery picture, never a file outside the folder of the avatars).
            $avatarFile = KunenaAvatarPath::isUploadOf($user->avatar, (int) $user->userid)
                ? KunenaAvatarPath::getPath(JPATH_ROOT . '/media/kunena/avatars', $user->avatar)
                : null;

            if ($avatarFile !== null && is_file($avatarFile)) {
                $avatar_deleted = Text::_('COM_KUNENA_MODERATE_DELETED_BAD_AVATAR_FILESYSTEM');
            }

            // With the resized copies: they could still be opened, and the next avatar of the user (a file of the same name) was shown
            // with the copies of this one.
            $this->deleteOldAvatars($user);

            $user->avatar = '';
            $user->save();
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_AVATAR') . $avatar_deleted, 'success');
        }

        if (!empty($DelProfileInfo)) {
            $user->personalText = '';
            // Shown with his posts and in the user list too, and nobody else can change it.
            $user->status_text  = '';
            // '1000-01-01' is the value for "no birthdate"
            $user->birthdate    = '1000-01-01';
            $user->location     = '';
            $user->gender       = 0;

            $user->websitename = '';
            $user->websiteurl  = '';
            $user->signature   = '';

            // All the websites, also the values of the ones which are not in the list any more: they came back with the website.
            $socials = KunenaUserSocials::getInstance($user->userid);
            $socials->clearValues();
            $socials->save();

            $user->save();
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_PROFILEINFO'), 'success');
        } elseif (!empty($DelSignature)) {
            $user->signature = '';
            $user->save();
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_SIGNATURE'), 'success');
        }

        if (!empty($banDelPosts)) {
            $messages = $this->messagesOf((int) $user->userid, ['recent', 'unapproved']);

            $failed   = '';

            foreach ($messages as $mes) {
                // A post which cannot be saved (an imported one without a text) is told, and the other ones are deleted: the ban stopped at
                // it with an error page, and the rest of the posts stayed in the forum.
                try {
                    if (!$mes->publish(KunenaForum::DELETED)) {
                        throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
                    }
                } catch (Exception $e) {
                    $failed = $e->getMessage();
                }
            }

            if ($failed !== '') {
                $this->app->enqueueMessage($failed, 'error');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_MESSAGES'), 'success');
            }
        }

        if (!empty($banDelPostsPerm)) {
            // Also the posts in the trash: those which the box above has just deleted (both boxes ticked deleted nothing for good)
            // and those of an earlier ban.
            $messages = $this->messagesOf((int) $user->userid, ['recent', 'unapproved', 'deleted']);
            $refused  = '';

            foreach ($messages as $mes) {
                // The right to it, as the button of a post and the list of posts ask: with "Allow moderators to permdelete" off a
                // moderator deleted all the posts of a user for ever here.
                $refusal = KunenaUserCleanup::refusalAnywhere($mes, 'permdelete');

                if ($refusal instanceof Throwable) {
                    $refused = $refusal->getMessage();

                    continue;
                }

                // As the box above: one post which cannot be deleted does not keep the other ones, and is told.
                try {
                    if (!$mes->delete()) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }
                } catch (Exception $e) {
                    $refused = $e->getMessage();
                }
            }

            if ($refused !== '') {
                $this->app->enqueueMessage($refused, 'error');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_PERM_BAD_MESSAGES'), 'success');
            }
        }
    }

    /**
     * The posts of a user in the given modes of the lists of messages (recent: published, unapproved, deleted), in the categories
     * where the moderator may see them, for the delete of his posts with a ban. All the languages: on a multilingual site the posts
     * in the topics of another language than the page were left.
     *
     * @param   int    $userid  The user.
     * @param   array  $modes   The modes.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function messagesOf(int $userid, array $modes): array
    {
        // Not with getLatestMessages(): it left out the posts of a category which shows only the topics of others, and the page said that
        // all of them were deleted.
        return KunenaUserCleanup::messages($userid, $modes);
    }

    /**
     * Give the author of a message a warning with points and a reason (the form of the message); when his active points reach the
     * threshold of the setting, he is banned automatically.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function warn()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $message = KunenaMessageHelper::get($this->app->getInput()->getInt('mesid', 0));

        try {
            $message->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $user   = KunenaUserHelper::get((int) $message->userid);
        $points = KunenaUserWarnings::cleanPoints($this->app->getInput()->getInt('points', 0));
        $reason = trim($this->postedText('reason'));

        $mayWarn = KunenaUserWarnings::mayWarn(
            !isset($this->config->warnings) || (bool) $this->config->warnings,
            $this->me->isModerator($message->getCategory()),
            (int) $this->me->userid,
            (int) $user->userid,
            $user->exists(),
            $user->isAdmin(),
            // A moderator or administrator of any category, not only a global one: a moderator of one category warned (and so banned) the others.
            $user->isModeratorAnywhere(),
            $this->me->isAdmin(),
        );

        if (!$mayWarn) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($points === null || $reason === '') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_WARNING_ERROR_FORM'), 'error');
            $this->setRedirectBack();

            return;
        }

        $now = time();

        // A second click on the button is the same warning: it counted twice, and could ban the user at once.
        $given = KunenaMessageLock::run(Factory::getContainer()->get(DatabaseInterface::class), 'warning.' . (int) $user->userid, function () use ($user, $message, $points, $reason, $now): bool {
            foreach (KunenaUserWarnings::getWarnings((int) $user->userid) as $warning) {
                if (
                    (int) $warning->created_time > $now - 30 && (int) $warning->moderator_id === (int) $this->me->userid
                    && (int) $warning->message_id === (int) $message->id && (int) $warning->points === $points
                    && $warning->reason === mb_substr($reason, 0, 255, 'UTF-8')
                ) {
                    return false;
                }
            }

            KunenaUserWarnings::add((int) $user->userid, (int) $this->me->userid, (int) $message->id, $points, $reason, $now, (int) ($this->config->warningExpireDays ?? 30));

            return true;
        }, false);

        if (!$given) {
            $this->setRedirect($message->getUrl($message->getCategory(), false));

            return;
        }

        $active = KunenaUserWarnings::activePoints(KunenaUserWarnings::getWarnings((int) $user->userid), $now);

        if ($this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_MODERATION,
                KunenaLog::LOG_USER_WARNING,
                ['mesid' => (int) $message->id, 'points' => $points, 'reason' => $reason, 'active' => $active],
                $message->getCategory(),
                $message->getTopic(),
                $user,
            );
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_WARNING_SAVED', $points, $user->getName(), $active), 'success');

        try {
            $banned = KunenaUserWarnings::banIfReached($user, $active, (int) ($this->config->warningBanPoints ?? 10), (int) ($this->config->warningBanDays ?? 7));
        } catch (Exception $e) {
            $banned = false;
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if ($banned) {
            if ($this->config->logModeration) {
                KunenaLog::log(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_USER_BAN, ['reason_public' => Text::sprintf('COM_KUNENA_WARNING_BAN_REASON', $active)], null, null, $user);
            }

            // The mail of a ban, as when a moderator bans the user (ban()): the option names every ban, and this user was not told.
            if ($this->config->sendMailUserBanned && $this->config->sendEmails && MailHelper::isEmailAddress((string) $user->email)) {
                $this->sendMailWhenUserBannedAndUnbanned($user, KunenaBan::getInstanceByUserid((int) $user->userid, true));
            }

            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_WARNING_BANNED', $user->getName()), 'warning');
        }

        $this->setRedirect($message->getUrl($message->getCategory(), false));
    }

    /**
     * Remove a warning (the list of the warnings of the profile): for the moderators who may warn the user.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function unwarn()
    {
        $warning = KunenaUserWarnings::getWarning($this->app->getInput()->getInt('id', 0));
        $user    = KunenaUserHelper::get($warning ? (int) $warning->user_id : 0);

        if (!Session::checkToken('post')) {
            $this->setRedirect($user->getUrl(false), Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');

            return;
        }

        // Removed already (a double click, another moderator): it said "no access" and went to the index of the forum.
        if (!$warning) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_WARNING_REMOVED'), 'success');
            $this->setRedirectBack();

            return;
        }

        $mayWarn = KunenaUserWarnings::mayWarn(
            !isset($this->config->warnings) || (bool) $this->config->warnings,
            // Of the category of the message, as warn(): who moderates one category could not take back his own warning.
            KunenaUserWarnings::isModeratorOf($warning, $this->me),
            (int) $this->me->userid,
            (int) $user->userid,
            $user->exists(),
            $user->isAdmin(),
            // A moderator or administrator of any category, not only a global one: a moderator of one category warned (and so banned) the others.
            $user->isModeratorAnywhere(),
            $this->me->isAdmin(),
        );

        if (!$mayWarn) {
            $this->setRedirect($user->exists() ? $user->getUrl(false) : KunenaRoute::_('index.php?option=com_kunena', false), Text::_('COM_KUNENA_NO_ACCESS'), 'error');

            return;
        }

        KunenaUserWarnings::remove((int) $warning->id);

        if ($this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_MODERATION,
                KunenaLog::LOG_USER_UNWARNING,
                ['points' => (int) $warning->points, 'reason' => (string) $warning->reason],
                null,
                null,
                $user,
            );
        }

        $this->setRedirect($user->getUrl(false), Text::_('COM_KUNENA_WARNING_REMOVED'), 'success');
    }

    // Internal functions:

    /**
     * Send a mail to the user when he is banned or unbanned
     *
     * @param   KunenaBan    $ban
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 7.0.0
     */
    protected function sendMailWhenUserBannedAndUnbanned(KunenaUser $user, $ban)
    {
        // In the language of the user who gets the mail, not in the one of the moderator.
        $language = KunenaMailTemplate::language(KunenaUserHelper::getMailLanguage($user) ?: $this->app->getLanguage()->getTag());

        if ($ban->isEnabled()) {
            $mailTitle = $language->_('COM_KUNENA_USER_BANNED_MAIL_TITLE');
            $mailBody  = $this->config->mailBodyUserBanned;
        } else {
            $mailTitle = $language->_('COM_KUNENA_USER_UNBANNED_MAIL_TITLE');
            $mailBody  = $this->config->mailBodyUserUnBanned;
        }

        // Create email to notify the user which has been unbanned.
        $mailnamesender  = !empty($this->config->emailSenderName) ? MailHelper::cleanAddress($this->config->emailSenderName) : MailHelper::cleanAddress($this->config->boardTitle);
        $mail            = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
        $mail->setSubject($mailTitle);
        $mail->setSender([$this->config->email, $mailnamesender]);

        $templateId = $ban->isEnabled() ? 'com_kunena.ban' : 'com_kunena.unban';

        if (KunenaMailTemplate::isUsed($templateId)) {
            // The mail template of Joomla (System, Mail Templates), in the language of the user.
            $values = KunenaMailTemplate::banValues(
                (string) $this->app->get('sitename'),
                (string) $this->config->boardTitle,
                $user->getName('', false),
                (string) $mailBody,
                rtrim(KunenaRoute::siteHost(), '/') . KunenaRoute::_('index.php?option=com_kunena&view=home', false),
            );

            return KunenaMailTemplate::send($templateId, KunenaUserHelper::getMailLanguage($user), $mail, $values['html'], $values['plain'], $values['unsafe'], (string) $user->email);
        }

        // Without a text in the settings (their default) the mail says what its title says: a mail without a text is not sent at all.
        $mail->setBody(trim((string) $mailBody) !== '' ? $mailBody : $mailTitle);

        return KunenaEmail::send($mail, [$user->email]);
    }

    /**
     * Reports a user to stopforumspam.com
     *
     * @param   int          $userid    userid
     * @param   string|null  $evidence  evidence
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function report(int $userid = 0, ?string $evidence = null)
    {
        if (!$this->config->stopForumSpamKey || !$userid) {
            return false;
        }

        $spammer = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userid);

        // The IP of the profile (the last one the forum saw), else the one of his last post. The query of the posts grouped by the IP
        // and ordered by the time, which MySQL refuses in its default mode (ONLY_FULL_GROUP_BY).
        $ip = (string) KunenaUserHelper::get($userid)->ip;

        if ($ip === '') {
            $query = $this->db->createQuery()
                ->select($this->db->quoteName('ip'))
                ->from($this->db->quoteName('#__kunena_messages'))
                ->where($this->db->quoteName('userid') . ' = :userid')
                ->where($this->db->quoteName('ip') . ' <> ' . $this->db->quote(''))
                ->bind(':userid', $userid, ParameterType::INTEGER)
                ->order($this->db->quoteName('time') . ' DESC');
            $ip = (string) $this->db->setQuery($query, 0, 1)->loadResult();
        }

        if (!empty($ip)) {
            $data                     = [];
            $data['username']         = $spammer->username;
            $data['ip']               = $ip;
            $data['email']            = $spammer->email;
            $data['stopForumSpamKey'] = $this->config->stopForumSpamKey;
            $data['evidence']         = $evidence;
            $data['userid']           = $userid;

            try {
                $result = KunenaUserHelper::storeCheckStopforumspam($data, 'add');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                return false;
            }

            if ($result && $result->getStatusCode() == 200) {
                // Report accepted. There is no need to display the reason
                $this->app->enqueueMessage(Text::_('COM_KUNENA_STOPFORUMSPAM_REPORT_SUCCESS'), 'success');

                return true;
            }
            // Report failed or refused
            $reason = KunenaUserHelper::getStopForumSpamReason($result ? (string) $result->getBody() : '', $result ? $result->getStatusCode() : 0);
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_STOPFORUMSPAM_REPORT_FAILED', $reason), 'error');

            return false;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_STOPFORUMSPAM_REPORT_NO_IP_GIVEN'), 'error');

        return false;
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function cancel()
    {
        $user = KunenaFactory::getUser();
        $this->setRedirect($user->getUrl(false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function login()
    {
        if (!$this->app->getIdentity()->guest || !Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $input  = $this->app->getInput();
        $method = $input->getMethod();

        $username  = $input->{$method}->get('username', '', 'USERNAME');
        $password  = $input->{$method}->get('password', '', 'RAW');
        $remember  = $this->input->getBool('rememberme', false);
        $secretkey = $input->{$method}->get('secretkey', '', 'RAW');

        $login = KunenaLogin::getInstance();
        $error = $login->loginUser($username, $password, $remember, $secretkey);

        // Get the return url from the request and validate that it is internal.
        $return = base64_decode($input->post->get('return', '', 'BASE64'));

        // The login of Joomla gives true when the user is logged in, the one of Community Builder gives no error (null): the return
        // address was followed only after a failed login of Joomla (false), and never after a good one.
        $loggedIn = $error === true || $error === null;

        if ($loggedIn && $return && KunenaRoute::isInternal($return)) {
            // Redirect the user.
            $this->setRedirect(Route::_($return, false));

            return;
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function logout()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $login = KunenaLogin::getInstance();

        if (!$this->app->getIdentity()->guest) {
            $login->logoutUser();
        }

        // Get the return url from the request and validate that it is internal.
        if (!empty($this->app->getInput()->getBase64('return'))) {
            $return = base64_decode($this->app->getInput()->getBase64('return'));

            if ($return && KunenaRoute::isInternal($return)) {
                // Redirect the user.
                $this->setRedirect(Route::_($return, false));

                return;
            }
        }

        // The page of the option of the login plugin: a forum for members only sent the user back to a page he may no longer see.
        $page = $login->getLogoutReturnURL();

        if ($page !== '') {
            $this->setRedirect($page);

            return;
        }

        $this->setRedirectBack();
    }

    /**
     * Save online status for user
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function status()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $status = $this->app->getInput()->getInt('status', 0);

        // Only the known states are valid: 0 online, 1 away, 2 busy, 3 invisible.
        if ($status < 0 || $status > 3) {
            $status = 0;
        }

        $me = KunenaUserHelper::getMyself();

        // The rule of the profile: not for a guest (who got "Status saved") nor a banned member (who may not edit his profile).
        $refused = $me->tryAuthorise('edit', null, false);

        if ($refused) {
            $this->app->enqueueMessage($refused->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $me->status = $status;

        $saved = false;

        try {
            $saved = $me->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if ($saved) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_STATUS_SAVED'), 'success');
        }

        $this->setRedirectBack();
    }

    /**
     * Set online status text for user
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function statusText()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // The column is varchar(191): cut longer texts instead of failing the save.
        $status_text = mb_substr($this->postedText('status_text'), 0, 191);
        $me          = KunenaUserHelper::getMyself();

        // The rule of the profile: a banned member may not edit his profile, and the text of his status is shown with his posts as
        // his personal text is (a guest got "Status saved").
        $refused = $me->tryAuthorise('edit', null, false);

        if ($refused) {
            $this->app->enqueueMessage($refused->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $me->status_text = $status_text;

        $saved = false;

        try {
            $saved = $me->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if ($saved) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_STATUS_SAVED'), 'success');
        }

        $this->setRedirectBack();
    }

    /**
     * Upload avatar with AJAX.
     *
     * @return  void
     *
     * @since   Kunena 5.1
     */
    public function upload()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        // The option "Allow Avatar Upload": only the form left out the upload, a request stored the avatar all the same.
        if (!$this->config->allowAvatarUpload) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $upload = KunenaUpload::getInstance();
        $user   = $this->getAvatarUser();

        // We are converting all exceptions into JSON.
        try {
            // PHP drops the file and the fields of a request which is larger than its limit (post_max_size). (A file sent as
            // the body of the request has its fields in the address, and none in $_POST.)
            if ($this->input->getMethod() === 'POST' && !$_POST && !$_FILES && str_starts_with($this->input->server->getString('CONTENT_TYPE', ''), 'multipart/')) {
                throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_SIZE'), 400);
            }

            $options = [
                'filename'   => $this->input->getString('filename'),
                'size'       => $this->input->getInt('size'),
                'mime'       => $this->input->getString('mime'),
                'hash'       => $this->input->getString('hash'),
                'upload'     => $this->input->getCmd('upload', ''),
                'chunkStart' => $this->input->getInt('chunkStart', 0),
                'chunkEnd'   => $this->input->getInt('chunkEnd', 0),
                'image_type' => 'avatar',
            ];

            // Upload!
            $this->config->avatarTypes = strtolower($this->config->avatarTypes);
            $avatarTypes = array_map(static fn (string $type): string => strtolower(ltrim(trim($type), '.')), explode(',', $this->config->avatarTypes));

            // Only the types which Kunena knows as an avatar: another one of the option (jfif) was stored, and its file was never deleted ("Remove
            // avatar", a ban which deletes the avatar) nor replaced in the other sizes.
            $upload->addExtensions(array_intersect($avatarTypes, KunenaAvatarPath::EXTENSIONS));

            // addExtensions() refuses svg: an SVG avatar is allowed only when it is configured, and it is cleaned below.

            if (\in_array('svg', $avatarTypes, true)) {
                $upload->allowSvgAvatar();
            }

            $response = (object) $upload->ajaxUpload($options);

            if (!empty($response->completed)) {
                // We have it all, lets update the avatar in user table
                $uploadFile    = $upload->getProtectedFile();
                [, $extension] = $upload->splitFilename();

                if (strtolower($extension) === 'svg') {
                    // Only the cleaned markup is stored; a file which cannot be cleaned is refused and the old avatar stays.
                    $svg = KunenaSvgSanitizer::clean((string) file_get_contents($uploadFile));

                    if ($svg === null) {
                        File::delete($uploadFile);

                        throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_AVATAR_SVG_INVALID'), 400);
                    }

                    $extension = 'svg';

                    // The new avatar is written before the old one is deleted: a write which failed (rights, a full disk) left the
                    // profile with the name of a file which was not there (the old one deleted, the new one never written).
                    $this->storeNewAvatar($user, $extension, static fn (string $file): bool => File::write($file, $svg));

                    File::delete($uploadFile);
                } else {
                    // A picture which can be shown and resized, as an attachment is checked: any content with the name of a picture
                    // became the avatar (served as it was, and every page which showed it logged an error), and the old one was gone.
                    $info = @getimagesize($uploadFile);

                    if (!$info || stripos((string) $info['mime'], 'image/') !== 0) {
                        File::delete($uploadFile);

                        throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_AVATAR_NOT_IMAGE'), 400);
                    }

                    if (!KunenaImage::canDecode((int) $info[0], (int) $info[1], $uploadFile)) {
                        File::delete($uploadFile);

                        throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_IMAGE_TOO_MANY_PIXELS'), 400);
                    }

                    $this->storeNewAvatar($user, $extension, static fn (string $file): bool => File::copy($uploadFile, $file));

                    // The temporary file of the upload is not needed any more (it stayed in the folder of the uploads for good).
                    File::delete($uploadFile);
                }

                // Save in the table \Kunena\Forum\Libraries\User\KunenaUser
                $kuser            = $user;
                $kuser->avatar    = 'users/avatar' . $user->userid . '.' . $extension;
                $kuser->timestamp = (int) round(microtime(true));
                $kuser->save();
            }
        } catch (Exception $response) {
            $upload->cleanup();

            // Use the exception as the response.
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo new KunenaResponseJson($response);

        jexit();
    }

    /**
     * The user whose avatar the upload or the remove button of the profile form changes: the user of the profile which is edited
     * (the field kunena_userid of the form, sent as userid), with the rule of the profile form ("edit": the user himself, or a
     * moderator who may edit the profile; a guest has no avatar, and a banned user may not change a profile). The avatar of the
     * user of the session was changed whatever profile was edited: a moderator who uploaded or removed the avatar of a member
     * changed his own avatar, and the member kept his.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getAvatarUser(): KunenaUser
    {
        $userid = $this->input->getInt('userid', 0);

        // A list in the request (userid[]=1) is no user.
        if (\is_array($userid) || !$userid) {
            $userid = (int) Factory::getApplication()->getIdentity()->id;
        }

        $user = KunenaFactory::getUser($userid);

        if (!$user->exists() || !$user->isAuthorised('edit')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        return $user;
    }

    /**
     * Store the new uploaded avatar of a user, and only then delete his old one: it is written under another name first, so a write
     * which fails keeps the old avatar (it was deleted first, and the profile kept its name without a file).
     *
     * @param   KunenaUser  $user       The user.
     * @param   string      $extension  The extension of the new avatar.
     * @param   callable    $write      Writes the new avatar into the file it is given, true on success.
     *
     * @since   Kunena 8.0
     * @throws  RuntimeException
     */
    protected function storeNewAvatar(KunenaUser $user, string $extension, callable $write): void
    {
        $target = KPATH_MEDIA . '/avatars/users/avatar' . (int) $user->userid . '.' . $extension;
        $temp   = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';

        try {
            $written = $write($temp);
        } catch (Exception) {
            $written = false;
        }

        if (!$written || !is_file($temp)) {
            @unlink($temp);

            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_RIGHT_MEDIA_DIR'), 500);
        }

        $this->deleteOldAvatars($user);
        // The resized copies of an older upload with this name too: Kunena 7 kept them when the user took a picture of the gallery, and
        // the old picture was shown for the new one.
        $this->deleteResizedAvatars('users/' . basename($target));

        if (!rename($temp, $target)) {
            @unlink($temp);

            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_FILE_RIGHT_MEDIA_DIR'), 500);
        }

        KunenaPath::setPermissions($target);
    }

    /**
     * Delete previously uploaded avatars from filesystem
     *
     * @param   KunenaUser   $user   KunenaUser object
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function deleteOldAvatars(KunenaUser $user): void
    {
        if (!$user->exists()) {
            throw new RuntimeException('Delete avatar cannot be done, user not exist');
        }

        // Only the upload of this user is deleted (Kunena 7.1): "users/" alone let a stored users/../.. delete other files.
        if (!empty($user->avatar) && KunenaAvatarPath::isUploadOf($user->avatar, (int) $user->userid)) {
            // Delete old uploaded avatars:
            $this->deleteResizedAvatars($user->avatar);

            $original = KunenaAvatarPath::getPath(KPATH_MEDIA . '/avatars', $user->avatar);

            if ($original !== null && is_file($original)) {
                File::delete($original);
            }
        }
    }

    /**
     * Delete the resized copies of an uploaded avatar.
     *
     * @param   string  $avatar  The avatar: users/avatar5.jpg.
     *
     * @since   Kunena 8.0
     */
    private function deleteResizedAvatars(string $avatar): void
    {
        if (!is_dir(KPATH_MEDIA . '/avatars/resized')) {
            return;
        }

        foreach (Folder::folders(KPATH_MEDIA . '/avatars/resized', '.', false, true) as $folder) {
            $resized = KunenaAvatarPath::getPath($folder, $avatar);

            if ($resized !== null && is_file($resized)) {
                File::delete($resized);
            }
        }
    }

    /**
     * Remove avatar with AJAX
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 5.1
     */
    public function removeAvatar()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $kuser = $this->getAvatarUser();

        $this->deleteOldAvatars($kuser);

        // Save in the table \Kunena\Forum\Libraries\User\KunenaUser
        $kuser->avatar = '';
        $success       = $kuser->save();

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
            // Do nothing
        }

        echo json_encode($success);

        jexit();
    }

    /**
     * Get avatar attached to a profile with AJAX.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 5.1
     */
    public function loadAvatar()
    {
        // Only support JSON requests.
        if ($this->input->getWord('format', 'html') != 'json') {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $userid = $this->input->getInt('userid');
        $kuser  = KunenaFactory::getUser($userid);

        $avatar = new stdClass();

        // A user without an avatar, or whose file is gone: nothing to show and nothing to remove (the option of a default avatar is
        // gone since Kunena 6.4).
        if (!empty($kuser->avatar) && is_file(KPATH_MEDIA . '/avatars/' . $kuser->avatar)) {
            $avatar->name = $kuser->avatar;
            // With the time of the upload, as everywhere else: a new avatar has the name of the old one, and the browser showed the old picture.
            $avatar->path = Uri::root() . 'media/kunena/avatars/' . $kuser->avatar . ($kuser->timestamp ? '?' . (int) $kuser->timestamp : '');
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo json_encode($avatar);

        jexit();
    }

    /**
     * The pictures of one gallery of avatars (gallery_name, '' for the pictures directly in the folder of the galleries), for a
     * member: the value to save and the URL of each picture.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function galleryimages()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $name = $this->input->getString('gallery_name', '');
        $list = [];

        // No pictures when the gallery is off (the option "Use Avatars Gallery").
        if ($this->me->exists() && $this->config->allowAvatarGallery) {
            foreach (KunenaAvatarGalleryName::pictures(JPATH_ROOT . '/media/kunena/avatars/gallery', $name) as $picture) {
                $list[] = [
                    'value' => 'gallery/' . $picture,
                    'url'   => Uri::root() . 'media/kunena/avatars/gallery/' . implode('/', array_map(rawurlencode(...), explode('/', $picture))),
                ];
            }
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($list);

        jexit();
    }

    /**
     * Delete attachment(s) selected in user profile
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delfile()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        if (!empty($cid)) {
            $number = 0;

            foreach ($cid as $id) {
                $attachment = KunenaAttachmentHelper::get($id);
                $message    = $attachment->getMessage();

                if (!$attachment->isAuthorised('delete')) {
                    continue;
                }

                // A file which belongs to no message: only the file goes.
                if (!$message->exists()) {
                    if ($attachment->delete()) {
                        $number++;
                    }

                    continue;
                }

                // The file of a message is removed by who may edit the message (as in the editor): the rule of the file alone (its
                // uploader) let the author take it out of a post which he may edit no more (after the edit time, in a locked
                // topic, in read only mode).
                if (!$message->isAuthorised('edit')) {
                    continue;
                }

                // The chosen file: the message deletes it and counts it off the topic on save. (The list was [0, 1], the keys
                // of an array: the attachment 1 of the message went too.)
                $message->removeAttachments([$attachment->id]);

                $message_text = $attachment->removeBBCodeInMessage($message->message);

                if (!empty($message_text) && $attachment->inline) {
                    $message->message = $message_text;
                }

                // One which is refused does not stop the other ones.
                try {
                    if ($message->save()) {
                        $number++;
                    }
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }

            if ($number > 0) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_ATTACHMENTS_DELETE_SUCCESSFULLY', $number), 'success');
                $this->setRedirectBack();

                return;
            }
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ATTACHMENTS_DELETE_FAILED'), 'error');
            $this->setRedirectBack();

            return;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_ATTACHMENTS_NO_ATTACHMENTS_SELECTED'), 'error');
        $this->setRedirectBack();
    }

    /**
     * The users to mention in a new topic: the users whose name starts or contains the typed text (q), who may read the category.
     *
     * @param   KunenaUser  $me         The user who writes the topic.
     * @param   int[]       $ignoredBy  The users who ignore him.
     *
     * @since   Kunena 8.0
     */
    protected function searchUsersToMention($me, array $ignoredBy): array
    {
        $text = trim($this->input->getString('q', ''));
        $list = [];

        if ($text === '') {
            return $list;
        }

        $category = KunenaCategoryHelper::get($this->input->getInt('catid', 0));

        // The users are kept who may read the category of the form: with a category which the user himself may not read (a staff
        // category), the answer told him who reads it.
        if ($category->exists() && !$category->isAuthorised('read', $me)) {
            return $list;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__users', 'a'))
            ->where($db->quoteName('a.block') . ' = 0')
            ->where($db->quoteName('a.id') . ' <> ' . (int) $me->userid)
            ->where(KunenaUserName::getSearchCondition($text, 'a'))
            ->order($db->quoteName('a.username') . ' ASC')
            ->setLimit(30);

        // The Super Users are not in the list of the users when the forum hides them, as in the search of the mentions: their name, id
        // and avatar were given to any member who typed the first letters.
        if ($this->config->superAdminUserlist) {
            $query->where($db->quoteName('a.id') . ' NOT IN (SELECT ' . $db->quoteName('user_id') . ' FROM '
                . $db->quoteName('#__user_usergroup_map') . ' WHERE ' . $db->quoteName('group_id') . ' = 8)');
        }

        $ids = array_map(intval(...), $db->setQuery($query)->loadColumn());

        foreach (KunenaUserHelper::loadUsers($ids) as $found) {
            if (\count($list) >= 8) {
                break;
            }

            if (\in_array((int) $found->userid, $ignoredBy, true) || ($category->exists() && !$category->isAuthorised('read', $found))) {
                continue;
            }

            // The name as text: the scripts of the editors put it in as text, so an escaped name was shown and posted as
            // "Tom &amp; Jerry" (the JSON encodes it).
            $obj           = new stdClass();
            $obj->id       = $found->userid;
            $obj->userid   = $found->userid;
            $obj->avatar   = $found->getAvatarURL();
            $obj->username = $found->getName('', false);
            $list[]        = $obj;
        }

        return $list;
    }

    /**
     * Get the list of users to mentions in the topic by the given topicid
     *
     * @return  void
     *
     * @since   Kunena 6.3
     */
    public function getusersmentions()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $id = $this->input->getInt('topicid', 0);

        // Check if the user requesting it has made a post in the topic (a new topic has no users yet: the users are searched)
        $user = KunenaFactory::getUser();
        // The users of a topic are for the users who may read it (not only for those who wrote in it): a reply mentions them.
        $topic = KunenaTopicHelper::get($id);

        if (!$user->exists() || ($id > 0 && (!$topic->exists() || !$topic->isAuthorised('read', $user)))) {
            throw new RuntimeException(Text::_('Not allowed'), 403);
        }

        $userListMentions = [];

        // Users who ignore the user can not be mentioned by him.
        $ignoredBy = KunenaUserIgnore::getIgnoredBy((int) $user->userid);

        if ($id > 0) {
            $topicId = [0 => $id];

            $userIdsList = KunenaTopicUserHelper::getUserIds($topicId);

            $usersList = KunenaUserHelper::loadUsers($userIdsList);

            foreach ($usersList as $key => $user) {
                if (\in_array((int) $user->userid, $ignoredBy, true)) {
                    continue;
                }

                // The name as text (the editors put it in as text: an escaped name was posted as "Tom &amp; Jerry").
                $obj         = new stdClass();
                $obj->id     = $key;
                $obj->userid = $user->userid;
                $obj->avatar = $user->getAvatarURL();
                // The name which is shown of the user (username, real name or display name).
                $obj->username = $user->getName('', false);

                $userListMentions[] = $obj;
            }
        } else {
            $userListMentions = $this->searchUsersToMention($user, $ignoredBy);
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        $response = json_encode($userListMentions);

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($response);

        jexit();
    }

    /**
     * The popups for the user: the messages after the last one the browser has seen (see assets/js/notifications.js).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function notifications()
    {
        $answer = ['enabled' => false, 'cursor' => 0, 'items' => [], 'more' => 0];

        if ($this->me->exists() && KunenaPopupNotification::isEnabledFor((int) $this->me->userid)) {
            $answer = ['enabled' => true] + KunenaPopupNotification::get((int) $this->me->userid, $this->input->getInt('after', 0));
        }

        header('Content-type: application/json');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($answer);

        jexit();
    }

    /**
     * Get the list of users by autocomplete in the search form
     *
     * @return  void
     *
     * @since   Kunena 6.3
     */
    public function getusersmentionssearch()
    {
        $user = trim($this->input->getString('usersearch', ''));
        $row  = [];

        // Guests may search only when they are allowed to see the user list, and an empty search must not list every user.
        if (($this->me->exists() || $this->config->userlistAllowed) && $user !== '') {
            $db     = Factory::getContainer()->get('DatabaseDriver');
            $query  = $db->createQuery();
            // The user is found by any of his names, like in the list of the users. The names which start with the text come first, so
            // that the ten are not all names with it in the middle; then the column of the shown name (never the username of a forum
            // which hides it: its order told the usernames), and the names are put in order below.
            $sort = KunenaUserName::sortColumn();
            $query->select($db->quoteName('u.id'))
                ->from($db->quoteName('#__users', 'u'))
                ->where($db->quoteName('u.block') . ' = 0')
                ->where(KunenaUserName::getSearchCondition($user, 'u'))
                ->order('CASE WHEN ' . KunenaUserName::getSearchCondition($user, 'u', false, true) . ' THEN 0 ELSE 1 END')
                ->order($db->quoteName($sort ? 'u.' . $sort : 'u.id') . ' ASC')
                ->setLimit(10);

            // The Super Users are not in the list of the users when the forum hides them.
            if ($this->config->superAdminUserlist) {
                $query->where($db->quoteName('u.id') . ' NOT IN (SELECT ' . $db->quoteName('user_id') . ' FROM '
                    . $db->quoteName('#__user_usergroup_map') . ' WHERE ' . $db->quoteName('group_id') . ' = 8)');
            }

            $db->setQuery($query);

            // Only the name which the forum shows: the username is the name with which the user logs in, and the forum may keep
            // it for itself (when it shows the real names).
            $names = array_map(static fn ($id): string => KunenaUserHelper::get((int) $id)->getName('', false), (array) $db->loadColumn());

            foreach (KunenaUserName::orderSuggestions($names, $user) as $name) {
                $row[] = (object) ['name' => $name];
            }
        }

        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        //$response = [];

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($row);

        jexit();
    }

    /**
     * Put a user on the ignore list of the logged in user.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function ignore()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $me     = KunenaUserHelper::getMyself();
        $target = KunenaUserHelper::get($this->app->getInput()->getInt('userid', 0));

        try {
            if (!KunenaUserIgnore::canIgnore($me, $target)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_IGNORE_NOT_ALLOWED'), 'error');
            } elseif (KunenaUserIgnore::ignore($me, $target)) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_IGNORE_DONE', $target->getName()), 'success');
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * Take a user off the ignore list of the logged in user.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function unignore()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $me     = KunenaUserHelper::getMyself();
        $target = KunenaUserHelper::get($this->app->getInput()->getInt('userid', 0));

        try {
            if ($me->exists() && KunenaUserIgnore::unignore($me->userid, $target->userid)) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_IGNORE_REMOVED', $target->getName()), 'success');
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * Follow a user: the logged in user gets an e-mail when that user starts a new topic.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function follow()
    {
        // Not in read-only mode, as the karma: a request with a token changed the follows.
        if ($this->config->readOnly) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_WARNING_READONLY'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $me     = KunenaUserHelper::getMyself();
        $target = KunenaUserHelper::get($this->app->getInput()->getInt('userid', 0));

        try {
            if (!KunenaUserFollow::canFollow($me, $target)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_FOLLOW_NOT_ALLOWED'), 'error');
            } elseif (KunenaUserFollow::follow($me, $target)) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_FOLLOW_DONE', $target->getName()), 'success');
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * Stop following a user.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function unfollow()
    {
        // Not in read-only mode, as the karma: a request with a token changed the follows.
        if ($this->config->readOnly) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_WARNING_READONLY'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $me     = KunenaUserHelper::getMyself();
        $target = KunenaUserHelper::get($this->app->getInput()->getInt('userid', 0));

        try {
            if ($me->exists() && KunenaUserFollow::unfollow($me->userid, $target->userid)) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_FOLLOW_REMOVED', $target->getName()), 'success');
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }
}
