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

namespace Kunena\Tests\Unit\Libraries\Kunena\Form\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Form\Field\LockReasonsField;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The reasons to lock a topic in the configuration: the field was two lines high, so the first of the three reasons was out of
 * sight, and it showed only language keys. The field is as high as the list and shows the reasons as the visitors see them.
 */
final class LockReasonsFieldTest extends UnitTestCase
{
    private ?Language $language = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $this->language = Factory::$language;

        // A language which knows one reason: the others are given back as they are, as Joomla does for a key without text.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn ($key) => ['COM_KUNENA_TOPIC_LOCK_REASON_SOLVED' => 'Solved'][$key] ?? $key);
        Factory::$language = $language;
    }

    protected function tearDown(): void
    {
        Factory::$language = $this->language;
    }

    public function testTheFieldShowsEveryReasonAndALineForANewOne(): void
    {
        $this->assertSame(4, LockReasonsField::rowsFor([]));
        $this->assertSame(4, LockReasonsField::rowsFor(['A', 'B', 'C']));
        $this->assertSame(7, LockReasonsField::rowsFor(['A', 'B', 'C', 'D', 'E', 'F']));
    }

    public function testThePreviewShowsTheTextOfAKey(): void
    {
        $html = LockReasonsField::preview(['COM_KUNENA_TOPIC_LOCK_REASON_SOLVED', 'Sold <b>out</b>']);

        $this->assertStringContainsString('<span class="badge bg-secondary">Solved</span>', $html);
        $this->assertStringContainsString('<span class="badge bg-secondary">Sold &lt;b&gt;out&lt;/b&gt;</span>', $html);
        $this->assertStringNotContainsString('COM_KUNENA_TOPIC_LOCK_REASON_SOLVED', $html);
        $this->assertStringNotContainsString('bg-warning', $html);
    }

    public function testNoReasonsNoPreview(): void
    {
        $this->assertSame('', LockReasonsField::preview([]));
    }

    public function testAKeyWithoutTextIsMarked(): void
    {
        $html = LockReasonsField::preview(['COM_KUNENA_TEST_LOCK_REASON_MISSING_KEY']);

        $this->assertStringContainsString('bg-warning', $html);
        $this->assertStringContainsString('COM_KUNENA_TEST_LOCK_REASON_MISSING_KEY', $html);
    }

    public function testTheConfigurationUsesTheField(): void
    {
        $this->assertMatchesRegularExpression('/name="lockReasons"\s+type="lockReasons"/', Files::read('src/admin/config.xml'));

        $ini = Files::read('src/admin/language/en-GB/com_kunena.views.ini');

        foreach (['COM_KUNENA_A_LOCK_REASONS_NO_TEXT', 'COM_KUNENA_A_LOCK_REASONS_PREVIEW'] as $key) {
            $this->assertStringContainsString($key . ' = "', $ini);
        }
    }
}
