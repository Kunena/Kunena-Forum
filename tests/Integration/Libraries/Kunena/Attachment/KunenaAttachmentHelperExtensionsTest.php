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

namespace Kunena\Tests\Integration\Libraries\Kunena\Attachment;

use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The types of files which a user may upload.
 */
class KunenaAttachmentHelperExtensionsTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(10);
        $this->user(11);
        // A moderator of the other category only.
        $this->insertRow('#__kunena_user_categories', ['user_id' => 11, 'category_id' => self::OTHER_CATEGORY, 'role' => 1, 'params' => '']);
        // The application, with a member.
        $this->runTask('ban', 10, [], 'wrong', 'site');
    }

    /**
     * Only images or only other files: the list of the form began or ended with a comma.
     */
    public function testOneOfTheTwoKindsGivesNoEmptyType(): void
    {
        $this->setting(['imageTypes' => 'jpg,png', 'fileTypes' => 'txt,pdf', 'imageUpload' => 'registered', 'fileUpload' => '']);
        $this->assertSame(['jpg', 'png'], KunenaAttachmentHelper::getExtensions(self::CATEGORY, 10));

        $this->setting(['imageTypes' => 'jpg,png', 'fileTypes' => 'txt,pdf', 'imageUpload' => '', 'fileUpload' => 'registered']);
        $this->assertSame(['txt', 'pdf'], KunenaAttachmentHelper::getExtensions(self::CATEGORY, 10));

        $this->setting(['imageUpload' => '', 'fileUpload' => '']);
        $this->assertFalse(KunenaAttachmentHelper::getExtensions(self::CATEGORY, 10));
    }
}
