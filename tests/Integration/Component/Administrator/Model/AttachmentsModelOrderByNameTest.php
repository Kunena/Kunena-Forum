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
 * The list of the attachments sorted by name: a protected file and the file of an anonymous message have a random name on the disk, and the list was
 * in the order of that name, which it does not show.
 */
final class AttachmentsModelOrderByNameTest extends LibraryTestCase
{
    protected array $settings = ['username' => 1];

    public function testTheOrderIsTheOneOfTheShownNames(): void
    {
        // [name on the disk, name of the upload, protected]
        $files = [
            1 => ['b.png', 'x.png', 0],
            2 => [str_repeat('f', 32), 'a.png', 0],
            3 => ['0random', 'd.png', 32],
            4 => ['c.png', '', 0],
        ];

        foreach ($files as $id => [$name, $real, $protected]) {
            $this->insertRow('#__kunena_attachments', ['id' => $id, 'mesid' => $id, 'userid' => 1, 'filename' => $name, 'filename_real' => $real, 'protected' => $protected, 'filetype' => 'image/png']);
        }

        foreach (['asc' => [2, 1, 4, 3], 'desc' => [3, 4, 1, 2]] as $direction => $expected) {
            $model = (new ReflectionClass(AttachmentsModel::class))->newInstanceWithoutConstructor();
            $model->setDatabase($this->getDBDriver());
            (new ReflectionProperty($model, 'state'))->setValue($model, new State(['list.ordering' => 'filename', 'list.direction' => $direction]));
            (new ReflectionProperty($model, '__state_set'))->setValue($model, true);
            $rows = $this->getDBDriver()->setQuery((new ReflectionMethod($model, 'getListQuery'))->invoke($model))->loadAssocList();

            $this->assertSame($expected, array_map(static fn (array $row): int => (int) $row['id'], $rows), $direction);
        }
    }
}
