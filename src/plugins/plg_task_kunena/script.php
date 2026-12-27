<?php

/**
 * Kunena Plugin
 *
 * @package        Kunena.Plugins
 * @subpackage     Task
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Adapter\ComponentAdapter;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Component\Scheduler\Administrator\Extension\SchedulerComponent;
use Joomla\Component\Scheduler\Administrator\Model\TaskModel;
use Joomla\Database\Exception\ExecutionFailureException;

/**
 * Kunena package installer script.
 *
 * @since Kunena 6.0
 */
class plgTaskKunenaInstallerScript extends InstallerScript // phpcs:ignore PSR1.Classes.ClassDeclaration.MissingNamespace, Squiz.Classes.ValidClassName.NotPascalCase
{
    /**
     * The extension name. This should be set in the installer script.
     *
     * @var    string
     * @since  7.0.0
     */
    protected $extension = 'plg_task_kunena';

    /**
     * The version which is updated.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected string $previousVersion = '0';

    /**
     * Function called before extension installation/update/removal procedure commences
     *
     * @param   string            $type    The type of change (install, update or discover_install, not uninstall)
     * @param   InstallerAdapter  $parent  The class calling this method
     *
     * @return  boolean  True on success
     * @since   Kunena 7.0.0
     */
    public function preflight($type, $parent): bool
    {
        if (!parent::preflight($type, $parent)) {
            return false;
        }

        // Before the update writes the new one.
        $this->previousVersion = $type === 'update' ? $this->installedVersion() : '0';

        // Delete kunena.php
        $this->deleteFiles[] = '/plugins/task/kunena/kunena.script.php';
        $this->removeFiles();

        return true;
    }

    /**
     * method to run after an install/update/uninstall method
     *
     * @param   string            $type    'install', 'update' or 'discover_install'
     * @param   ComponentAdapter  $parent  Installer object
     *
     * @return void
     *
     * @throws Exception
     * @since   Kunena 7.0.0
     */
    public function postflight($type, $parent)
    {
        // Only when it is new, as its tasks: an administrator may have switched it off, or deleted a task ("Trash purge" deletes posts
        // for good). Each update switched the plugin on and made the task again. An update makes the tasks which the installed version
        // did not have.
        if ($type !== 'update') {
            $this->enablePlugin('plg_task_kunena');
        }

        $since = [
            'addRemoveExpiredBansTask'        => '7.0.0',
            'addPurgeTrashTask'               => '7.1.0',
            'addMailsQueueTask'               => '7.1.0',
            'addCleanPendingAttachmentsTask'  => '7.1.0',
            'addUnsubscribeInactiveUsersTask' => '7.1.0',
            // Of the pre-releases of 8.0.
            'addPublishScheduledRepliesTask' => '8.0.0-rc2-dev',
            'addSendDigestsTask'             => '8.0.0-rc2-dev',
        ];

        $this->addTasks(array_keys(array_filter(
            $since,
            fn (string $version): bool => $type !== 'update' || version_compare($this->previousVersion, $version, '<')
        )));
    }

    /**
     * Makes tasks which are not there.
     *
     * @param   string[]  $tasks  The methods which make them.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function addTasks(array $tasks): void
    {
        foreach ($tasks as $task) {
            $this->$task();
        }
    }

    /**
     * The version of the plugin which is installed.
     *
     * @return  string  "0" when it is not known (a git checkout has the placeholder of the version).
     *
     * @since   Kunena 8.0
     */
    private function installedVersion(): string
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('task'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('kunena'));
        $manifest = json_decode((string) $db->setQuery($query)->loadResult(), true);
        $version  = strtolower((string) ($manifest['version'] ?? ''));

        return preg_match('/^\d/', $version) ? $version : '0';
    }

    /**
     * Function to enable the plugin after installation
     *
     * @param   string  $pluginName
     *
     * @return  boolean
     * @since   7.0.0
     */
    public function enablePlugin(string $pluginName): bool
    {
        // Create a new db object.
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();

        $query
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('name') . ' = :pluginname')
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->bind(':pluginname', $pluginName);

        $db->setQuery($query);

        try {
            return $db->execute();
        } catch (ExecutionFailureException) {
            return false;
        }
    }

    /**
     * Function to enable the purge trash task
     *
     * @return  void
     * @since   7.1.0
     */
    private function addPurgeTrashTask(): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
        ->select('COUNT(*)')
        ->from($db->quoteName('#__scheduler_tasks'))
        ->where($db->quoteName('type') . ' = ' . $db->quote('purge.trash'));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            // We are already setup
            return;
        }

        /** @var SchedulerComponent $component */
        $component = Factory::getApplication()->bootComponent('com_scheduler');

        /** @var TaskModel $model */
        $model = $component->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);
        $task  = [
            'title'           => 'Kunena - Trash purge',
            'type'            => 'purge.trash',
            'execution_rules' => [
                'rule-type'      => 'interval-hours',
                'interval-hours' => 1,
                'exec-time'      => gmdate('H:i'),
                'exec-day'       => gmdate('d'),
            ],
            'state'  => 1,
            'params' => [],
        ];
        $model->save($task);
    }

    /**
     * Function to enable the Remove Expired bans task
     *
     * @return  void
     * @since   7.0.0
     */
    private function addRemoveExpiredBansTask(): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('remove.expiredbans'));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            // We are already setup
            return;
        }

        /** @var SchedulerComponent $component */
        $component = Factory::getApplication()->bootComponent('com_scheduler');

        /** @var TaskModel $model */
        $model = $component->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);
        $task  = [
            'title'           => 'Kunena - Remove Expired Bans',
            'type'            => 'remove.expiredbans',
            'execution_rules' => [
                'rule-type'      => 'interval-hours',
                'interval-hours' => 1,
                'exec-time'      => gmdate('H:i'),
                'exec-day'       => gmdate('d'),
            ],
            'state'  => 1,
            'params' => [],
        ];
        $model->save($task);
    }

    /**
     * Function to enable the mails queue task
     *
     * @return  void
     * @since   7.1.0
     */
    private function addMailsQueueTask(): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
        ->select('COUNT(*)')
        ->from($db->quoteName('#__scheduler_tasks'))
        ->where($db->quoteName('type') . ' = ' . $db->quote('add.mailsqueue'));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            // We are already setup
            return;
        }

        /** @var SchedulerComponent $component */
        $component = Factory::getApplication()->bootComponent('com_scheduler');

        /** @var TaskModel $model */
        $model = $component->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);
        $task  = [
            'title'           => 'Kunena - Send the mail notifications queued',
            'type'            => 'add.mailsqueue',
            'execution_rules' => [
                'rule-type'        => 'interval-minutes',
                'interval-minutes' => 5,
                'exec-time'        => gmdate('H:i'),
                'exec-day'         => gmdate('d'),
            ],
            'state'  => 1,
            'params' => [],
        ];
        $model->save($task);
    }

    /**
     * Function to enable the clean pending attachments task
     *
     * @return  void
     * @since   7.1.0
     */
    private function addCleanPendingAttachmentsTask(): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('clean.pendingattachments'));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            // We are already setup
            return;
        }

        /** @var SchedulerComponent $component */
        $component = Factory::getApplication()->bootComponent('com_scheduler');

        /** @var TaskModel $model */
        $model = $component->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);
        $task  = [
            'title'           => 'Kunena - Clean pending attachments',
            'type'            => 'clean.pendingattachments',
            'execution_rules' => [
                'rule-type'      => 'interval-hours',
                'interval-hours' => 6,
                'exec-time'      => gmdate('H:i'),
                'exec-day'       => gmdate('d'),
            ],
            'state'  => 1,
            'params' => [],
        ];
        $model->save($task);
    }

    /**
     * Function to enable the unsubscribe inactive users task
     *
     * @return  void
     * @since   7.1.0
     */
    private function addUnsubscribeInactiveUsersTask(): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('unsubscribe.inactiveusers'));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            // We are already setup
            return;
        }

        /** @var SchedulerComponent $component */
        $component = Factory::getApplication()->bootComponent('com_scheduler');

        /** @var TaskModel $model */
        $model = $component->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);
        $task  = [
            'title'           => 'Kunena - Unsubscribe inactive users from categories',
            'type'            => 'unsubscribe.inactiveusers',
            'execution_rules' => [
                'rule-type'     => 'interval-days',
                'interval-days' => 1,
                'exec-time'     => gmdate('H:i'),
                'exec-day'      => gmdate('d'),
            ],
            'state'  => 1,
            'params' => ['years' => 1],
        ];
        $model->save($task);
    }

    /**
     * Function to enable the task which publishes the scheduled replies
     *
     * @return  void
     * @since   8.0.0
     */
    private function addPublishScheduledRepliesTask(): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('publish.scheduledreplies'));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            // We are already setup
            return;
        }

        /** @var SchedulerComponent $component */
        $component = Factory::getApplication()->bootComponent('com_scheduler');

        /** @var TaskModel $model */
        $model = $component->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);
        $task  = [
            'title'           => 'Kunena - Publish scheduled replies',
            'type'            => 'publish.scheduledreplies',
            'execution_rules' => [
                'rule-type'        => 'interval-minutes',
                'interval-minutes' => 5,
                'exec-time'        => gmdate('H:i'),
                'exec-day'         => gmdate('d'),
            ],
            'state'  => 1,
            'params' => [],
        ];
        $model->save($task);
    }

    /**
     * Function to enable the task which sends the daily and weekly digests. Without it, a user who chose a digest got no
     * e-mail of his subscriptions at all: the posts were collected for a digest which was never sent.
     *
     * @return  void
     * @since   8.0.0
     */
    private function addSendDigestsTask(): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('send.digests'));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            // We are already setup
            return;
        }

        /** @var SchedulerComponent $component */
        $component = Factory::getApplication()->bootComponent('com_scheduler');

        /** @var TaskModel $model */
        $model = $component->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);

        // Every hour: each user gets his digest when his day or his week is over (KunenaDigest::isDue()).
        $task  = [
            'title'           => 'Kunena - Send digests',
            'type'            => 'send.digests',
            'execution_rules' => [
                'rule-type'      => 'interval-hours',
                'interval-hours' => 1,
                'exec-time'      => gmdate('H:i'),
                'exec-day'       => gmdate('d'),
            ],
            'state'  => 1,
            'params' => [],
        ];
        $model->save($task);
    }
}
