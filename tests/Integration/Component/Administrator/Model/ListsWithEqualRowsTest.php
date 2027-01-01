<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Integration\Component\Administrator\Model;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\State;
use Joomla\Input\Input;
use Kunena\Forum\Administrator\Model\AttachmentsModel;
use Kunena\Forum\Administrator\Model\LogsModel;
use Kunena\Forum\Administrator\Model\MailsqueuesModel;
use Kunena\Forum\Administrator\Model\RanksModel;
use Kunena\Forum\Administrator\Model\SmiliesModel;
use Kunena\Forum\Administrator\Model\TrashsModel;
use Kunena\Forum\Administrator\Model\UsersModel;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The lists of the backend, sorted by a column in which many rows have the same value: those rows had no order of their own, so one could be
 * on two pages of the list and another on none.
 */
final class ListsWithEqualRowsTest extends LibraryTestCase
{
    protected array $settings = ['username' => 1];

    public static function lists(): array
    {
        return [
            'the users'       => [UsersModel::class, 'enabled'],
            'the trash'       => [TrashsModel::class, 'author'],
            'the attachments' => [AttachmentsModel::class, 'filetype'],
            'the logs'        => [LogsModel::class, 'type'],
            'the mails'       => [MailsqueuesModel::class, 'send'],
            'the ranks'       => [RanksModel::class, 'rankSpecial'],
            'the smilies'     => [SmiliesModel::class, 'emoticonbar'],
        ];
    }

    #[DataProvider('lists')]
    public function testEqualRowsAreInTheOrderOfTheirIds(string $class, string $ordering): void
    {
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_ranks')->execute();
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_smileys')->execute();

        for ($id = 1; $id <= 5; $id++) {
            $this->insertRow('#__kunena_ranks', ['rankId' => $id, 'rankTitle' => 'R', 'rankMin' => 0, 'rankSpecial' => 1, 'rankImage' => 'r.gif']);
            $this->insertRow('#__kunena_smileys', ['id' => $id, 'code' => ":$id", 'location' => 's.png', 'emoticonbar' => 1]);
            $this->user($id);
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => 'T', 'hold' => 2, 'first_post_id' => $id, 'first_post_userid' => 1]);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => 2, 'userid' => 1, 'name' => 'N', 'subject' => 'T', 'time' => 1, 'hold' => 2]);
            $this->insertRow('#__kunena_attachments', ['id' => $id, 'mesid' => $id, 'userid' => 1, 'filename' => 'a', 'filename_real' => 'a', 'filetype' => 'image/png']);
            $this->insertRow('#__kunena_logs', ['id' => $id, 'type' => 1, 'user_id' => 1, 'time' => 1, 'ip' => '', 'operation' => 'X', 'data' => '']);
            $this->insertRow('#__kunena_notifications_mailsqueue', ['id' => $id, 'subject' => 'S', 'messageId' => 1, 'url' => '', 'emailListJson' => '', 'categoryName' => '', 'send' => 0]);
        }

        $application = $this->createStub(CMSApplication::class);
        $application->method('getInput')->willReturn(new Input(['layout' => 'messages']));
        $saved                = Factory::$application;
        Factory::$application = $application;

        try {
            foreach (['asc' => [1, 2, 3, 4, 5], 'desc' => [5, 4, 3, 2, 1]] as $direction => $expected) {
                $model = (new ReflectionClass($class))->newInstanceWithoutConstructor();
                $model->setDatabase($this->getDBDriver());
                $state = ['list.ordering' => $ordering, 'list.direction' => $direction, 'group' => []];

                foreach (['signature', 'enabled', 'banned', 'moderator', 'rank', 'user', 'target_user', 'category', 'topic'] as $filter) {
                    $state['filter.' . $filter] = '';
                }

                (new ReflectionProperty($model, 'state'))->setValue($model, new State($state));
                (new ReflectionProperty($model, '__state_set'))->setValue($model, true);
                $rows = $this->getDBDriver()->setQuery((new ReflectionMethod($model, 'getListQuery'))->invoke($model))->loadAssocList();

                $this->assertSame($expected, array_map(static fn (array $row): int => (int) ($row['id'] ?? $row['ID'] ?? $row['rankId']), $rows), $direction);
            }
        } finally {
            Factory::$application = $saved;
        }
    }
}
