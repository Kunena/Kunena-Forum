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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaUserCleanup as C;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Clean up a user" reads its options from the request: only known values, and nothing changes by default.
 */
final class KunenaUserCleanupTest extends UnitTestCase
{
    public function testTheDefaultsKeepEverything(): void
    {
        $options = C::options([]);

        $this->assertSame(['messages' => C::MESSAGES_KEEP, 'attachments' => false, 'profile' => false, 'account' => C::ACCOUNT_KEEP], $options);
        $this->assertFalse(C::hasAction($options));
    }

    public function testAnUnknownValueKeeps(): void
    {
        $options = C::options(['messages' => 'purge', 'account' => 'delete']);

        $this->assertSame(C::MESSAGES_KEEP, $options['messages']);
        $this->assertSame(C::ACCOUNT_KEEP, $options['account']);
    }

    public function testTheChosenActions(): void
    {
        $options = C::options(['messages' => 'delete', 'attachments' => '1', 'profile' => '1', 'account' => 'block']);

        $this->assertSame(['messages' => C::MESSAGES_DELETE, 'attachments' => true, 'profile' => true, 'account' => C::ACCOUNT_BLOCK], $options);
        $this->assertTrue(C::hasAction($options));
        $this->assertTrue(C::hasAction(C::options(['account' => 'ban'])));
        $this->assertTrue(C::hasAction(C::options(['messages' => 'trash'])));
    }

    public function testNoUserHasNoSummary(): void
    {
        $this->assertNull(C::summary(0));
        $this->assertNull(C::summary(-3));
    }

    /**
     * "Move to the trash" leaves the messages which are deleted already: they were counted as trashed again, and a message deleted
     * with its topic (3) became deleted on its own (2), which the restore of the topic left deleted. "Delete for good" still takes
     * them. (The messages need the database: the code is read.)
     */
    public function testTheTrashLeavesTheDeletedMessages(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Tools/KunenaUserCleanup.php'));

        $check = strpos($source, "if (\$options['messages'] !== self::MESSAGES_DELETE && (int) \$message->hold >= KunenaForum::DELETED) {\n                    continue;");
        $trash = strpos($source, '$message->publish(KunenaForum::DELETED)');

        $this->assertNotFalse($check);
        $this->assertLessThan($trash, $check);
    }

    /**
     * The file of a message goes through the message, as in the other removals of a file: the topic kept its number of files (the
     * clip of the lists) and the text its tag, shown as the bare file name. (The messages need the database: the code is read.)
     */
    public function testTheFileOfAMessageIsRemovedThroughTheMessage(): void
    {
        $helper = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Attachment/KunenaAttachmentHelper.php'));

        $this->assertStringContainsString('$message->removeAttachments([(int) $attachment->id]);', $helper);
        $this->assertStringContainsString('$attachment->removeBBCodeInMessage($message->message)', $helper);
        $this->assertStringContainsString('return $message->save();', $helper);

        // Also the tools which delete the files over the limits and the ones whose file is missing.
        foreach (['KunenaUserCleanup', 'KunenaContentLimits', 'KunenaMissingAttachments', 'KunenaOrphanFiles'] as $tool) {
            $source = Files::read('src/libraries/kunena/src/Tools/' . $tool . '.php');

            $this->assertStringContainsString('KunenaAttachmentHelper::deleteWithTag(', $source, $tool);
            $this->assertDoesNotMatchRegularExpression('/(?:\$attachment|\(\$id\))->delete\(\)/', $source, $tool);
        }
    }
}
