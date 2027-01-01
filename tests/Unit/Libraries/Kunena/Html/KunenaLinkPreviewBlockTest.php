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

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaLinkPreview;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;

/**
 * The forum itself and the sites of the block list of the configuration get no card. A host may end with a dot (the root of
 * DNS: "blocked.com." is the same site as "blocked.com"): such a link was not blocked, and the page was read all the same.
 */
final class KunenaLinkPreviewBlockTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(Uri::class)) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['linkPreviewBlock' => 'blocked.com']);

        $this->saved = [
            'config' => $this->replace(KunenaConfig::class, 'instance', $config),
            'root'   => $this->replace(Uri::class, 'root', ['prefix' => 'https://myforum.org', 'path' => '']),
        ];
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(Uri::class, 'root', $this->saved['root']);
        }

        parent::tearDown();
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    public static function addresses(): array
    {
        return [
            'a blocked site'                   => ['https://blocked.com/page', true],
            'a subdomain of a blocked site'    => ['https://www.blocked.com/page', true],
            'a blocked site with a dot'        => ['https://blocked.com./page', true],
            'a subdomain with a dot'           => ['https://www.Blocked.com./page', true],
            'the forum'                        => ['https://myforum.org/topic', true],
            'the forum with a dot'             => ['https://myforum.org./topic', true],
            'another site'                     => ['https://example.org/page', false],
            'a site which ends with the name'  => ['https://notblocked.com/page', false],
        ];
    }

    #[DataProvider('addresses')]
    public function testTheBlockedSites(string $url, bool $blocked): void
    {
        $this->assertSame($blocked, KunenaLinkPreview::isBlocked($url));
    }
}
