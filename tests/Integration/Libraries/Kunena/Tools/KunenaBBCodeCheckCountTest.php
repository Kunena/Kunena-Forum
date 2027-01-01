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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaBBCodeCheck;
use Kunena\Tests\Integration\LibraryTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * Tools > BBCode check stops when its list is full, and said that it had read all the messages: "100 of 3000" was 100 of 150.
 */
final class KunenaBBCodeCheckCountTest extends LibraryTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));

        spl_autoload_register(static function (string $class): void {
            $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

            if (str_starts_with($class, 'Nbbc\\') && is_file($file)) {
                require_once $file;
            }
        });
    }

    public function testOnlyTheMessagesWhichWereReadAreCounted(): void
    {
        $ids = range(1, KunenaBBCodeCheck::LIST_LIMIT + 20);
        $this->insertRows('#__kunena_messages', array_map(static fn ($id): array => ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => 2, 'subject' => 'a', 'time' => 1000], $ids));
        $this->insertRows('#__kunena_messages_text', array_map(static fn ($id): array => ['mesid' => $id, 'message' => '[b]x'], $ids));

        $found = KunenaBBCodeCheck::findOnSite();

        $this->assertCount(KunenaBBCodeCheck::LIST_LIMIT, $found['items']);
        $this->assertSame(KunenaBBCodeCheck::LIST_LIMIT, $found['checked']);
    }
}
