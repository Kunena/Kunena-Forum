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
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * Kunena Announcements Controller
 *
 * @since   Kunena 2.0
 */
class AnnouncementController extends KunenaController
{
    /**
     * The tasks which change the forum: refused in read-only mode (KunenaController::execute()).
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $readOnlyRefusedTasks = [
        'publish', 'unpublish', 'banner', 'delete', 'save',
    ];

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function none()
    {
        // "Go" of the list without a chosen action (its first option, "Choose action", is this task) shows the list again: it opened
        // the form of a new announcement, or of the last checked one. Old links of the announcements (task=none) open the form.
        if (strtoupper($this->input->getMethod()) === 'POST') {
            $this->setRedirectBack();

            return;
        }

        $this->edit();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function edit()
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        $announcement = KunenaAnnouncementHelper::get(array_pop($cid));

        $this->setRedirect($announcement->getUrl('edit', false));
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function publish()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        foreach ($cid as $id) {
            $announcement = KunenaAnnouncementHelper::get($id);
            $date_today   = Factory::getDate()->toSql();
            $nullDate     = '1000-01-01 00:00:00';

            // Skip announcements that are already published and currently active.
            if (
                $announcement->published == 1
                && ($announcement->publish_up == $nullDate || (string) $announcement->publish_up <= $date_today)
                && ($announcement->publish_down == $nullDate || (string) $announcement->publish_down > $date_today)
            ) {
                continue;
            }

            $announcement->published = 1;

            try {
                $announcement->tryAuthorise('edit');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                continue;
            }

            try {
                $saved = $announcement->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            if ($saved) {
                if ($this->config->logModeration) {
                    KunenaLog::log(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_ANNOUNCEMENT_PUBLISH, ['id' => $announcement->id]);
                }

                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_ANN_SUCCESS_PUBLISH', $this->escape($announcement->title)), 'success');
            }
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function unpublish()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        foreach ($cid as $id) {
            $announcement = KunenaAnnouncementHelper::get($id);

            // An announcement which is unpublished already is left as it is. The test compared the end of the announcement (a string)
            // with a date object, twice: an unpublished one with an end was skipped or saved again by chance, one without an end was
            // saved again and reported as unpublished.
            if ((int) $announcement->published === 0) {
                continue;
            }

            $announcement->published = 0;

            try {
                $announcement->tryAuthorise('edit');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                continue;
            }

            try {
                $saved = $announcement->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            if ($saved) {
                if ($this->config->logModeration) {
                    KunenaLog::log(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_ANNOUNCEMENT_UNPUBLISH, ['id' => $announcement->id]);
                }

                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_ANN_SUCCESS_UNPUBLISH', $this->escape($announcement->title)), 'success');
            }
        }

        $this->setRedirectBack();
    }

    /**
     * The announcement of the banner: an administrator chooses it in the list (the chosen one again goes back to the newest).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function banner()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if (!$this->me->isAdmin()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        $cid          = ArrayHelper::toInteger($this->input->get('cid', [], 'array'), []);
        $announcement = KunenaAnnouncementHelper::get(array_pop($cid));

        if (!$announcement->exists()) {
            $this->setRedirectBack();

            return;
        }

        $same = (int) $this->config->bannerAnnouncement === (int) $announcement->id;

        // Only an announcement which is published (and in its dates) can be the one of the banner.
        if (!$same && !KunenaAnnouncementHelper::isVisible((int) $announcement->id)) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_ANN_BANNER_NOT_VISIBLE', $this->escape($announcement->title)), 'warning');
            $this->setRedirectBack();

            return;
        }

        $this->config->bannerAnnouncement = $same ? 0 : (int) $announcement->id;
        $this->config->save();

        $this->app->enqueueMessage(
            $same ? Text::_('COM_KUNENA_ANN_BANNER_NEWEST') : Text::sprintf('COM_KUNENA_ANN_BANNER_SET', $this->escape($announcement->title)),
            'success',
        );
        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function delete()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $cid = $this->app->getInput()->get('cid', (array) $this->app->getInput()->getInt('id'), 'array');
        $cid = ArrayHelper::toInteger($cid);

        foreach ($cid as $id) {
            $announcement = KunenaAnnouncementHelper::get($id);

            try {
                $announcement->tryAuthorise('delete');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                continue;
            }

            try {
                $deleted = $announcement->delete();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            if ($deleted) {
                if ($this->config->logModeration) {
                    KunenaLog::log(
                        KunenaLog::TYPE_MODERATION,
                        KunenaLog::LOG_ANNOUNCEMENT_DELETE,
                        ['id' => $announcement->id],
                    );
                }

                $this->app->enqueueMessage(Text::_('COM_KUNENA_ANN_DELETED'), 'success');
            }
        }

        $this->setRedirect(KunenaAnnouncementHelper::getUrl('listing', false));
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function save()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $now                    = new Date();
        $fields                 = [];
        // The texts as they are written, as for a post: the BBCode of the texts and the title are escaped where they are shown. The
        // filter of a string took out everything which looks like HTML, so "[code]<?php ...[/code]", "a<b" or "&lt;" were lost.
        $raw                    = fn (string $name): string => \is_string($value = $this->app->getInput()->post->get($name, '', 'raw')) ? $value : '';
        $fields['title']        = trim($raw('title'));
        $fields['description']  = $raw('description');
        $fields['sdescription'] = $raw('sdescription');
        // The date and time fields of the browser send Y-m-dTH:i, in the time zone of the user: as Y-m-d H:i:s in UTC for the table
        // (null: empty or no date and time).
        $timezone               = (string) $this->app->getIdentity()->getParam('timezone', $this->app->get('offset', 'UTC'));
        $fields['created']      = KunenaDate::fromDateTimeLocal($this->app->getInput()->getString('created'), $timezone);
        $fields['publish_up']   = KunenaDate::fromDateTimeLocal($this->app->getInput()->getString('publish_up'), $timezone);
        $fields['publish_down'] = KunenaDate::fromDateTimeLocal($this->app->getInput()->getString('publish_down'), $timezone);
        // Yes or no, as the selects of the form: another number (published=200) was an error of the database, the announcement was
        // lost.
        $fields['published']    = $this->app->getInput()->getInt('published', 1) === 0 ? 0 : 1;
        $fields['showdate']     = $this->app->getInput()->getInt('showdate', 1) === 0 ? 0 : 1;

        $id           = $this->app->getInput()->getInt('id');
        $announcement = KunenaAnnouncementHelper::get($id);

        if ($fields['created'] == null) {
            $fields['created'] = $now->toSql();
        }

        if ($fields['publish_up'] == null) {
            $fields['publish_up'] = $now->toSql();
        }

        if ($fields['publish_down'] == null) {
            $fields['publish_down'] = '1000-01-01 00:00:00';
        }

        $announcement->bind($fields);

        try {
            $announcement->tryAuthorise($id ? 'edit' : 'create');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        try {
            $announcement->save();
        } catch (Exception $e) {
            // The form is shown again with what was typed.
            $this->app->setUserState('com_kunena.announcement.refused', ['id' => $id, 'fields' => $fields]);
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_MODERATION,
                $id ? KunenaLog::LOG_ANNOUNCEMENT_EDIT :
                    KunenaLog::LOG_ANNOUNCEMENT_CREATE,
                ['id' => $announcement->id],
            );
        }

        $this->app->enqueueMessage(Text::_($id ? 'COM_KUNENA_ANN_SUCCESS_EDIT' : 'COM_KUNENA_ANN_SUCCESS_ADD'), 'success');
        $this->setRedirect($announcement->getUrl('default', false));
    }
}
