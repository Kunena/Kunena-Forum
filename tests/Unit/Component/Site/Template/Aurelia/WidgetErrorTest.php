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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Closure;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The error page of the forum printed the status and the message of the exception as html. The messages are texts of the forum
 * today, but a message can hold a value of the request (the task, the name of a class): it is text on the page.
 */
final class WidgetErrorTest extends UnitTestCase
{
    private const string LAYOUT = 'src/site/template/aurelia/layouts/widget/error/default.php';

    /**
     * The html of the whole layout.
     */
    private function html(object $layout): string
    {
        if (!\defined('_JEXEC')) {
            \define('_JEXEC', 1);
        }

        $file = Files::path(self::LAYOUT);

        $render = function () use ($file): void {
            include $file;
        };

        ob_start();

        try {
            Closure::bind($render, $layout)();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    public static function messages(): array
    {
        return [
            'a script'          => ['<script>alert(1)</script>'],
            'an image'          => ['<img src=x onerror=alert(1)>'],
            'a closing heading' => ['</h1><a href="https://evil.example">Log in again</a>'],
        ];
    }

    #[DataProvider('messages')]
    public function testMessageOfTheExceptionIsText(string $message): void
    {
        $html = $this->html((object) ['header' => '403 Forbidden', 'message' => $message]);

        $this->assertStringContainsString('403 Forbidden : ' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), $html);
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertSame(1, substr_count($html, '</h1>'));
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    public function testStatusIsTextToo(): void
    {
        $html = $this->html((object) ['header' => '404 <b>Not Found</b>', 'message' => 'The page does not exist.']);

        $this->assertStringContainsString('404 &lt;b&gt;Not Found&lt;/b&gt; : The page does not exist.', $html);
    }

    /**
     * The message says why: the general list of reasons of Joomla (an old bookmark, a mistyped address...) is not on the page.
     */
    public function testOnlyTheStatusAndTheMessageAreShown(): void
    {
        $html = $this->html((object) ['header' => '403 Forbidden', 'message' => 'You are not allowed to edit user Astrid.']);

        $this->assertSame('<h1>403 Forbidden : You are not allowed to edit user Astrid.</h1>', trim($html));
        $this->assertStringNotContainsString('<ol', $html);
        $this->assertStringNotContainsString('<p', $html);
    }

    public static function withoutMessage(): array
    {
        return [
            'no message'       => [['header' => '404 Not Found']],
            'an empty message' => [['header' => '404 Not Found', 'message' => '']],
        ];
    }

    /**
     * The page of a profile which does not exist sets the status only: no loose colon behind it.
     */
    #[DataProvider('withoutMessage')]
    public function testStatusAloneWithoutMessage(array $values): void
    {
        $this->assertSame('<h1>404 Not Found</h1>', trim($this->html((object) $values)));
    }
}
