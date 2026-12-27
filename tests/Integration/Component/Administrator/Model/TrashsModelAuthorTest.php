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

namespace Kunena\Tests\Integration\Component\Administrator\Model;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\State;
use Joomla\Input\Input;
use Kunena\Forum\Administrator\Model\TrashsModel;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The trash names the author of a post of a visitor and of a user who is gone, with the name of the post: the column was empty, and the
 * search did not find it.
 */
class TrashsModelAuthorTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    #[DataProvider('layouts')]
    public function testTheAuthorsWithoutAnAccountHaveTheirName(string $layout): void
    {
        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $this->insertRow('#__users', ['id' => 50, 'name' => 'Member', 'username' => 'member', 'params' => '{}']);

        foreach ([1 => [50, 'member'], 2 => [0, 'Visitor Ann'], 3 => [999999, 'Removed Bob']] as $id => [$userid, $name]) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => "Topic $id", 'hold' => 2, 'first_post_id' => $id, 'first_post_userid' => $userid]);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => 2, 'userid' => $userid, 'name' => $name, 'subject' => "Topic $id", 'time' => $id, 'hold' => 2]);
        }

        $this->assertSame(['Member', 'Visitor Ann', 'Removed Bob'], $this->authors($layout, ''));
        $this->assertSame(['Visitor Ann'], $this->authors($layout, 'ann'));
    }

    #[DataProvider('layouts')]
    public function testTheUserNameIsFoundToo(string $layout): void
    {
        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $this->insertRow('#__users', ['id' => 50, 'name' => 'John Doe', 'username' => 'jdoe', 'params' => '{}']);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Topic', 'hold' => 2, 'first_post_id' => 1, 'first_post_userid' => 50]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => 2, 'userid' => 50, 'name' => 'x', 'subject' => 'Topic', 'time' => 1, 'hold' => 2]);

        $this->assertSame(['John Doe'], $this->authors($layout, 'jdoe'));
        $this->assertSame([], $this->authors($layout, 'nobody'));
    }

    public static function layouts(): array
    {
        return ['the messages' => ['messages'], 'the topics' => ['topics']];
    }

    private function authors(string $layout, string $search): array
    {
        $application = $this->createStub(CMSApplication::class);
        $application->method('getInput')->willReturn(new Input(['layout' => $layout]));
        $saved                = Factory::$application;
        Factory::$application = $application;

        try {
            $model = (new ReflectionClass(TrashsModel::class))->newInstanceWithoutConstructor();
            $model->setDatabase($this->getDBDriver());
            (new ReflectionProperty($model, 'state'))->setValue($model, new State(['filter.search' => $search]));
            (new ReflectionProperty($model, '__state_set'))->setValue($model, true);
            $query = (new ReflectionMethod($model, 'getListQuery'))->invoke($model);

            return array_column($this->getDBDriver()->setQuery($query)->loadAssocList(), 'author');
        } finally {
            Factory::$application = $saved;
        }
    }
}
