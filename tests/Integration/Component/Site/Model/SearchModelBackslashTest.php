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

namespace Kunena\Tests\Integration\Component\Site\Model;

use Joomla\CMS\MVC\Model\State;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Site\Model\SearchModel;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A search for a word with a backslash (Joomla\CMS, C:\xampp) finds the posts with that text: the backslash is the escape character of LIKE,
 * and the word was searched without it.
 */
final class SearchModelBackslashTest extends LibraryTestCase
{
    protected array $settings = ['pubProfile' => 1, 'showImgForGuest' => 1, 'showFileForGuest' => 1];

    public function testTheWordIsFoundAsItIsWritten(): void
    {
        foreach ([1 => 'use Joomla\CMS\Factory', 2 => 'use JoomlaCMS', 3 => '100% sure'] as $id => $subject) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => 2, 'userid' => 42, 'subject' => $subject]);
        }

        $this->assertSame([1], $this->find('Joomla\CMS'));
        $this->assertSame([2], $this->find('JoomlaCMS'));
        $this->assertSame([3], $this->find('100%'));
    }

    private function find(string $words): array
    {
        $me = $this->createStub(KunenaUser::class);
        $me->method('exists')->willReturn(true);

        $state = new State();

        foreach (['searchwords' => $words, 'query.titleonly' => 1, 'query.searchdate' => 'all'] as $name => $value) {
            $state->set($name, $value);
        }

        $model = (new ReflectionClass(SearchModel::class))->newInstanceWithoutConstructor();
        $model->setDatabase($this->getDBDriver());

        foreach (['me' => $me, 'config' => KunenaConfig::getInstance(), 'state' => $state, '__state_set' => true] as $name => $value) {
            (new ReflectionProperty($model, $name))->setValue($model, $value);
        }

        $where = (new ReflectionMethod($model, 'buildWhere'))->invoke($model);

        return array_map(intval(...), (array) $this->getDBDriver()->setQuery("SELECT m.id FROM #__kunena_messages AS m WHERE {$where} ORDER BY m.id")->loadColumn());
    }
}
