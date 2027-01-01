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

namespace Kunena\Tests\Unit\Libraries\Kunena\View;

use Joomla\CMS\Application\CMSApplication;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\View\KunenaView;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A missing template file of a view of Kunena shown outside of Kunena (a module) is no output: the method says it returns the
 * output (a string) and ended without a return, which PHP stops with "Return value must be of type string, none returned".
 */
final class KunenaViewTemplateFileTest extends UnitTestCase
{
    private function view(string $scope): KunenaView
    {
        $app        = $this->createStub(CMSApplication::class);
        $app->scope = $scope;

        // The file was looked for already, and not found.
        return self::bare(KunenaView::class, ['app' => $app, 'templateFiles' => ['default' => false], 'profiler' => KunenaProfiler::instance('Kunena')]);
    }

    public function testAMissingFileOutsideOfKunenaIsNoOutput(): void
    {
        $this->requireJoomla();

        $this->assertSame('', $this->view('mod_kunenalatest')->loadTemplateFile());
    }
}
