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
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\CMS\User\UserHelper;
use Joomla\Event\DispatcherInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Http\Response;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Event\KunenaAfterProfileUpdateEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Image\KunenaImageHelper;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\Karma\KunenaKarmaHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Forum\Libraries\User\KunenaAvatarPath;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaMentionSearch;
use Kunena\Forum\Libraries\User\KunenaProfileEditPolicy;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserSocials;
use Kunena\Forum\Plugin\Kunena\Kunena\Helper\KunenaProfileKunena;
use RuntimeException;
use stdClass;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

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
     * @since   Kunena 7.1.4
     */
    protected array $readOnlyRefusedTasks = [
        'karmaup', 'karmadown', 'save', 'ban', 'status', 'statustext', 'upload', 'removeavatar', 'delfile',
    ];

    public $user;

    /**
     * @param   bool  $cachable   catchable
     * @param   bool  $urlparams  urlparams
     *
     * @return \Joomla\CMS\MVC\Controller\BaseController
     *
     * @since   Kunena 6.0
     * @throws \Exception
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

        if ($redirect && $this->app->getInput()->getCmd('format', 'html') == 'html') {
            $profileIntegration = KunenaFactory::getProfile();
            $layout             = $this->app->getInput()->getCmd('layout', 'default');

            if ($profileIntegration instanceof KunenaProfileKunena) {
                // Continue
            } elseif ($layout == 'default') {
                $url = $this->me->getUrl(false);
            } elseif ($layout == 'list') {
                $url = $profileIntegration->getUserListURL('', false);
            }

            if (!empty($url)) {
                $this->setRedirect($url);

                throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), '401');
            }
        }

        $layout = $this->app->getInput()->getCmd('layout', 'default');

        if ($layout == 'list') {
            if (!KunenaFactory::getConfig()->userlistAllowed && $this->app->getIdentity()->guest) {
                throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), '401');
            }
        }

        // Else the user does not exists.
        if (!$this->me) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_USER_UNKNOWN'), 404);
        }

        parent::display();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function search()
    {
        $model = $this->getModel('user');

        $uri = new Uri('index.php?option=com_kunena&view=user&layout=list');

        $state      = $model->getState();
        $search     = $state->get('list.search');
        $limitstart = $state->get('list.start');

        if ($search) {
            $uri->setVar('search', $search);
        }

        if ($limitstart) {
            $uri->setVar('limitstart', $search);
        }

        $this->setRedirect(KunenaRoute::_($uri, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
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
     * @throws  null
     * @since   Kunena 6.0
     */
    public function karmaup()
    {
        $this->karma(1);
    }

    /**
     * @param   integer  $karmaDelta  karma delta
     *
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    protected function karma($karmaDelta)
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // 14400 seconds = 6 hours
        $karma_delay = '14400';

        $userid = $this->app->getInput()->getInt('userid', 0);

        $target = KunenaFactory::getUser($userid);
        $karma = KunenaKarmaHelper::get($userid);

        if (!$this->config->showKarma || !$this->me->exists() || !$target->exists() || $karmaDelta == 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_ERROR_KARMA'), 'error');
            $this->setRedirectBack();

            return;
        }

        $now = Factory::getDate()->toUnix();

        // If the karma already exist check the time with the last karma given
        if ($karma->target_userid) {
            $lastKarmaTime = $karma->getLastTimeKarma();

            if (!$this->me->isModerator() && $now - $lastKarmaTime < $karma_delay) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_KARMA_WAIT'), 'warning');
                $this->setRedirectBack();

                return;
            }
        }

        if ($karmaDelta > 0) {
            if ($this->me->userid == $target->userid) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_KARMA_SELF_INCREASE'), 'warning');
                $karmaDelta = -10;
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_KARMA_INCREASED'), 'success');
            }
        } else {
            if ($this->me->userid == $target->userid) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_KARMA_SELF_DECREASE'), 'warning');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_KARMA_DECREASED'), 'success');
            }
        }

        $target->karma += $karmaDelta;

        // Save the user with the plus or minus karma given, in #__kunena_user remove karma_time
        try {
            $target->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $karma->userid = KunenaUserHelper::getMyself()->userid;
        $karma->target_userid = $userid;

        try {
            $karma->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // Activity integration
        $activity = KunenaFactory::getActivityIntegration();
        $activity->onAfterKarma($target->userid, $this->me->userid, $karmaDelta);
        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function karmadown()
    {
        $this->karma(-1);
    }

    /**
     * @return  array|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function save()
    {
        $return = null;
        $errors = 0;
        $userid = $this->app->getInput()->getInt('userid');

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

        // Who may change this profile: the user, a moderator (not for an administrator or a moderator, like banning), and for
        // the login of the Joomla account (name, email, user name, password) only somebody who may edit users in Joomla.
        // Without this a moderator of the forum could set a new password for a Super User and log in as that user.
        $target        = KunenaUserHelper::get((int) $this->user->id);
        $isSelf        = (int) $this->user->id === (int) $my->id;
        $actorIsSuper  = (bool) $my->authorise('core.admin');
        $targetIsSuper = (bool) $this->user->authorise('core.admin');

        if (
            !KunenaProfileEditPolicy::canEditProfile(
                $isSelf,
                $moderator,
                $actorIsSuper || KunenaUserHelper::getMyself()->isAdmin(),
                $targetIsSuper || $target->isAdmin(),
                $target->isModerator()
            )
        ) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_PROFILE_NOT_MODERATOR_RIGHT'), 403);
        }

        $mayEditAccount = KunenaProfileEditPolicy::canEditAccount(
            $isSelf,
            (bool) $my->authorise('core.edit', 'com_users'),
            $actorIsSuper,
            $targetIsSuper
        );

        if ($mayEditAccount) {
            $success = $this->saveUser();
        } else {
            // The fields of the Joomla account are not changed, the Kunena profile below is.
            $success = true;

            if ($this->app->getInput()->post->get('password', '', 'raw') !== '') {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NOT_MODERATOR_RIGHT'), 'warning');
            }
        }

        if (!$success) {
            $errors++;
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_ACCOUNT_NOT_SAVED'), 'error');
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
                $this->user
            );
        }

        if ($return) {
            return $return;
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

        if (ComponentHelper::getParams('com_users')->get('change_login_name', 1)) {
            $allow[] = 'username';
        }

        // Clean request
        $post           = $this->app->getInput()->post->getArray();
        $post_password  = $this->app->getInput()->post->get('password', '', 'raw');
        $post_password2 = $this->app->getInput()->post->get('password2', '', 'raw');

        if (empty($post_password) || empty($post_password2)) {
            unset($post['password'], $post['password2']);
        } else {
            // If we have parameters from com_users, use those instead.
            // Some of these may be empty for legacy reasons.
            $params = ComponentHelper::getParams('com_users');

            // Do a password safety check.
            if ($post_password != $post_password2) {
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
                $meterp            = $params->get('meter');
                $thresholdp        = $params->get('threshold');

                empty($minimumLengthp) ?: $minimumLength = (int) $minimumLengthp;
                empty($minimumIntegersp) ?: $minimumIntegers = (int) $minimumIntegersp;
                empty($minimumSymbolsp) ?: $minimumSymbols = (int) $minimumSymbolsp;
                empty($minimumUppercasep) ?: $minimumUppercase = (int) $minimumUppercasep;
            }

            // If the field is empty and not required, the field is valid.
            $valueLength = \strlen($value);

            // Load language file of com_users component
            $this->app->getLanguage()->load('com_users');

            // We set a maximum length to prevent abuse since it is unfiltered.
            if ($valueLength > 4096) {
                $this->app->enqueueMessage(Text::_('COM_USERS_MSG_PASSWORD_TOO_LONG'), 'error');
            }

            // We don't allow white space inside passwords
            $valueTrim = trim($value);

            // Set a variable to check if any errors are made in password
            $validPassword = true;

            if (\strlen($valueTrim) != $valueLength) {
                $this->app->enqueueMessage(
                    Text::_('COM_USERS_MSG_SPACES_IN_PASSWORD'),
                    'error'
                );

                $validPassword = false;
            }

            // Minimum number of integers required
            if (!empty($minimumIntegers)) {
                $nInts = preg_match_all('/[0-9]/', $value, $imatch);

                if ($nInts < $minimumIntegers) {
                    $this->app->enqueueMessage(
                        Text::plural('COM_USERS_MSG_NOT_ENOUGH_INTEGERS_N', $minimumIntegers),
                        'error'
                    );

                    $validPassword = false;
                }
            }

            // Minimum number of symbols required
            if (!empty($minimumSymbols)) {
                $nsymbols = preg_match_all('[\W]', $value, $smatch);

                if ($nsymbols < $minimumSymbols) {
                    $this->app->enqueueMessage(
                        Text::plural('COM_USERS_MSG_NOT_ENOUGH_SYMBOLS_N', $minimumSymbols),
                        'error'
                    );

                    $validPassword = false;
                }
            }

            // Minimum number of upper case ASCII characters required
            if (!empty($minimumUppercase)) {
                $nUppercase = preg_match_all('/[A-Z]/', $value, $umatch);

                if ($nUppercase < $minimumUppercase) {
                    $this->app->enqueueMessage(
                        Text::plural('COM_USERS_MSG_NOT_ENOUGH_UPPERCASE_LETTERS_N', $minimumUppercase),
                        'error'
                    );

                    $validPassword = false;
                }
            }

            // Minimum length option
            if (!empty($minimumLength)) {
                if (\strlen((string) $value) < $minimumLength) {
                    $this->app->enqueueMessage(
                        Text::plural('COM_USERS_MSG_PASSWORD_TOO_SHORT_N', $minimumLength),
                        'error'
                    );

                    $validPassword = false;
                }
            }

            // If valid has violated any rules above return false.
            if (!$validPassword) {
                return false;
            }
        }

        $post = array_intersect_key($post, array_flip($allow));

        if (empty($post)) {
            return true;
        }

        $username = $this->user->get('username');
        $user     = new User($this->user->id);

        // Bind the form fields to the user table and save.
        try {
            $user->bind($post);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        try {
            $saved = $user->save(true);
        } catch (Exception $e) {
            $saved = false;
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        // A new password ends the other sessions of the user, as the profile of Joomla does: a session which another person had (a
        // stolen cookie, a shared computer) stayed logged in.
        if ($saved && !empty($post['password'])) {
            UserHelper::destroyUserSessions((int) $user->id, true);
        }

        // Reload the user.
        if (KunenaUserHelper::getMyself()->userid == $this->user->id) {
            $this->user->load($this->user->id);
            $session = $this->app->getSession();
            $session->set('user', $this->user);

            // Update session if username has been changed
            // TODO : the table session isn't able to be loaded with that
            /* if ($username && $username != $this->user->username)
            {
                $table = Table::getInstance('session', 'JTable');
                $table->load($session->getId());

                $table->username = $this->user->username;
                $table->store();
            }*/
        }

        return true;
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function saveProfile()
    {
        $input  = $this->app->getInput();
        $method = $input->getMethod();
        // The user which save() has checked, not the userid of the request once more.
        $user   = KunenaFactory::getUser((int) $this->user->id);

        if ($this->config->signature) {
            $signature = $input->$method->get('signature', '', 'raw');

            if (!$this->me->checkUserAllowedLinksImages() && $signature != $user->signature) {
                // Never more than the greatest value of the option maxSig (config.xml) goes through the patterns: the time of some
                // of them grows with the square of the length, and a request can send a text of any length.
                $signature = mb_substr($signature, 0, 9999);

                // Every tag of a link, an image or an e-mail address, in any case and also without a value, then every address
                // with a scheme (as for a post): an image of an IP address or of a domain in other letters stayed.
                $signature = preg_replace('/\[(url|img|email)\b[^\]]*\].*?\[\/\1\s*\]/isu', '', $signature);
                $signature = preg_replace('#(?:https?|ftp)://\S+#iu', '', $signature);
                $signature = preg_replace('/\[url=([^\]]*)\](.*?)\[\/url\]/su', '', $signature);
                $signature = preg_replace('/\[img=([^\]]*)\](.*?)\[\/img\]/su', '', $signature);

                // When the bbcode urls and images are removed just remove the others links. An address without a scheme is looked for
                // at the start of a run of its characters only: it is found there, or nowhere in the run.
                $signature = preg_replace('/(https?:\/\/|(?<![\da-z\.-]))([\da-z\.-]+)\.([a-z\.]{2,6})([\/\w \.-]*)(#?[\w \.-]*)(\??[\w \.-]*)(\=?[\w \.-]*)/i', '', $signature);

                $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_SAVED_WITHOUT_LINKS_IMAGES'), 'success');
            }

            $user->signature = $signature;
        }

        // Save values entered by user for the social 
        $socials = KunenaUserSocials::getInstance($user->userid);

        foreach ($socials as $key => $social) {
            if ($input->$method->get('social' . $key, '', 'string') !== null) {
                $socials->$key->value = $input->$method->get('social' . $key, '', 'string');
            }
        }

        $socials->save();

        $user->personalText = $input->$method->get('personalText', '', 'string');
        $birthdate          = $input->$method->get('birthdate', '', 'string');

        if ($birthdate) {
            if ($birthdate == '11/30/-0001') {
                $birthdate = '1901/01/01';
            }

            $date = Factory::getDate($birthdate);

            $birthdate = $date->format('Y-m-d');
        }

        if ($birthdate == null) {
            $birthdate = '1000-01-01';
        }

        $user->birthdate = $birthdate;
        $user->location  = trim($input->$method->get('location', '', 'string'));
        $user->gender    = $input->$method->get('gender', 0, 'int');

        $user->websitename = $input->$method->get('websitename', '', 'string');
        $user->websiteurl  = $input->$method->get('websiteurl', '', 'string');

        // Save avatar from gallery
        $avatar_gallery = $input->$method->get('avatar_gallery', '', 'string');

        // Only a picture of the avatar gallery may be chosen. The value is a path which is later used to read, resize and
        // delete files, so it is not taken from the request as it is (no ../, nothing outside the gallery, and not the
        // uploaded picture of another user).
        if (!empty($avatar_gallery) && KunenaAvatarPath::isGallery($avatar_gallery)) {
            $galleryFile = KunenaAvatarPath::getPath(KPATH_MEDIA . '/avatars', $avatar_gallery);

            if ($galleryFile !== null && is_file($galleryFile)) {
                $user->avatar = $avatar_gallery;
            }
        }
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function saveSettings()
    {
        // The user which save() has checked, not the userid of the request once more.
        $this->user = KunenaFactory::getUser((int) $this->user->id);

        if ($this->app->getInput()->get('hidemail', null) === null) {
            return;
        }

        $this->user->ordering            = $this->app->getInput()->getInt('messageordering', 0);
        $this->user->hideEmail           = $this->app->getInput()->getInt('hidemail', 1);
        $this->user->showOnline          = $this->app->getInput()->getInt('showonline', 1);
        $this->user->canSubscribe        = $this->app->getInput()->getInt('cansubscribe', -1);
        $this->user->userListtime        = $this->app->getInput()->getInt('userlisttime', -2);
        $this->user->displayAgeBirthdate = $this->app->getInput()->getInt('displayagebirthdate', 1);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @throws  null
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
        $reason_private = $this->app->getInput()->getString('reason_private', '');
        $reason_public  = $this->app->getInput()->getString('reason_public', '');
        $comment        = $this->app->getInput()->getString('comment', '');

        $banDelPosts     = $this->app->getInput()->getString('bandelposts', '');
        $banDelPostsPerm = $this->app->getInput()->getString('bandelpostsperm', '');
        $DelAvatar       = $this->app->getInput()->getString('delavatar', '');
        $DelSignature    = $this->app->getInput()->getString('delsignature', '');
        $DelProfileInfo  = $this->app->getInput()->getString('delprofileinfo', '');

        $delban = $this->app->getInput()->getString('delban', '');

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

        if ($banlevel) {
            if ($ban->isEnabled()) {
                $this->app->logout($user->userid);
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

        try {
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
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
                        ],
                    ],
                    null,
                    null,
                    $user
                );

                KunenaUserHelper::recountBanned();
            }

            if ($this->config->sendMailUserBanned) {
                $this->sendMailWhenUserBannedAndUnbanned($user, $ban);
            }

            $this->app->enqueueMessage($message, 'success');
        }

        if (!empty($DelAvatar) || !empty($DelProfileInfo)) {
            $avatar_deleted = '';

            // Delete avatar from file system: only the picture which this user has uploaded, never a gallery picture, the
            // picture of somebody else, or a path which leaves the folder with the avatars.
            $avatarFile = KunenaAvatarPath::isUploadOf($user->avatar, (int) $user->userid)
                ? KunenaAvatarPath::getPath(JPATH_ROOT . '/media/kunena/avatars', $user->avatar)
                : null;

            if ($avatarFile !== null && is_file($avatarFile)) {
                File::delete($avatarFile);
                $avatar_deleted = Text::_('COM_KUNENA_MODERATE_DELETED_BAD_AVATAR_FILESYSTEM');
            }

            $user->avatar = '';
            $user->save();
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_AVATAR') . $avatar_deleted, 'success');
        }

        if (!empty($DelProfileInfo)) {
            $user->personalText = '';
            $user->birthdate    = '1000-01-01';
            $user->location     = '';
            $user->gender       = 0;

            $user->websitename = '';
            $user->websiteurl  = '';
            $user->signature   = '';

            // Empty socials value in the user profile if they are filled
            $socials = KunenaUserSocials::getInstance($user->userid);

            foreach ($socials as $key => $social) {
                if (isset($social->value)) {
                    $socials->$key->value = '';
                }
            }

            $socials->save();

            $user->save();
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_PROFILEINFO'), 'success');
        } elseif (!empty($DelSignature)) {
            $user->signature = '';
            $user->save();
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_SIGNATURE'), 'success');
        }

        if (!empty($banDelPosts)) {
            $params = ['starttime' => '-1', 'nolimit' => -1, 'user' => $user->userid, 'mode' => 'unapproved'];

            list($total, $messages) = KunenaMessageHelper::getLatestMessages(false, 0, 0, $params);

            $parmas_recent = ['starttime' => '-1', 'nolimit' => -1, 'user' => $user->userid];

            list($total, $messages_recent) = KunenaMessageHelper::getLatestMessages(false, 0, 0, $parmas_recent);

            $messages = array_merge($messages_recent, $messages);

            foreach ($messages as $mes) {
                $mes->publish(KunenaForum::DELETED);
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_BAD_MESSAGES'), 'success');
        }

        if (!empty($banDelPostsPerm)) {
            $params = ['starttime' => '-1', 'nolimit' => -1, 'user' => $user->userid, 'mode' => 'unapproved'];

            list($total, $messages) = KunenaMessageHelper::getLatestMessages(false, 0, 0, $params);

            $parmas_recent = ['starttime' => '-1', 'nolimit' => -1, 'user' => $user->userid];

            list($total, $messages_recent) = KunenaMessageHelper::getLatestMessages(false, 0, 0, $parmas_recent);

            $messages = array_merge($messages_recent, $messages);

            $refused = '';

            foreach ($messages as $mes) {
                // The right to it, as the button of a post asks: with "Allow moderators to permdelete" off a moderator deleted all the
                // posts of a user for ever here.
                try {
                    $mes->tryAuthorise('permdelete');
                } catch (Exception $e) {
                    $refused = $e->getMessage();

                    continue;
                }

                $mes->delete();
            }

            if ($refused !== '') {
                $this->app->enqueueMessage($refused, 'error');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_DELETED_PERM_BAD_MESSAGES'), 'success');
            }
        }

        $this->setRedirect($user->getUrl(false));
    }

    // Internal functions:

    /**
     * Send a mail to the user when he is banned or unbanned
     *
     * @param   KunenaUser   $user
     * @param   KunenaBan    $ban
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 7.0.0
     */
    protected function sendMailWhenUserBannedAndUnbanned(KunenaUser $user, $ban)
    {
        if ($ban->isEnabled()) {
            $mailTitle =  Text::_('COM_KUNENA_USER_BANNED_MAIL_TITLE');
            $mailBody = $this->config->mailBodyUserBanned;
        } else {
            $mailTitle = Text::_('COM_KUNENA_USER_UNBANNED_MAIL_TITLE');
            $mailBody = $this->config->mailBodyUserUnBanned;
        }

        // Create email to notify the user which has been unbanned.
        $mailnamesender  = !empty($this->config->emailSenderName) ? MailHelper::cleanAddress($this->config->emailSenderName) : MailHelper::cleanAddress($this->config->boardTitle);
        $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
        $mail->setSubject($mailTitle);
        $mail->setSender([$this->config->email, $mailnamesender]);
        $mail->setBody($mailBody);
        KunenaEmail::send($mail, [$user->email]);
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

        // TODO: remove this query by getting the ip of user by an another way
        $query = $this->db->createQuery();
        $query
            ->select($this->db->quoteName(['ip']))
            ->from($this->db->quoteName('#__kunena_messages'))
            ->where($this->db->quoteName('userid') . ' = ' . $this->db->quote($userid))
            ->group($this->db->quoteName('ip'))
            ->order('time DESC');

        $this->db->setQuery($query, 0, 1);
        $ip = $this->db->loadResult();

        if (!empty($ip)) {
            $data                     = [];
            $data['username']         = $spammer->username;
            $data['ip']               = $ip;
            $data['email']            = $spammer->email;
            $data['stopForumSpamKey'] = $this->config->stopForumSpamKey;
            $data['evidence']         = $evidence;

            try {
                $result = KunenaUserHelper::storeCheckStopforumspam($data, 'add');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                return false;
            }

            if ($result instanceof Response && $result->getStatusCode() === 200) {
                // Report accepted. There is no need to display the reason
                $this->app->enqueueMessage(Text::_('COM_KUNENA_STOPFORUMSPAM_REPORT_SUCCESS'), 'success');

                return true;
            } else {
                // Report failed or refused
                $reason = '';

                if ($result instanceof Response) {
                    if (preg_match('/<p\b[^>]*>(.*?)<\/p>/is', (string) $result->getBody(), $reasons)) {
                        $reason = trim(strip_tags($reasons[1]));
                    }

                    if ($reason === '') {
                        $reason = 'HTTP ' . $result->getStatusCode();
                    }
                } else {
                    $reason = 'No response received';
                }

                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_STOPFORUMSPAM_REPORT_FAILED', $reason), 'error');

                return false;
            }
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_STOPFORUMSPAM_REPORT_NO_IP_GIVEN'), 'error');
        }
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
     * @throws  null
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

        $username  = $input->$method->get('username', '', 'USERNAME');
        $password  = $input->$method->get('password', '', 'RAW');
        $remember  = $this->input->getBool('rememberme', false);
        $secretkey = $input->$method->get('secretkey', '', 'RAW');

        $login = KunenaLogin::getInstance();
        $error = $login->loginUser($username, $password, $remember, $secretkey);

        // Get the return url from the request and validate that it is internal.
        $return = base64_decode($input->post->get('return', '', 'BASE64'));

        if (!$error && $return && Uri::isInternal($return)) {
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
     * @throws  null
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

            if ($return && Uri::isInternal($return)) {
                // Redirect the user.
                $this->setRedirect(Route::_($return, false));

                return;
            }
        }

        $this->setRedirectBack();
    }

    /**
     * Save online status for user
     *
     * @return  void
     *
     * @throws  Exception
     * @throws  null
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
        $me     = KunenaUserHelper::getMyself();

        if (!$this->mayEditStatus($me)) {
            return;
        }

        $me->status = $status;

        try {
            $me->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if ($me->save()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_STATUS_SAVED'), 'success');
        }

        $this->setRedirectBack();
    }

    /**
     * The status follows the rule of the profile: a guest or a banned member may not change it (the text is shown with his posts).
     *
     * @param   KunenaUser  $me  The current user.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    private function mayEditStatus(KunenaUser $me): bool
    {
        $refused = $me->tryAuthorise('edit', null, false);

        if (!$refused) {
            return true;
        }

        $this->app->enqueueMessage($refused->getMessage(), 'error');
        $this->setRedirectBack();

        return false;
    }

    /**
     * Set online status text for user
     *
     * @return  void
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function statusText()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $status_text = $this->app->getInput()->post->getString('status_text', '');
        $me          = KunenaUserHelper::getMyself();

        if (!$this->mayEditStatus($me)) {
            return;
        }

        $me->status_text = $status_text;

        try {
            $me->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        if ($me->save()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_STATUS_SAVED'), 'success');
        }

        $this->setRedirectBack();
    }

    /**
     * Upload avatar with AJAX.
     *
     * @return  void
     *
     * @throws  null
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

        $identity = Factory::getApplication()->getIdentity();

        if ($identity->guest || !$identity->id) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $user = KunenaFactory::getUser($identity->id);

        if (!$user->exists()) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $upload = KunenaUpload::getInstance();

        // We are converting all exceptions into JSON.
        try {
            // The rule of the profile: a banned member may not change it.
            $user->tryAuthorise('edit');

            $caption = $this->input->getString('caption');
            $options = [
                'filename'   => $this->input->getString('filename'),
                'size'       => $this->input->getInt('size'),
                'mime'       => $this->input->getString('mime'),
                'hash'       => $this->input->getString('hash'),
                'chunkStart' => $this->input->getInt('chunkStart', 0),
                'chunkEnd'   => $this->input->getInt('chunkEnd', 0),
                'image_type' => 'avatar',
            ];

            // Upload!
            $this->config->avatarTypes = strtolower($this->config->avatarTypes);
            $upload->addExtensions(explode(',', $this->config->avatarTypes));
            $response = (object) $upload->ajaxUpload($options);

            if (!empty($response->completed)) {
                // The avatar has to be an image which can be loaded into memory: a few kilobytes of PNG can describe billions of
                // pixels, and resizing that ends every page which shows the avatar with a fatal error. Checked before the old
                // avatar is deleted, so a refused file changes nothing.
                $uploadFile = $upload->getProtectedFile();

                try {
                    KunenaImageHelper::assertSafeFile($uploadFile);
                } catch (Exception $refused) {
                    @unlink($uploadFile);

                    throw $refused;
                }

                $this->deleteOldAvatars($user);

                // We have it all, lets update the avatar in user table
                list($basename, $extension) = $upload->splitFilename();

                File::copy($uploadFile, KPATH_MEDIA . '/avatars/users/avatar' . $user->userid . '.' . $extension);

                // The upload is finished: its temporary file would count as an unfinished one.
                @unlink($uploadFile);

                KunenaPath::setPermissions(KPATH_MEDIA . '/avatars/users/avatar' . $user->userid . '.' . $extension);

                // Save in the table \Kunena\Forum\Libraries\User\KunenaUser
                $kuser            = $user;
                $kuser->avatar    = 'users/avatar' . $user->userid . '.' . $extension;
                $kuser->timestamp = round(microtime(true));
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
     * Delete previoulsy uploaded avatars from filesystem
     * 
     * @param   KunenaUser   $user   KunenaUser object
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function deleteOldAvatars(KunenaUser $user)
    {
        if (!$user->exists()) {
            throw new RuntimeException('Delete avatar cannot be done, user not exist');
        }

        // Only the picture which this user has uploaded is deleted (users/avatar<id>.<ext>). The value of the avatar is
        // data of the user, so a path with ../ or the file of another user must never reach File::delete().
        if (!empty($user->avatar) && KunenaAvatarPath::isUploadOf($user->avatar, (int) $user->userid)) {
            // Delete old uploaded avatars:
            if (is_dir(KPATH_MEDIA . '/avatars/resized')) {
                $deletelist = Folder::folders(KPATH_MEDIA . '/avatars/resized', '.', false, true);

                foreach ($deletelist as $delete) {
                    $resized = KunenaAvatarPath::getPath($delete, $user->avatar);

                    if ($resized !== null && is_file($resized)) {
                        File::delete($resized);
                    }
                }
            }

            $original = KunenaAvatarPath::getPath(KPATH_MEDIA . '/avatars', $user->avatar);

            if ($original !== null && is_file($original)) {
                File::delete($original);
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

        $success = [];
        $joomlaUserId = Factory::getApplication()->getIdentity()->id;
        $kuser        = KunenaFactory::getUser($joomlaUserId);

        if (
            KunenaUserHelper::getMyself()->userid == $kuser->userid || KunenaUserHelper::getMyself()->isAdmin()
            || KunenaUserHelper::getMyself()->isModerator()
        ) {
            $this->deleteOldAvatars($kuser);

            // Save in the table \Kunena\Forum\Libraries\User\KunenaUser
            $kuser->avatar = '';
            $success       = $kuser->save();
        } else {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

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

        $avatar       = new stdClass();
        $avatar->name = $kuser->avatar;

        if (!empty($kuser->avatar)) {
            $avatar->path = Uri::root() . 'media/kunena/avatars/' . $kuser->avatar;
        } else {
            $avatar->path = Uri::root() . 'media/kunena/avatars/' . $this->config->defaultAvatar;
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

                // Only an attachment which exists and which the user may delete; nothing is changed for any other.
                if (!$attachment->exists() || !$attachment->isAuthorised('delete')) {
                    continue;
                }

                $message = $attachment->getMessage();
                $topic   = $message->getTopic();

                if (!$attachment->delete()) {
                    continue;
                }

                // An attachment which was never added to a message (an upload that was not posted) has no message and no topic to
                // update: saving the empty message would create a topic and a message that do not exist.
                if ($message->exists()) {
                    $message_text = $attachment->removeBBCodeInMessage($message->message);

                    if (!empty($message_text) && $attachment->inline) {
                        $message->message = $message_text;
                        $message->save();
                    }

                    if ($topic->exists() && $topic->attachments > 0) {
                        $topic->attachments = $topic->attachments - 1;
                        $topic->save(false);
                    }
                }

                $number++;
            }

            if ($number > 0) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_ATTACHMENTS_DELETE_SUCCESSFULLY', $number), 'success');
                $this->setRedirectBack();

                return;
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_ATTACHMENTS_DELETE_FAILED'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_ATTACHMENTS_NO_ATTACHMENTS_SELECTED'), 'error');
        $this->setRedirectBack();
    }

    /**
     * Get the list of users to mentions in the topic by the given topicid
     * 
     * @since   Kunena 6.3
     */
    public function getusersmentions()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }
        
        $id = $this->input->getInt('topicid', 0);
        
        // Check if the user requesting it has made a post in the topic
        $user = KunenaFactory::getUser();
        $topic = KunenaTopicHelper::get($id)->getUserTopic($user->userid);
        
        if (!$topic->exists()) {
            throw new RuntimeException(Text::_('Not allowed'), 403);
        }
        
        $userListMentions = [];

        if ($id > 0) {
            $topicId = [0 => $id];

            $userIdsList = KunenaTopicUserHelper::getUserIds($topicId);

            $usersList = KunenaUserHelper::loadUsers($userIdsList);

            foreach ($usersList as $key => $user) {
                $obj = new stdClass();
                $obj->id = $key;
                $obj->userid = $user->userid;
                $obj->avatar = $user->getAvatarURL();
                if ($this->config->username) {
                    $obj->username = $this->escape($user->username);
                } else {
                    $obj->username = $this->escape($user->name);
                }

                $userListMentions[] = $obj;
            }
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
     * Get the list of users by autocomplete in the search form
     *
     * @since   Kunena 6.3
     */
    public function getusersmentionssearch()
    {
        $row    = [];
        $status = 200;
        $term   = KunenaMentionSearch::normaliseTerm($this->input->getString('usersearch', ''));

        if (!$this->me->exists()) {
            // Only members search for members (the script of the form shows nothing on a 403).
            $status = 403;
        } elseif ($term !== null) {
            $useUsername = (bool) $this->config->username;
            $column      = $useUsername ? 'username' : 'name';

            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select($db->quoteName(['name', 'username']))
                ->from($db->quoteName('#__users'))
                // The word the member typed is the start of the name that is shown; the account must be active.
                ->where($db->quoteName($column) . ' LIKE ' . $db->quote($db->escape($term, true) . '%'))
                ->where($db->quoteName('block') . ' = 0')
                ->where('(' . $db->quoteName('activation') . ' = ' . $db->quote('') . ' OR ' . $db->quoteName('activation') . ' = ' . $db->quote('0') . ')')
                ->order($db->quoteName($column) . ' ASC')
                ->setLimit(KunenaMentionSearch::LIMIT);
            $db->setQuery($query);

            // Nothing but the name that the forum shows for a member.
            $row = KunenaMentionSearch::formatResults((array) $db->loadObjectList(), $useUsername);
        }

        http_response_code($status);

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
}
