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

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Tools\KunenaPermissionCheck;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The tool "Permission checker" asked only the category: it told that a guest may edit a message and say thank you, and that everybody
 * may say thank you when the thank yous are off. The message refuses all of these.
 */
final class KunenaPermissionCheckMessageTest extends LibraryTestCase
{
    protected array $settings = ['showThankYou' => 1];

    /**
     * May the user do the action, for a category which allows everything.
     */
    private function allowed(string $action, bool $guest): bool
    {
        $user = $this->createStub(KunenaUser::class);
        $user->method('exists')->willReturn(!$guest);
        $category = $this->createStub(KunenaCategory::class);
        $category->method('tryAuthorise')->willReturn(null);

        return KunenaPermissionCheck::check($category, $user)[$action]['allowed'];
    }

    public function testAGuestDoesNotEditNorSayThankYou(): void
    {
        $this->assertTrue($this->allowed('topic.reply', true));
        $this->assertTrue($this->allowed('topic.post.edit', false));
        $this->assertTrue($this->allowed('topic.post.thankyou', false));
        $this->assertFalse($this->allowed('topic.post.edit', true));
        $this->assertFalse($this->allowed('topic.post.thankyou', true));
    }

    public function testNobodySaysThankYouWhenItIsOff(): void
    {
        KunenaConfig::getInstance()->showThankYou = 0;

        $this->assertFalse($this->allowed('topic.post.thankyou', false));
    }
}
