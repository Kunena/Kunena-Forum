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

namespace Kunena\Tests\Integration\Plugin\Finder\Kunena;

use Joomla\CMS\Event\Finder\AfterDeleteEvent;
use Kunena\Forum\Plugin\Finder\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;
use ReflectionProperty;
use Throwable;

/**
 * An entry deleted in the list of Smart Search (an article, for example): the forum message whose id is the number of that entry was taken
 * out of the search.
 */
final class KunenaFinderDeleteEntryTest extends LibraryTestCase
{
    public function testAnEntryOfTheListIsNoMessage(): void
    {
        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_finder_kunena/src/Extension/Kunena.php';

        $plugin = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Kunena::class, 'db'))->setValue($plugin, $this->getDBDriver());
        $event = $this->createStub(AfterDeleteEvent::class);
        $event->method('getContext')->willReturn('com_finder.index');
        $event->method('getItem')->willReturn((object) ['link_id' => 57]);
        $searched = '';

        try {
            $plugin->onFinderAfterDelete($event);
        } catch (Throwable $e) {
            // The tables of Smart Search are not in the database of the tests: a removal ends here.
            $searched = $e->getMessage();
        }

        $this->assertSame('', $searched);
    }
}
