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

namespace Kunena\Forum\Administrator\Controller\Tools;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Event\KunenaBeforeDeleteSocialsEvent;
use Kunena\Forum\Libraries\Event\KunenaBeforeModifySocialsEvent;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Install\KunenaModelInstall;
use Kunena\Forum\Libraries\Menu\KunenaMenuFix;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaDatabaseTables;
use Kunena\Forum\Libraries\Tools\KunenaRecountProgress;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserSocials;
use StdClass;

/**
 * The tools which repair the database: the counters, the menu, the old languages and the fields of the socials. A part of the
 * ToolsController.
 *
 * @psalm-require-extends FormController
 *
 * @since   Kunena 8.0
 */
trait ToolsRepairTrait
{
    /**
     * Begin category recount.
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function recount(): void
    {
        $ajax = $this->input->getWord('format', 'html') == 'json';

        if (!Session::checkToken()) {
            $this->setResponse(
                [
                    'success' => false,
                    'header'  => 'An Error Occurred',
                    'message' => 'Please see more details below.',
                    'error'   => Text::_('COM_KUNENA_ERROR_TOKEN'),
                ],
                $ajax
            );
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // What is ticked in the form: a recount which was not finished (the page was closed, or a step ended in an error) went on with its own
        // choices instead. The next steps of this one are asked for by doRecount().
        $state         = new StdClass();
        $state->step   = 0;
        $state->start  = 0;
        $state->reload = 0;

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('MAX(thread)')->from('#__kunena_messages');
        $db->setQuery($query);

        // The highest id of a topic: the batches of the topics go up to it.
        $state->maxId = (int) $db->loadResult();

        $state->topics     = $this->input->getBool('topics', false);
        $state->usertopics = $this->input->getBool('usertopics', false);
        $state->categories = $this->input->getBool('categories', false);
        $state->users      = $this->input->getBool('users', false);
        $state->polls      = $this->input->getBool('polls', false);

        $this->app->setUserState('com_kunena.admin.recount', $state);

        $msg = Text::_('COM_KUNENA_AJAX_INIT');

        $token    = Session::getFormToken() . '=1';
        $redirect = KunenaRoute::_("{$this->baseurl}&task=tools.doRecount&i={$state->reload}&{$token}", false);
        $this->setResponse(
            [
                'success' => true,
                'status'  => $this->recountStatus($state),
                'header'  => Text::_('COM_KUNENA_AJAX_RECOUNT_WAIT'),
                'message' => $msg,
                'href'    => $redirect,
            ],
            $ajax
        );
    }

    /**
     * Set proper response for both AJAX and traditional calls.
     *
     * @param   array  $response  response
     * @param   bool   $ajax      ajax
     *
     * @return  void
     *
     * @since   Kunena 2.0
     */
    protected function setResponse(array $response, bool $ajax): void
    {
        if (!$ajax) {
            if (!empty($response['error'])) {
                $this->setMessage($response['error'], 'error');
            }

            if (!empty($response['href'])) {
                $this->setRedirect($response['href']);
            }
        } else {
            while (@ob_end_clean()) {
            }

            header('Content-type: application/json');
            // JSON with its content type: the browser does not show it as HTML (psalm.xml, TaintedHtml).
            echo json_encode($response);
            flush();
            jexit();
        }
    }

    /**
     * Perform recount on statistics in smaller chunks.
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function doRecount(): void
    {
        $ajax = $this->input->getWord('format', 'html') == 'json';

        if (!Session::checkToken('request')) {
            $this->setResponse(
                [
                    'success' => false,
                    'header'  => Text::_('COM_KUNENA_AJAX_ERROR'),
                    'message' => Text::_('COM_KUNENA_AJAX_DETAILS_BELOW'),
                    'error'   => Text::_('COM_KUNENA_ERROR_TOKEN'),
                ],
                $ajax
            );
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $state = $this->app->getUserState('com_kunena.admin.recount', null);

        if ($state === null) {
            // The recount has not been started (or it has already finished): nothing to continue.
            $this->setResponse(
                [
                    'success' => false,
                    'header'  => Text::_('COM_KUNENA_AJAX_ERROR'),
                    'message' => Text::_('COM_KUNENA_AJAX_DETAILS_BELOW'),
                    'error'   => Text::_('COM_KUNENA_AJAX_ERROR'),
                ],
                $ajax
            );
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // The message of the last step which ran: a step which is off sets none.
        $msg = '';

        try {
            $this->checkTimeout();

            while (1) {
                // The topics of a batch: from the start to the end, both included: the next batch starts after it.
                $end = KunenaRecountProgress::batchEnd((int) $state->start);

                switch ($state->step) {
                    case 0:
                        if ($state->topics) {
                            // Update topic statistics
                            KunenaAttachmentHelper::cleanup();
                            KunenaTopicHelper::recount(false, $state->start, $end);
                            $state->start = $end + 1;
                            $msg          = Text::sprintf(
                                'COM_KUNENA_ADMIN_RECOUNT_TOPICS_X',
                                round(min(100 * $state->start / ($state->maxId + 1), 100)) . '%'
                            );
                        }
                        break;
                    case 1:
                        if ($state->usertopics) {
                            // Update user's topic statistics
                            KunenaTopicUserHelper::recount(false, $state->start, $end);
                            $state->start = $end + 1;
                            $msg          = Text::sprintf(
                                'COM_KUNENA_ADMIN_RECOUNT_USERTOPICS_X',
                                round(min(100 * $state->start / ($state->maxId + 1), 100)) . '%'
                            );
                        }
                        break;
                    case 2:
                        if ($state->categories) {
                            // Update category statistics
                            KunenaCategoryHelper::recountBatch();
                            KunenaCategoryHelper::fixAliases();
                            $msg = Text::sprintf('COM_KUNENA_ADMIN_RECOUNT_CATEGORIES_X', '100%');
                        }
                        break;
                    case 3:
                        if ($state->users) {
                            // Update user statistics
                            KunenaMessageThankyouHelper::recountThankyou();
                            KunenaUserHelper::recount();
                            KunenaUserHelper::recountPostsNull();
                            $msg = Text::sprintf('COM_KUNENA_ADMIN_RECOUNT_USERS_X', '100%');
                        }
                        break;
                    case 4:
                        if ($state->polls) {
                            // Update user statistics
                            KunenaPollHelper::recount();
                            $msg = Text::sprintf('COM_KUNENA_ADMIN_RECOUNT_POLLS_X', '100%');
                        }
                        break;
                    default:
                        $header = Text::_('COM_KUNENA_RECOUNTFORUMS_DONE');
                        $msg    = Text::_('COM_KUNENA_AJAX_REQUESTED_RECOUNTED');
                        $this->app->setUserState('com_kunena.admin.recount', null);
                        $this->setResponse(
                            [
                                'success' => true,
                                'status'  => '100%',
                                'header'  => $header,
                                'message' => $msg,
                            ],
                            $ajax
                        );
                        $this->setRedirect(KunenaRoute::_($this->baseurl, false), $header);

                        return;
                }

                if (!$state->start || $state->start > $state->maxId) {
                    $state->step++;
                    $state->start = 0;
                }

                if ($this->checkTimeout()) {
                    break;
                }
            }

            $state->reload++;
            $this->app->setUserState('com_kunena.admin.recount', $state);
        } catch (Exception $e) {
            $this->app->setUserState('com_kunena.admin.recount', null);

            if (!$ajax) {
                throw $e;
            }

            $this->setResponse(
                [
                    'success' => false,
                    'status'  => $this->recountStatus($state),
                    'header'  => Text::_('COM_KUNENA_AJAX_ERROR'),
                    'message' => Text::_('COM_KUNENA_AJAX_DETAILS_BELOW'),
                    'error'   => $e->getMessage(),
                ],
                true
            );
        }

        $token    = Session::getFormToken() . '=1';
        $redirect = KunenaRoute::_("{$this->baseurl}&task=tools.doRecount&i={$state->reload}&{$token}", false);
        $this->setResponse(
            [
                'success' => true,
                'status'  => $this->recountStatus($state),
                'header'  => Text::_('COM_KUNENA_AJAX_RECOUNT_WAIT'),
                'message' => $msg,
                'href'    => $redirect,
            ],
            $ajax
        );
    }

    /**
     * The progress of the recount, over the steps which were chosen.
     *
     * @param   object  $state  The state of the recount.
     *
     * @return  string  "42.5%".
     *
     * @since   Kunena 8.0
     */
    private function recountStatus(object $state): string
    {
        $chosen = [];

        foreach (KunenaRecountProgress::STEPS as $step) {
            $chosen[$step] = !empty($state->{$step});
        }

        return KunenaRecountProgress::percent($chosen, (int) $state->step, (int) $state->start, (int) $state->maxId) . '%';
    }

    /**
     * Check timeout
     *
     * @param   bool  $stop  stop
     *
     * @return  boolean
     *
     * @since   Kunena 2.0
     */
    protected function checkTimeout($stop = false): bool
    {
        static $start = null;

        if ($stop) {
            $start = 0;
        }

        $time = microtime(true);

        if ($start === null) {
            $start = $time;

            return false;
        }

        if ($time - $start < 14) {
            return false;
        }

        return true;
    }

    /**
     * Trash Menu
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function trashMenu(): void
    {
        // The menu of the forum is deleted and made new: not for a request without the token of the form (a link or a picture
        // with this address which an administrator opens).
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // A tool which changes the whole forum: for the administrators of the forum, as the newer tools (toolAllowed()). The
        // token alone was asked, so a manager of the backend without that right ran it.
        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $installer = new KunenaModelInstall();

        // The old menu is still there: nothing was made new, and the page said that the menu was created.
        if ($installer->deleteMenu()) {
            $installer->createMenu();

            $this->app->enqueueMessage(Text::_('COM_KUNENA_MENU_CREATED'), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Repairs the menu items of the forum which still have the link of an old version.
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function fixLegacy(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // A tool which changes the whole forum: for the administrators of the forum, as the newer tools (toolAllowed()). The
        // token alone was asked, so a manager of the backend without that right ran it.
        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $legacy = KunenaMenuFix::getLegacy();
        $errors = KunenaMenuFix::fixLegacy();

        if ($errors) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_MENU_FIXED_LEGACY_FAILED', $errors[0]), 'error');
        } else {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_MENU_FIXED_LEGACY', \count($legacy)), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Set up column language in case the updates has failed
     *
     * @return  void
     *
     * @since   Kunena 7.0.2
     *
     * @throws  Exception
     */
    public function setupcolumnlanguage(): void
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');

        $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . " LIKE 'language';";
        $db->setQuery($query);
        $columnLanguage = $db->loadResult();

        if (!$columnLanguage) {
            $query = 'ALTER TABLE ' . $db->quoteName('#__kunena_users') . ' ADD `language` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER `ip`';
            $db->setQuery($query);

            // A failure is told, and not "created": the error was printed into the redirect, where nobody saw it.
            try {
                $db->execute();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_COLUMN_LANGUAGE_HAS_BEEN_CREATED'), 'message');
            $this->app->redirect(KunenaRoute::_($this->baseurl, false));
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_COLUMN_LANGUAGE_EXIST_ALREADY_NOTHING_TO_DO'), 'message');
        $this->app->redirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Set up socials in case the updates has failed
     *
     * @return  void
     *
     * @since   Kunena 7.0.2
     *
     * @throws  Exception
     */
    public function setupsocials(): void
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');

        $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . " LIKE 'socials';";
        $db->setQuery($query);
        $columnSocials = $db->loadResult();

        if (!$columnSocials) {
            // Create the column socials
            $query = 'ALTER TABLE ' . $db->quoteName('#__kunena_users') . ' ADD `socials` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER `ip`';
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (Exception $e) {
                // Nothing goes on without the new column: with the PDO driver the errors of the import were caught, the old columns were
                // removed all the same, and the social websites of every user were lost (mysqli: an error page).
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            // Move values of old socials columns to the JSON in column socials
            $listOldSocialsColumns = ['userid', 'facebook', 'myspace', 'linkedin', 'linkedin_company', 'digg', 'skype', 'yim', 'google', 'github', 'microsoft', 'blogspot', 'flickr', 'bebo', 'instagram', 'qqsocial', 'qzone', 'weibo', 'wechat',
                'vk', 'telegram', 'apple', 'vimeo', 'whatsapp', 'youtube', 'ok', 'pinterest', 'reddit', 'icq'];

            // Check if column twitter exist to import value from it just in case
            $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . ' LIKE ' . $db->quote('twitter');
            $db->setQuery($query);
            $columnTwitter = $db->loadResult();

            if ($columnTwitter) {
                $listOldSocialsColumns[] = 'twitter';
            }

            // Check if column x_social exist to import value from it just in case
            $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . ' LIKE ' . $db->quote('x_social');
            $db->setQuery($query);
            $columnX_social = $db->loadResult();

            if ($columnX_social) {
                $listOldSocialsColumns[] = 'x_social';
            }

            // Check if column bsky_app exist to import value from it just in case
            $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . ' LIKE ' . $db->quote('bsky_app');
            $db->setQuery($query);
            $columnBsky = $db->loadResult();

            if ($columnBsky) {
                $listOldSocialsColumns[] = 'bsky_app';
            }

            // Check if column bluesky_app exist to import value from it just in case
            $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . ' LIKE ' . $db->quote('bluesky_app');
            $db->setQuery($query);
            $columnBluesky = $db->loadResult();

            if ($columnBluesky) {
                $listOldSocialsColumns[] = 'bluesky_app';
            }

            // Check if column delicious exist to import value from it just in case
            $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . ' LIKE ' . $db->quote('delicious');
            $db->setQuery($query);
            $columnDelicious = $db->loadResult();

            if ($columnDelicious) {
                $listOldSocialsColumns[] = 'delicious';
            }

            // Only the columns which this forum has: the import stopped at a missing one, and the next run found the new column and said
            // that there is nothing to do.
            $listOldSocialsColumns          = array_values(array_intersect($listOldSocialsColumns, array_keys($db->getTableColumns('#__kunena_users'))));
            $listOldSocialsColumnsForImport = array_diff($listOldSocialsColumns, ['icq']);

            // The social websites of every user go into the column socials through the object of the socials, as the update to 6.4
            // moves them. The JSON was written by hand without escaping (a value with a quote made the column no JSON), only for the
            // users who were never banned (the others lost their socials with the old columns, removed below), and the column
            // twitter was read as $value->twiter. Two websites have a new name: the value of the new name goes first.
            $renamed = ['twitter' => 'x_social', 'bsky_app' => 'bluesky_app'];
            $limit   = 100;
            $offset  = 0;

            do {
                $query = $db->createQuery()
                    ->select($db->quoteName($listOldSocialsColumnsForImport))
                    ->from($db->quoteName('#__kunena_users'))
                    ->order($db->quoteName('userid'))
                    ->setLimit($limit, $offset);
                $rows = (array) $db->setQuery($query)->loadObjectList();

                foreach ($rows as $row) {
                    $socials = KunenaUserSocials::getInstance((int) $row->userid, false);

                    foreach (get_object_vars($row) as $column => $value) {
                        $key = $renamed[$column] ?? $column;

                        if ($column === 'userid' || (string) $value === '' || !isset($socials->$key) || (isset($renamed[$column]) && !empty($row->$key))) {
                            continue;
                        }

                        $socials->$key->value = (string) $value;
                    }

                    if (!$socials->save()) {
                        // The old columns were removed all the same, and the social websites of this user were lost. Without the new column
                        // the next run begins again.
                        $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kunena_users') . ' DROP ' . $db->quoteName('socials'))->execute();
                        $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                        return;
                    }
                }

                $offset += $limit;
            } while (\count($rows) === $limit);

            // Check if column socialshare exist to remove the column
            $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . ' LIKE ' . $db->quote('socialshare');
            $db->setQuery($query);
            $columnSocialshare = $db->loadResult();

            if ($columnSocialshare) {
                $listOldSocialsColumns[] = 'socialshare';
            }

            // Remove old socials columns
            foreach ($listOldSocialsColumns as $column) {
                if ($column != 'userid') {
                    $query = "SHOW COLUMNS FROM " . $db->quoteName('#__kunena_users') . " LIKE '{$column}';";
                    $db->setQuery($query);
                    $column = $db->loadResult();

                    if ($column) {
                        $query = 'ALTER TABLE ' . $db->quoteName('#__kunena_users') . ' DROP ' . $db->quoteName($column) . ';';
                        $db->setQuery($query);
                        $db->execute();
                    }
                }
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_HAS_BEEN_CREATED_AND_SOCIAL_DATA_IMPORTED'), 'message');
            $this->app->redirect(KunenaRoute::_($this->baseurl, false));
        } else {
            // Socials already set up: still remove leftover legacy columns which are never imported
            foreach (['icq'] as $column) {
                $query = 'SHOW COLUMNS FROM ' . $db->quoteName('#__kunena_users') . ' LIKE ' . $db->quote($column);
                $db->setQuery($query);

                if ($db->loadResult()) {
                    $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kunena_users') . ' DROP ' . $db->quoteName($column));
                    $db->execute();
                }
            }
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_ALREADY_EXISTS_NOTHING_TO_DO'), 'message');
            $this->app->redirect(KunenaRoute::_($this->baseurl, false));
        }
    }

    /**
     * Method to call the plugin modifysocials to send to it the data of socials to change
     *
     * @return  void
     *
     * @since   Kunena 7.1.0
     *
     * @throws  Exception
     */
    public function modifysocials()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->app->redirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!PluginHelper::isEnabled('system', 'modifysocials')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_PLUGIN_MODIFYSOCIALS_PLUGIN_NOT_ENABLED'), 'message');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $name       = $this->input->getString('name');
        $profileURL = $this->input->getString('profileurl', '##VALUE##');
        $noURL      = $this->input->getInt('nourl', 0);
        $fa         = $this->input->getString('fa');

        $socials = ['name' => $name, 'profileURL' => $profileURL, 'noURL' => $noURL, 'fa' => $fa];

        $dispatcher = Factory::getApplication()->getDispatcher();
        PluginHelper::importPlugin('modifysocials');

        $result = $dispatcher->dispatch(
            'onKunenaBeforeModifySocials',
            new KunenaBeforeModifySocialsEvent(
                'onKunenaBeforeModifySocials',
                [
                    'socials' => $socials,
                ]
            )
        )->getArgument('result', []);

        // The answer of the plugin is its own text (a change, or why it could not make it: a language file which is not
        // writable...): it is the message. It came after "saved successfully" whatever it said, which was also shown when no
        // plugin answered at all.
        if (!$dispatcher->getListeners('onKunenaBeforeModifySocials')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_PLUGIN_MODIFYSOCIALS_PLUGIN_NOT_ENABLED'), 'error');
        } elseif (!empty($result[0])) {
            $this->app->enqueueMessage($result[0], 'message');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_HAS_BEEN_CHANGED'), 'message');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to call the plugin modifysocials to handle the deletion of socials network selected by the user
     *
     * @return  void
     *
     * @since   Kunena 7.1.0
     *
     * @throws  Exception
     */
    public function deletesocials()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->app->redirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!PluginHelper::isEnabled('system', 'modifysocials')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_PLUGIN_MODIFYSOCIALS_PLUGIN_NOT_ENABLED'), 'message');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $socialsToDelete = $this->input->get('socials', [], 'array');

        $socials = ['socialsToDelete' => $socialsToDelete];

        $dispatcher = Factory::getApplication()->getDispatcher();
        PluginHelper::importPlugin('modifysocials');

        $result = $dispatcher->dispatch(
            'onKunenaBeforeDeleteSocials',
            new KunenaBeforeDeleteSocialsEvent(
                'onKunenaBeforeDeleteSocials',
                [
                    'socials' => $socials,
                ]
            )
        )->getArgument('result', []);

        // The answer of the plugin is its own text (a change, or why it could not make it: a language file which is not
        // writable...): it is the message. It came after "saved successfully" whatever it said, which was also shown when no
        // plugin answered at all.
        if (!$dispatcher->getListeners('onKunenaBeforeDeleteSocials')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_PLUGIN_MODIFYSOCIALS_PLUGIN_NOT_ENABLED'), 'error');
        } elseif (!empty($result[0])) {
            $this->app->enqueueMessage($result[0], 'message');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SOCIALS_SELECTED_HAS_BEEN_DELETED'), 'message');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Optimizes or analyzes the chosen tables (tool "Database tables").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function databaseTables(): void
    {
        if (!$this->toolAllowed('databasetables')) {
            return;
        }

        $operation = $this->input->post->getCmd('operation') === 'analyze' ? 'analyze' : 'optimize';
        $results   = KunenaDatabaseTables::runOnSite($operation, (array) $this->input->post->get('tables', [], 'array'));

        if (!$results) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_TABLES_NONE_CHOSEN'), 'warning');

            return;
        }

        // Not the tables which the database refused: they were counted as done.
        $done = \count(array_filter(array_column($results, 'ok')));

        if ($done) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TABLES_N_' . strtoupper($operation), $done), 'success');
        }

        foreach ($results as $table => ['ok' => $ok, 'message' => $message]) {
            if (!$ok || !\in_array(strtolower($message), ['ok', 'table is already up to date'], true)) {
                $this->app->enqueueMessage($this->escapeText($table . ': ' . $message), $ok ? 'info' : 'error');
            }
        }
    }
}
