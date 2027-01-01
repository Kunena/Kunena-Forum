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

namespace Kunena\Tests\Unit\Libraries\Kunena\Controller;

use Exception;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionMethod;

/**
 * The page of an error (500) shows the message of the exception as text: a message which holds a value of the request (a
 * database error quotes the query) put the HTML of that request in the page.
 */
final class KunenaControllerDisplayErrorTest extends UnitTestCase
{
    private function errorMessage(Exception $e): string
    {
        return (new ReflectionMethod(KunenaControllerDisplay::class, 'errorMessage'))->invoke(null, $e);
    }

    public function testTheHtmlOfAMessageIsShownAsText(): void
    {
        $message = $this->errorMessage(new Exception("Unknown column '<script>alert(1)</script>' in \"where clause\""));

        $this->assertStringNotContainsString('<script>', $message);
        $this->assertSame('Unknown column &#039;&lt;script&gt;alert(1)&lt;/script&gt;&#039; in &quot;where clause&quot;', $message);
    }

    public function testAPlainMessageIsUnchanged(): void
    {
        $this->assertSame('Layout not found', $this->errorMessage(new Exception('Layout not found')));
    }

    public function testThePageOfTheErrorAndTheErrorOfAPartUseTheEscapedMessage(): void
    {
        $method = new ReflectionMethod(KunenaControllerDisplay::class, 'renderOutput');
        $lines  = file($method->getFileName());
        $code   = implode('', \array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        $other  = substr($code, strpos($code, 'catch (Exception $e)'));

        $this->assertStringContainsString("->set('body', self::errorMessage(\$e))", $other);
        $this->assertStringContainsString("'<br>' . self::errorMessage(\$e)", $other);
        $this->assertStringNotContainsString('$e->getMessage()', $other);
    }
}
