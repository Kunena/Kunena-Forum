<?php

/**
 * Kunena Component
 *
 * Regression test: the search with a category which the visitor may not read had no restriction to categories at all, so it
 * gave a guest the messages of the closed categories, and with show=2 the deleted ones.
 *
 * @package  Kunena.Tests
 * @license  https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Forum;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Unit\Forum\Fixtures\ReadableCategory;
use Kunena\Tests\Unit\Forum\Fixtures\RecordingDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LatestMessagesCategoryTest extends TestCase
{
    private RecordingDatabase $db;

    protected function setUp(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);

        require_once __DIR__ . '/fixtures/latest_messages_stubs.php';
        require_once __DIR__ . '/../../../src/libraries/kunena/src/Forum/Message/KunenaMessageHelper.php';

        $this->db    = new RecordingDatabase();
        Factory::$db = $this->db;
    }

    public static function modes(): array
    {
        return ['published' => ['recent'], 'unapproved' => ['unapproved'], 'deleted' => ['deleted']];
    }

    /**
     * @dataProvider modes
     */
    #[DataProvider('modes')]
    public function testNoMessagesWithoutACategoryOfTheVisitor(string $mode): void
    {
        $result = KunenaMessageHelper::getLatestMessages([4], 0, 10, ['mode' => $mode, 'starttime' => -1]);

        $this->assertSame([0, []], $result);
        $this->assertSame([], $this->db->queries, 'No query is run which has no category in it.');
    }

    public function testOnlyTheMessagesOfTheCategoriesOfTheVisitor(): void
    {
        KunenaCategoryHelper::$allowed = [2 => new ReadableCategory(2), 3 => new ReadableCategory(3)];

        KunenaMessageHelper::getLatestMessages([2, 3, 4], 0, 10, ['starttime' => -1]);

        $this->assertCount(1, $this->db->queries);
        $this->assertContains('m.catid IN (2,3)', $this->db->queries[0]->conditions);
    }
}
