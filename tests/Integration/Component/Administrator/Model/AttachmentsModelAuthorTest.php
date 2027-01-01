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

use Joomla\CMS\MVC\Model\State;
use Kunena\Forum\Administrator\Model\AttachmentsModel;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The attachments of a member who changed his name are found by the name which the list shows, and are in the order of these names: the
 * name of the time of the post was used.
 */
final class AttachmentsModelAuthorTest extends LibraryTestCase
{
    protected array $settings = ['username' => 1];

    /**
     * @param   array<string, string>  $state
     */
    private function files(array $state): array
    {
        $model = (new ReflectionClass(AttachmentsModel::class))->newInstanceWithoutConstructor();
        $model->setDatabase($this->getDBDriver());
        (new ReflectionProperty($model, 'state'))->setValue($model, new State($state));
        (new ReflectionProperty($model, '__state_set'))->setValue($model, true);
        $query = (new ReflectionMethod($model, 'getListQuery'))->invoke($model);

        return array_map(intval(...), array_column($this->getDBDriver()->setQuery($query)->loadAssocList(), 'id'));
    }

    public function testThePresentNameIsSearchedAndSorted(): void
    {
        $this->insertRow('#__users', ['id' => 50, 'name' => 'Real Zoe', 'username' => 'zoe', 'params' => '{}']);

        foreach ([1 => [50, 'anna'], 2 => [0, 'bob']] as $id => [$userid, $name]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => 2, 'userid' => $userid, 'name' => $name, 'subject' => 'Topic', 'time' => $id]);
            $this->insertRow('#__kunena_attachments', ['id' => $id, 'mesid' => $id, 'userid' => $userid, 'filename' => "$id.png", 'filename_real' => "$id.png"]);
        }

        $this->assertSame([1], $this->files(['filter.search' => 'zoe']));
        $this->assertSame([1], $this->files(['filter.username' => 'zoe']));
        $this->assertSame([1], $this->files(['filter.username' => 'anna']));
        $this->assertSame([2, 1], $this->files(['list.ordering' => 'username', 'list.direction' => 'ASC']));
    }
}
