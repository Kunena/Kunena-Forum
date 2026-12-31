<?php

/**
 * Kunena Tests
 *
 * @package        Kunena.UnitTest
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Forum;

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;
use ReflectionProperty;

/**
 * The debug mode and the profiler show the paths of the files and the errors of PHP: to the staff, not to every visitor.
 */
class DebugViewerTest extends UnitTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOnlyTheStaffSeesTheDebugOutput(): void
    {
        \defined('KUNENA_PROFILER') || \define('KUNENA_PROFILER', true);
        $this->requireJoomla();
        require_once Files::path('tests/Unit/User/fixtures/myself_stub.php');

        // The debug mode of Kunena is on.
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($config, 'config'))->setValue($config, ['debug' => 1]);
        (new ReflectionProperty($config, 'instance'))->setValue(null, $config);

        foreach ([true, false] as $staff) {
            KunenaUserHelper::$myself = $this->createStub(KunenaUser::class);
            KunenaUserHelper::$myself->method('isModerator')->willReturn($staff);

            $this->assertSame($staff, KunenaForum::showsDebug());
            $this->assertSame($staff, KunenaForum::showsProfiler());
        }

        // The user is not known (an error at the start): nothing is shown.
        KunenaUserHelper::$myself = null;
        $this->assertFalse(KunenaForum::showsDebug());
    }

    public function testEveryPlaceAsks(): void
    {
        $places = [
            'src/libraries/kunena/src/Error/KunenaError.php'                      => 'self::$debug  = KunenaForum::showsDebug();',
            'src/libraries/kunena/src/Layout/KunenaBase.php'                      => 'KunenaForum::showsDebug();',
            'src/libraries/kunena/src/View/KunenaView.php'                        => 'if (KunenaForum::showsDebug())',
            'src/site/src/Dispatcher/Dispatcher.php'                              => 'if (KunenaForum::showsProfiler())',
            'src/site/tmpl/Credits/default.php'                                   => 'if (KunenaForum::showsProfiler())',
            'src/site/template/aurelia/layouts/category/index/default.php'        => 'if (KunenaForum::showsProfiler())',
        ];

        foreach ($places as $file => $code) {
            $source = Files::read($file);
            $this->assertStringContainsString($code, $source, $file);
            $this->assertStringContainsString('use Kunena\\Forum\\Libraries\\Forum\\KunenaForum;', $source, $file);
            $this->assertStringNotContainsString('if (KUNENA_PROFILER)', $source, $file);
        }
    }
}
