<?php

declare(strict_types=1);

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/
namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Input\Input;
use Kunena\Forum\Administrator\Controller\Tools\ToolsFilesTrait;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Language overrides check" when nothing was removed (the file of the overrides cannot be written): "0 overrides removed."
 * was shown as a success, in green.
 */
final class ToolsRemoveOverridesTest extends UnitTestCase
{
    public function testNothingRemovedIsNoSuccess(): void
    {
        $this->requireJoomla();

        $language = $this->createStub(Language::class);
        $language->method('getPluralSuffixes')->willReturn(['0']);
        $saved             = Factory::$language;
        Factory::$language = $language;
        $types             = [];
        $application       = $this->createStub(CMSApplicationInterface::class);
        $application->method('enqueueMessage')->willReturnCallback(static function ($message, $type = 'message') use (&$types): void {
            $types[] = $type;
        });

        // A language which no site has: there is no file of it.
        $input = new Input(['keys' => ['site|zzz-ZZ|COM_KUNENA_TEST']]);
        $input = new class (['post' => $input]) extends Input {
            public function __get($name)
            {
                return $this->data[$name];
            }
        };

        $controller = new class ($application, $input) {
            use ToolsFilesTrait;

            public function __construct(protected CMSApplicationInterface $app, protected Input $input)
            {
            }

            private function toolAllowed(string $layout): bool
            {
                return $layout === 'overrides';
            }
        };

        try {
            $controller->removeOverrides();
        } finally {
            Factory::$language = $saved;
        }

        $this->assertSame(['warning'], $types);
    }
}
