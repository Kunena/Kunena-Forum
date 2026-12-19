<?php

/**
 * Kunena Package
 *
 * @package        Kunena.Tests
 * @subpackage     Unit
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Html\KunenaNonce;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The nonce of the Content Security Policy on a script in the middle of the page; a page without a policy has none.
 */
final class KunenaNonceTest extends UnitTestCase
{
    private mixed $application = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
        $this->application = Factory::$application;
    }

    protected function tearDown(): void
    {
        if (class_exists(Factory::class)) {
            Factory::$application = $this->application;
        }

        parent::tearDown();
    }

    public function testTheNonceOfThePage(): void
    {
        $this->assertSame(' nonce="abc&quot;1"', $this->attribute('abc"1'));
    }

    public function testAPageWithoutAPolicyHasNoNonce(): void
    {
        $this->assertSame('', $this->attribute(null));
    }

    public function testWithoutAnApplicationThereIsNone(): void
    {
        Factory::$application = null;

        $this->assertSame('', KunenaNonce::attribute());
    }

    private function attribute(?string $nonce): string
    {
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('get')->willReturnCallback(static fn (string $name, $default = null) => $name === 'csp_nonce' ? $nonce ?? $default : $default);
        Factory::$application = $application;

        return KunenaNonce::attribute();
    }
}
