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

namespace Kunena\Tests\Unit\Libraries\Kunena\Access;

use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * setModerator() takes a category or its id (its docblock says so), but it called exists() on the id: a number other than 0
 * ended in "Call to a member function exists() on int".
 */
final class KunenaAccessSetModeratorTest extends UnitTestCase
{
    private mixed $saved;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saved = KunenaCategoryHelper::$_instances;

        // The category 5 is known to the helper but is not in the database.
        KunenaCategoryHelper::$_instances = [5 => static::bare(KunenaCategory::class, ['id' => 5, '_exists' => false])];
    }

    protected function tearDown(): void
    {
        KunenaCategoryHelper::$_instances = $this->saved;

        parent::tearDown();
    }

    public function testTheIdOfACategoryWhichDoesNotExistIsRefused(): void
    {
        $access = (new ReflectionClass(KunenaAccess::class))->newInstanceWithoutConstructor();

        $this->assertFalse($access->setModerator(5, 7, true));
    }

    public function testACategoryWhichDoesNotExistIsRefused(): void
    {
        $access = (new ReflectionClass(KunenaAccess::class))->newInstanceWithoutConstructor();

        $this->assertFalse($access->setModerator(KunenaCategoryHelper::$_instances[5], 7, true));
    }
}
