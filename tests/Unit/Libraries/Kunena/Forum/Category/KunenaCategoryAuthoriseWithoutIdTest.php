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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Category;

use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Tests\Unit\Support\AuthoriseWithoutIdTrait;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A user without an id is a guest for a category (issue #10610). The question to the access plugins, which takes a number, stopped
 * with a TypeError. The actions with the rule Read are not here: that rule asks KunenaAccess for the categories of the user.
 */
final class KunenaCategoryAuthoriseWithoutIdTest extends UnitTestCase
{
    use AuthoriseWithoutIdTrait;

    private const array CACHES = ['_authcache', '_authfcache', 'authorised'];

    private static function category(): KunenaCategory
    {
        return self::bare(KunenaCategory::class, ['id' => self::CATEGORY, 'accesstype' => 'test', '_exists' => true]);
    }

    public function testHeDoesNotAdministerIt(): void
    {
        $this->assertAnswerOfAGuest(self::category(...), 'admin', 'COM_KUNENA_MODERATION_ERROR_NOT_ADMIN', 401, self::CACHES);
    }

    public function testAnActionOfEveryoneIsAllowed(): void
    {
        $this->assertAnswerOfAGuest(self::category(...), 'topic.post.attachment.delete', null, 0, self::CACHES);
    }

    public function testAnAccessPluginIsAskedForTheGuest(): void
    {
        $plugin = new class () {
            public array $asked = [];

            /**
             * @return  array<string, bool>
             */
            public function getAuthoriseActions(KunenaCategory $category, int $userid): array
            {
                $this->asked[] = $userid;

                return ['admin' => false];
            }
        };

        $this->replace(KunenaAccess::class, self::bare(KunenaAccess::class, ['accesstypes' => ['all' => [], 'test' => [$plugin]]]));

        $this->assertAnswerOfAGuest(self::category(...), 'admin', 'COM_KUNENA_NO_ACCESS', 401, ['_authcache', 'authorised']);
        $this->assertSame([0, 0], $plugin->asked);
    }
}
