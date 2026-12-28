<?php

/**
 * Kunena System Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      System
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\System\Kunena\Extension;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Application\AfterRouteEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent as ModelAfterSaveEvent;
use Joomla\CMS\Event\Model\BeforeSaveEvent as ModelBeforeSaveEvent;
use Joomla\CMS\Event\User\AfterDeleteEvent;
use Joomla\CMS\Event\User\AfterLoginEvent;
use Joomla\CMS\Event\User\AfterSaveEvent;
use Joomla\CMS\Event\User\BeforeSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
use Joomla\Http\Http;
use Joomla\Registry\Registry;
use Joomla\Utilities\IpHelper;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageReporters;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;
use RuntimeException;

/**
 * Class Kunena
 *
 * @since   Kunena 6.0
 */
class Kunena extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /**
     * Load language file for front-end translations
     *
     * @var boolean
     */
    protected $autoloadLanguage = \true;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * The array keys are event names and the value can be:
     *
     *  - The method name to call (priority defaults to 0)
     *  - An array composed of the method name to call and the priority
     *
     * @return  array
     * @since   Kunena 7.0.0
     */
    public static function getSubscribedEvents(): array
    {
        $app     = Factory::getApplication();
        // The profile of a new user and the clean-up of a deleted one, whichever application saves or deletes him: a user deleted
        // through the web services (the API) kept all his data of the forum.
        $mapping = [
            'onUserAfterSave'   => 'onUserAfterSave',
            'onUserAfterDelete' => 'onUserAfterDelete',
        ];

        if ($app->isClient('site') || $app->isClient('administrator')) {
            $mapping['onUserAfterLogin'] = 'onUserAfterLogin';

            if ($app->isClient('site')) {
                // Only allowed in the frontend
                $mapping['onUserBeforeSave'] = 'onUserBeforeSave';
            } elseif ($app->isClient('administrator')) {
                // Only allowed in the backend
                $mapping['onExtensionBeforeSave'] = 'onExtensionBeforeSave';
                $mapping['onExtensionAfterSave']  = 'onExtensionAfterSave';
                $mapping['onAfterRoute']          = 'onAfterRoute';
                $mapping['onAfterRender']         = 'onAfterRender';
            }
        }

        return $mapping;
    }

    /**
     * Method is called before user data is stored in the database
     *
     * @param   BeforeSaveEvent  $event  The event, carrying the old user data, the new user data and whether the user is new.
     *
     * @return  void
     *
     * @since   7.0.0
     * @throws  Exception when listed on stopforumspam
     */
    public function onUserBeforeSave(BeforeSaveEvent $event): void
    {
        $isNew = $event->getIsNew();

        if (!$isNew) {
            // User is already registered, no need to check
            return;
        }

        // The registrations of the site only: an administrator who creates a user (the backend, the web services, the command line)
        // was checked with his own address, so an administrator on a listed address could create no user, and a user whom he chose
        // to create was refused for his e-mail.
        if (!$this->getApplication()->isClient('site')) {
            return;
        }

        if (!KunenaConfig::getInstance()->stopForumSpamNewUserCheck) {
            // Checking of new user is disabled
            return;
        }

        // Check that the terms is checked if required ie only in registration from frontend.
        $data              = $event->getData();
        $query['username'] = $data['username'];
        $query['email']    = $data['email'];
        $query['ip']       = IpHelper::getIp();

        if ($query['ip'] === '::1' || $query['ip'] === '127.0.0.1') {
            // Local Host
            unset($query['ip']);
        }

        $http    = new Http();
        $request = 'https://api.stopforumspam.org/api?' . http_build_query($query) . '&json';

        try {
            $response = $http->get($request, [], 5);
        } catch (RuntimeException) {
            // The service cannot be reached: do not block the registration because of it.
            return;
        }

        if ($response->getStatusCode() == '200') {
            // The query has worked
            $result = json_decode($response->getBody());

            if ($result && $result->success) {
                if (($result->username->appears ?? false) || ($result->email->appears ?? false) || ($result->ip->appears ?? false)) {
                    $this->loadLanguage('plg_system_kunena.sys');
                    throw new Exception(Text::_('PLG_SYSTEM_KUNENA_STOPFORUMSPAMLISTED'), 400);
                }
            }
        }
    }

    /**
     * Method is called after a successful save of the user data
     *
     * @param   AfterSaveEvent  $event  The event instance
     *
     * @return  void
     * @since   2.2.0
     */
    public function onUserAfterSave(AfterSaveEvent $event): void
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return;
        }

        $user    = $event->getUser();
        $isNew   = $event->getIsNew();
        $success = $event->getSavingResult();

        // Don't continue if the user wasn't stored successfully
        if (!$success) {
            return;
        }

        if ($isNew && \intval($user['id'])) {
            $kuser = KunenaFactory::getUser(\intval($user['id']));
            $kuser->save();

            return;
        }

        // Another name, or blocked: the statistics kept the old name (or the link to a blocked spammer) as the latest member until their time ended.
        KunenaLayoutCache::clear();

        // The language which the user (or an administrator) chose in Joomla: the forum stored it only at the login, so the mails of
        // the subscriptions stayed in the old language until the next login (and for ever for a user who does not log in again).
        $params   = json_decode((string) ($user['params'] ?? ''));
        $language = \is_object($params) ? (string) ($params->language ?? '') : '';

        // Also back to the default language (an empty language in the parameters): the forum kept the old one, and the mails stayed
        // in it. Parameters without the language (a save which has none) change nothing.
        if (\is_object($params) && property_exists($params, 'language') && \intval($user['id'] ?? 0) > 0) {
            $kuser = KunenaFactory::getUser(\intval($user['id']));

            if ($kuser->exists() && (string) $kuser->language !== $language) {
                $kuser->language = $language;
                $kuser->save();
            }
        }
    }

    /**
     * Save the language of the user in the table users of Kunena
     *
     * @param   AfterLoginEvent  $event  The event instance
     * @return  void
     * @since   Kunena 7.0.0
     */
    public function onUserAfterLogin(AfterLoginEvent $event): void
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return;
        }

        if (!($this->getApplication()->isClient('site'))) {
            return;
        }

        $options         = $event->getOptions();
        $kuser           = KunenaFactory::getUser(\intval($options['user']->id));
        $kuser->language = $this->getUserDefaultLanguage($options['user']->params);

        $kuser->save();
    }

    /**
     * A user who is deleted in Joomla loses his data of the forum too: the profile row (signature, personal text, location,
     * birthdate, website), the avatar files and his subscriptions, follows, ignores, read marks and bans. Without this the data
     * stayed behind (only a deletion through the users page of Kunena removed the profile row).
     *
     * @param   AfterDeleteEvent  $event  The event.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function onUserAfterDelete(AfterDeleteEvent $event): void
    {
        // Also while the forum is disabled (maintenance, an update): nothing removes his data afterwards.
        if (
            !$event->getDeletingResult()
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return;
        }

        $userid = (int) ($event->getUser()['id'] ?? 0);

        if ($userid < 1) {
            return;
        }

        $db = $this->getDatabase();

        // The topics which he rated: their rating is stored, and kept his ratings after they are deleted below.
        $rated = KunenaRateHelper::topicsRatedBy($userid);

        // His votes are taken off the polls before his rows of the voters are deleted below.
        KunenaPollHelper::takeOffVotesOf($userid);

        // The versions which he made of the posts of other users (a moderator who corrected them) stay in their history, without
        // his id, as the plugin of the privacy keeps them: they were deleted below, and the history of those posts lost them. The
        // versions of his own posts go with the rest of his data.
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_messages_history', 'h'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('h.message_id'))
            ->set($db->quoteName('h.edited_by') . ' = 0')
            ->where($db->quoteName('h.edited_by') . ' = ' . $userid)
            ->where($db->quoteName('m.userid') . ' <> ' . $userid);
        $db->setQuery($query)->execute();

        // A ban with an IP address stays as the ban of that address (without the user): the delete of the account took the ban of the
        // address of the spammer with it. Diagnostics keeps those rows too (it removes only the bans of gone users without an address).
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_users_banned'))
            ->set($db->quoteName('userid') . ' = NULL')
            ->where($db->quoteName('userid') . ' = ' . $userid)
            ->where($db->quoteName('ip') . ' IS NOT NULL')
            ->where($db->quoteName('ip') . " <> ''");
        $db->setQuery($query)->execute();

        foreach (
            [
                '#__kunena_users'            => ['userid'],
                '#__kunena_user_categories'  => ['user_id'],
                '#__kunena_user_topics'      => ['user_id'],
                '#__kunena_user_read'        => ['user_id'],
                '#__kunena_user_follow'      => ['user_id', 'followed_id'],
                '#__kunena_user_ignore'      => ['user_id', 'ignored_id'],
                '#__kunena_users_banned'     => ['userid'],
                '#__kunena_rate'             => ['userid'],
                '#__kunena_reactions'        => ['user_id'],
                '#__kunena_messages_history' => ['edited_by'],
                '#__kunena_digest'           => ['user_id'],
                '#__kunena_bookmarks'        => ['user_id'],
                '#__kunena_warnings'         => ['user_id'],
                '#__kunena_drafts'           => ['user_id'],
                '#__kunena_sessions'         => ['userid'],
                // The karma he gave and the karma he got (Diagnostics lists both as rows of a user who is gone).
                '#__kunena_karma'            => ['userid', 'target_userid'],
                '#__kunena_polls_users'      => ['userid'],
                '#__kunena_private_user_map' => ['user_id'],
                '#__kunena_inbox_blocks'     => ['user_id', 'blocked_id'],
                '#__kunena_thankyou'         => ['userid'],
                '#__kunena_thankyou_rewards' => ['user_id'],
            ] as $table => $fields
        ) {
            foreach ($fields as $field) {
                try {
                    $query = $db->createQuery()
                        ->delete($db->quoteName($table))
                        ->where($db->quoteName($field) . ' = ' . $userid);
                    $db->setQuery($query)->execute();
                } catch (Exception) {
                    // A table of a plugin which is not installed: nothing to delete there.
                }
            }
        }

        KunenaRateHelper::recountTopics($rated);

        // His id in the lists of who reported a message (plugin Kunena - Reports) stayed.
        KunenaMessageReporters::forget($userid);

        // The thanks he gave are deleted above: the posts counted them without naming him, and the users he thanked kept them in
        // their count. The thanks to his posts, which stay, are kept.
        KunenaMessageThankyouHelper::recount();

        // His inbox (plugin Kunena - Inbox): every message and notification of his side is deleted as if he deleted it himself, so
        // a message stays for the other user until he deletes it too, and the files go with the messages which are removed.
        $inbox = 'Kunena\\Forum\\Plugin\\Kunena\\Inbox\\Helper\\InboxHelper';

        if (class_exists($inbox)) {
            try {
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__kunena_inbox'))
                    ->where('(' . $db->quoteName('user_id') . ' = ' . $userid . ' OR ' . $db->quoteName('sender_id') . ' = ' . $userid . ')');
                $inbox::delete($userid, array_map('intval', (array) $db->setQuery($query)->loadColumn()));
            } catch (Exception) {
                // The inbox is not installed.
            }
        }

        // The avatar files of the user.
        foreach (glob(JPATH_ROOT . '/media/kunena/avatars/users/avatar' . $userid . '.*') ?: [] as $file) {
            @unlink($file);
        }

        foreach (glob(JPATH_ROOT . '/media/kunena/avatars/resized/size*/users/avatar' . $userid . '.*') ?: [] as $file) {
            @unlink($file);
        }

        // The copies of the widgets: the deleted user stayed the latest member of the statistics, and in who is online, until
        // their time ended (the rows are deleted here directly, not by the save or the delete of an object of the forum).
        KunenaLayoutCache::clear();
    }

    /**
     * Get the user language defined in his Joomla! profile
     *
     * @param string $params
     * @return string
     * @since   Kunena 7.0.0
     */
    protected function getUserDefaultLanguage($params)
    {
        $userParams = json_decode($params);

        if (!empty($userParams->language)) {
            $language = $userParams->language;
        } else {
            $language = Factory::getApplication()->getLanguage()->getTag();
        }

        return $language;
    }

    /**
     * The options page of Joomla for Kunena (Global Configuration > Kunena) opens the configuration of Kunena: the same options,
     * with its sections and its search. The save of Joomla's page did not write the history of the settings either.
     *
     * @param   AfterRouteEvent  $event  The event.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function onAfterRoute(AfterRouteEvent $event): void
    {
        $app   = $event->getApplication();
        $input = $app->getInput();

        // Only the page itself: a task (the save of a form which was still open) goes to Joomla with its data.
        if (
            $input->getCmd('option') !== 'com_config'
            || $input->getCmd('view') !== 'component'
            || strtolower($input->getCmd('component', '')) !== 'com_kunena'
            || $input->getCmd('task', '') !== ''
            || $input->getMethod() !== 'GET'
        ) {
            return;
        }

        // Who may change the options but not open Kunena keeps the page of Joomla. A guest gets the login, then comes back here.
        if (!$app->getIdentity()?->authorise('core.manage', 'com_kunena') || !ComponentHelper::isEnabled('com_kunena')) {
            return;
        }

        $app->redirect('index.php?option=com_kunena&view=config');
    }

    /**
     * The configuration form saves only its own fields: the badges (they have their own view) are kept.
     *
     * @param   ModelBeforeSaveEvent  $event  The event, carrying the table of the extension.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function onExtensionBeforeSave(ModelBeforeSaveEvent $event): void
    {
        $table = $event->getItem();

        if ($event->getContext() !== 'com_config.component' || !isset($table->element, $table->type) || $table->element !== 'com_kunena' || $table->type !== 'component') {
            return;
        }

        $params = new Registry($table->params);

        // The badges and the social websites have their own view: the configuration form does not have them.
        foreach (['badges', 'socials', 'rankgroups'] as $own) {
            if (!$params->exists($own)) {
                $value = ComponentHelper::getParams('com_kunena')->get($own);

                if ($value) {
                    $params->set($own, $value);
                }
            }
        }

        $table->params = $params->toString();
    }

    /**
     * Method is called when an extension is being saved
     *
     * @param   ModelAfterSaveEvent $event  The event instance.
     *
     * @return  void
     *
     * @since   3.9.0
     */
    public function onExtensionAfterSave(ModelAfterSaveEvent $event): void
    {
        $context = $event->getContext();
        $table   = $event->getItem();

        if ($context === 'com_config.component' && $table->type === 'component' && $table->element === 'com_kunena') {
            // We need to clear the cache for com_kunena configuration
            KunenaConfig::getInstance()->reset();
        }
    }

    /**
     * On the Database page of the Joomla installer a development site (a git checkout) shows a warning that the version of
     * Kunena does not match the version of its manifest, because the manifest has the placeholder of the source. The placeholder
     * is only in a development site, and Kunena ignores it, so that warning is taken out of the page.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function onAfterRender(): void
    {
        $app   = Factory::getApplication();
        $input = $app->getInput();

        if ($input->getCmd('option') !== 'com_installer' || $input->getCmd('view') !== 'database') {
            return;
        }

        $body = $app->getBody();

        if ($body === '' || !str_contains($body, self::placeholder())) {
            return;
        }

        $app->setBody($this->hidePlaceholderWarning(
            $body,
            static fn (int $count): string => Text::plural('COM_INSTALLER_MSG_DATABASE_ERRORS', $count),
            Text::_('COM_INSTALLER_MSG_DATABASE_CORE_ERRORS'),
            Text::_('COM_INSTALLER_MSG_DATABASE_CORE_OK')
        ));
    }

    /**
     * The placeholder of the version in the source, written in two parts so that the build does not replace it.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private static function placeholder(): string
    {
        return '@' . 'kunenaversion' . '@';
    }

    /**
     * Takes the warning about the placeholder out of the rows of the Database page: the line of the list, one problem less in the
     * badge and in the list (no problems turns the badge green), and the message above the page when no problem is left.
     *
     * @param   string    $html       The page.
     * @param   callable  $plural     Gives the text of the badge for a number of problems (the strings of Joomla).
     * @param   string    $errorsText The message above the page when there are problems.
     * @param   string    $okText     The message above the page when there are none.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public function hidePlaceholderWarning(string $html, callable $plural, string $errorsText, string $okText): string
    {
        $placeholder = preg_quote(self::placeholder(), '#');
        $line        = '#<li>(?:(?!</li>).)*<strong>' . $placeholder . '</strong>(?:(?!</li>).)*</li>#s';
        $changed     = false;

        $html = preg_replace_callback(
            '#<tr class="row\d+">.*?</tr>#s',
            function (array $match) use ($line, $plural, &$changed): string {
                $row = $match[0];

                if (!preg_match($line, $row)) {
                    return $row;
                }

                $changed = true;
                $row     = (string) preg_replace($line, '', $row, 1);

                // The text of the badge says how many problems there were: one less now.
                if (preg_match('#(<span class="badge bg-)(warning|danger|success)(" tabindex="0">\s*)([^<]*?)(\s*</span>)#', $row, $badge)) {
                    $old = trim($badge[4]);

                    for ($count = 1; $count <= 20; $count++) {
                        if ($plural($count) !== $old) {
                            continue;
                        }

                        $new   = $plural($count - 1);
                        $class = $count === 1 ? 'success' : $badge[2];
                        $row   = str_replace($badge[0], $badge[1] . $class . $badge[3] . $new . $badge[5], $row);
                        $row   = str_replace('<strong>' . $old . '</strong>', '<strong>' . $new . '</strong>', $row);

                        break;
                    }
                }

                return $row;
            },
            $html
        ) ?? $html;

        // The message above the page counts the problems of all extensions: when none is left it says so.
        if ($changed && !preg_match('#<span class="badge bg-(?:warning|danger)"#', $html)) {
            foreach ([0, JSON_UNESCAPED_SLASHES] as $flags) {
                $html = str_replace(
                    '{"warning":[' . json_encode($errorsText, $flags) . ']}',
                    '{"info":[' . json_encode($okText, $flags) . ']}',
                    $html
                );
            }
        }

        return $html;
    }
}
