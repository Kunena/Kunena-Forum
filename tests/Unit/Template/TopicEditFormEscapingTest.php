<?php

/**
 * Kunena Component
 *
 * Regression test: the values of the edit form are escaped, and a request without a valid token leaves nothing in the
 * session which that form shows again.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Template;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TopicEditFormEscapingTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src/site';

    public static function values(): array
    {
        return [
            'reason'      => ['$this->modified_reason'],
            'poll title'  => ['$this->message->getTopic()->getPoll()->title'],
            'poll time'   => ['$this->message->getTopic()->getPoll()->polltimetolive'],
            'poll option' => ['$option->text'],
        ];
    }

    #[DataProvider('values')]
    public function testValueIsEscaped(string $value): void
    {
        $form = file_get_contents(self::SRC . '/template/aurelia/layouts/topic/edit/default.php');

        $this->assertStringContainsString('echo $this->escape(' . $value . ')', $form);
        $this->assertStringNotContainsString('echo ' . $value, $form);
    }

    public static function tasks(): array
    {
        return [['post'], ['edit']];
    }

    #[DataProvider('tasks')]
    public function testNothingIsKeptWithoutAValidToken(string $task): void
    {
        $source = file_get_contents(self::SRC . '/src/Controllers/TopicController.php');

        $this->assertSame(1, preg_match('/public function ' . $task . '\(\)\s*\{(.*?)\n    \}\n/s', $source, $m));

        $token = strpos($m[1], "Session::checkToken('post')");
        $end   = strpos($m[1], 'return;', (int) $token);
        $kept  = strpos($m[1], "setUserState('com_kunena.postfields', \$fields)");

        $this->assertIsInt($token);
        $this->assertIsInt($kept);
        $this->assertGreaterThan($end, $kept);
    }
}
