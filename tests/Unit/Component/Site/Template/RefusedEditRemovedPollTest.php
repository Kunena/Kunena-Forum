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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * An edit which removes the poll and is refused: the form came back without the fields of the poll, which means "the poll as it was", so
 * the next save kept it. (The form needs a whole site: only its part of the poll runs.)
 */
final class RefusedEditRemovedPollTest extends UnitTestCase
{
    private function fields(mixed $saved, bool $unsent, bool $edit): string
    {
        $code  = Files::read('src/site/template/aurelia/layouts/topic/edit/default.php');
        $start = (int) strpos($code, '<?php', (int) strpos($code, '<div id="poll_options">'));
        $part  = substr($code, $start, strpos($code, '</div>', $start) - $start);

        $page = new class ($saved, $unsent, $edit) {
            public object $message;

            public function __construct(public mixed $savedFields, public bool $unsentFields, bool $edit)
            {
                $this->message = new readonly class ($edit) {
                    public function __construct(private bool $edit)
                    {
                    }

                    public function exists(): bool
                    {
                        return $this->edit;
                    }
                };
            }

            public function escape(string $text): string
            {
                return htmlspecialchars($text);
            }

            public function run(string $file): string
            {
                ob_start();
                include $file;

                return (string) ob_get_clean();
            }
        };

        $file = tempnam(sys_get_temp_dir(), 'kunena');

        try {
            file_put_contents($file, $part);

            return $page->run($file);
        } finally {
            unlink($file);
        }
    }

    public function testTheRemovedPollStaysRemoved(): void
    {
        $this->assertStringContainsString('name="poll_title" value=""', $this->fields(['poll_title' => '', 'poll_options' => []], true, true));
    }

    public function testAPollWhichWasNotTouchedHasNoFields(): void
    {
        $this->assertStringNotContainsString('poll_title"', $this->fields(['poll_title' => null, 'poll_options' => []], true, true));
        $this->assertStringNotContainsString('poll_title"', $this->fields(null, false, true));
        $this->assertStringContainsString('name="polloptionsID[1]" value="Yes"', $this->fields(['poll_title' => 'Q', 'poll_options' => [1 => 'Yes']], false, false));
    }
    /**
     * The edit was kept as a draft: only its own mark says that the poll was removed.
     */
    public function testThePollWhichIsRemovedInADraftStaysRemoved(): void
    {
        $this->assertStringContainsString('name="poll_title" value=""', $this->fields(['poll_title' => '', 'poll_options' => [], 'poll_removed' => 1], false, true));
        $this->assertStringNotContainsString('poll_title', $this->fields(['poll_title' => '', 'poll_options' => []], false, true));
    }
}
