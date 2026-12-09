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

namespace Kunena\Tests\Unit\Libraries\Kunena\Profiler;

use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Profiler\KunenaProfilerItem;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The panel of the profiler:
 * - the number of the calls at the top counted only the items before "Total Time" in the order of the list (a page with 55 items
 *   and hundreds of calls said "Calls 3");
 * - the index of the categories started "Total Time" a second time (a line of the old entry file of the component), so the time of
 *   the page was measured from the layout on and "Total Time" had 2 calls.
 */
class KunenaProfilerRenderTest extends UnitTestCase
{
    private array $items = [];

    private array $heap = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        // KunenaProfilerItem is in the file of KunenaProfiler.
        class_exists(KunenaProfiler::class);

        $instances   = new ReflectionProperty(KunenaProfilerItem::class, '_instances');
        $heap        = new ReflectionProperty(KunenaProfiler::class, '_heap');
        $this->items = $instances->getValue();
        $this->heap  = $heap->getValue(KunenaProfiler::instance('Kunena'));
        $instances->setValue(null, []);
        $heap->setValue(KunenaProfiler::instance('Kunena'), []);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(KunenaProfilerItem::class, '_instances'))->setValue(null, $this->items);
        (new ReflectionProperty(KunenaProfiler::class, '_heap'))->setValue(KunenaProfiler::instance('Kunena'), $this->heap);
    }

    public function testTheCallsAtTheTopAreTheCallsOfAllTheItems(): void
    {
        $profiler = KunenaProfiler::instance('Kunena');
        $profiler->start('Total Time');
        $profiler->start('function A::outer()');

        // An item which is quicker than the page: after "Total Time" in the order of the list.
        for ($i = 0; $i < 5; $i++) {
            $profiler->start('function B::inner()');
            $profiler->stop('function B::inner()');
        }

        $profiler->stop('function A::outer()');
        $profiler->stop('Total Time');

        // The calls of the functions: "Total Time" is the page, not a call.
        $this->assertStringContainsString('Calls <b>6</b>', $profiler->render());
    }

    public function testTheLayoutsDoNotStartTheTimeOfThePageAgain(): void
    {
        foreach (['aurelia', 'agora'] as $template) {
            $layout = Files::read('src/site/template/' . $template . '/layouts/category/index/default.php');

            $this->assertStringNotContainsString("start('Total Time')", $layout, $template);
        }
    }
}
