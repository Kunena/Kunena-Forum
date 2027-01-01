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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The delete for good of messages does not take their files off the topic itself: the topic counts the files of its visible posts again
 * (KunenaTopic::update()), and a post of the trash was taken off twice. (The tasks need a whole site: their code is read.)
 */
final class TopicsPermdelPostsAttachmentsTest extends UnitTestCase
{
    public function testTheTopicCountsItsFilesItself(): void
    {
        foreach (['TopicsController.php', 'Topic/TopicModerationTrait.php'] as $file) {
            $this->assertStringNotContainsString('->attachments = max(0, (int) $topic->attachments - $files)', Files::read('src/site/src/Controllers/' . $file), $file);
        }

        $this->assertStringContainsString('$this->attachments = $this->countAttachments();', Files::read('src/libraries/kunena/src/Forum/Topic/KunenaTopic.php'));
    }
}
