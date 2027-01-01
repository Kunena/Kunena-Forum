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

namespace Kunena\Tests\Integration\Libraries\Kunena\Attachment;

use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * The types of files which a user may upload.
 */
final class KunenaAttachmentHelperExtensionsTest extends ControllerTestCase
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

    /**
     * Uploads for moderators: the form of a new topic had none for a moderator who opened it from another category than his own.
     */
    public function testTheFormOfANewTopicHasTheUploadsOfTheCategoryWhichCanBeChosen(): void
    {
        $this->setting(['imageTypes' => 'jpg', 'fileTypes' => 'txt', 'imageUpload' => 'moderator', 'fileUpload' => 'moderator']);

        $this->assertFalse(KunenaAttachmentHelper::getExtensions(self::CATEGORY, 11));

        foreach ([0, self::CATEGORY, self::OTHER_CATEGORY] as $category) {
            $this->assertSame(['jpg', 'txt'], KunenaAttachmentHelper::getExtensionsForNewTopic($category, 11), "category $category");
            $this->assertFalse(KunenaAttachmentHelper::getExtensionsForNewTopic($category, 10));
        }

        $this->setting(['imageUpload' => '', 'fileUpload' => '']);
        $this->assertFalse(KunenaAttachmentHelper::getExtensionsForNewTopic(self::OTHER_CATEGORY, 11));
        $this->assertStringContainsString(
            'KunenaAttachmentHelper::getExtensionsForNewTopic($this->category)',
            Files::read('src/site/src/Controller/Topic/Form/Create/TopicFormCreateDisplay.php'),
        );
    }
}
