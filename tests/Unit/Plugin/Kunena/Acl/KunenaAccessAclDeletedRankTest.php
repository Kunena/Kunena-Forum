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

namespace Kunena\Tests\Unit\Plugin\Kunena\Acl;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Plugin\Kunena\Acl\Helper\KunenaAccessAcl;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The minimum rank of a category was deleted, or marked as special: nobody gets in. The list of the form had no option for it, so the browser
 * chose the first one, and the next save of the category opened it to every registered user.
 */
final class KunenaAccessAclDeletedRankTest extends UnitTestCase
{
    private mixed $language = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        // The class of this checkout: the Joomla of the tests can be linked to another one.
        require_once Files::path('src/plugins/plg_kunena_acl/src/Helper/KunenaAccessAcl.php');

        $this->language = Factory::$language;
        $language       = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        Factory::$language = $language;
    }

    protected function tearDown(): void
    {
        Factory::$language = $this->language;

        parent::tearDown();
    }

    #[TestWith([3, 1])]
    #[TestWith([7, 1])]
    #[TestWith([9, 1])]
    #[TestWith([0, 1])]
    public function testTheChosenRankStaysInTheList(int $selected, int $times): void
    {
        $access = (new ReflectionClass(KunenaAccessAcl::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaAccessAcl::class, 'ranks'))->setValue($access, [
            3 => (object) ['rankId' => 3, 'rankTitle' => 'Expert', 'rankMin' => 500, 'rankSpecial' => 0],
            7 => (object) ['rankId' => 7, 'rankTitle' => 'VIP', 'rankMin' => 0, 'rankSpecial' => 1],
        ]);

        $html = (new ReflectionMethod(KunenaAccessAcl::class, 'getMinRankSelect'))->invoke($access, 'access-kunena-rank', $selected, 'Every registered user');

        $this->assertSame($times, preg_match_all('/<option value="' . $selected . '" selected="selected">/', $html), $html);
    }
}
