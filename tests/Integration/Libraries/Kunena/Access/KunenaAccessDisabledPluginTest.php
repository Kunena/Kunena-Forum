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

namespace Kunena\Tests\Integration\Libraries\Kunena\Access;

use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The receivers of the notifications of a category whose access type belongs to a plugin which is disabled: none of its subscribers may
 * read it, only its moderators and administrators. It gave two warnings with every new post (in the page, where PHP shows them).
 */
final class KunenaAccessDisabledPluginTest extends LibraryTestCase
{
    protected array $settings = ['useSystemEmails' => 0];

    public function testTheSubscribersGetNothingWithoutAWarning(): void
    {
        $this->user(42);
        $this->user(43);
        $this->insertRow('#__kunena_categories', ['id' => 7, 'name' => 'Category', 'published' => 1, 'accesstype' => 'gone.plugin']);
        $this->insertRow('#__kunena_topics', ['id' => 9, 'category_id' => 7, 'subject' => 'Topic']);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 42, 'category_id' => 7, 'subscribed' => 1]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 43, 'category_id' => 7, 'subscribed' => 1, 'role' => 1]);

        $access = (new ReflectionClass(KunenaAccess::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaAccess::class, 'accesstypes'))->setValue($access, ['all' => []]);
        (new ReflectionProperty(KunenaAccess::class, 'moderatorsByCatid'))->setValue($access, [7 => [43 => 43]]);

        $warnings = [];
        set_error_handler(static function (int $number, string $text) use (&$warnings): bool {
            $warnings[] = $text;

            return true;
        }, E_WARNING);

        try {
            $receivers = $access->getSubscribers(7, 9, KunenaAccess::CATEGORY_SUBSCRIPTION);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertSame([43], array_map(static fn ($user): int => (int) $user->id, $receivers));
    }
}
