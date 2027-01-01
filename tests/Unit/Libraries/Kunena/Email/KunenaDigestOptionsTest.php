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

namespace Kunena\Tests\Unit\Libraries\Kunena\Email;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The digest follows the options of the e-mails of the forum, as the e-mails of the subscriptions: the text of the posts only with
 * "Include post contents" (it had a part of each post with the option off), and the name of the sender of the forum's e-mails
 * (it was the title of the board). (The digest sends e-mails: its code is read.)
 */
final class KunenaDigestOptionsTest extends UnitTestCase
{
    private function send(): string
    {
        $source = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Email/KunenaDigest.php'));
        $start  = strpos($source, 'public static function send(KunenaUser $user, array $ids): bool');

        $this->assertNotFalse($start);

        return substr($source, $start);
    }

    public function testTheTextOfThePostsFollowsTheOptionIncludePostContents(): void
    {
        $this->assertStringContainsString("\$excerpt = \$config->mailFull ? mb_substr(", $this->send());
    }

    public function testTheSenderIsTheSenderNameOfTheForum(): void
    {
        $this->assertStringContainsString("!empty(\$config->emailSenderName) ? MailHelper::cleanAddress((string) \$config->emailSenderName) : (string) \$config->boardTitle", $this->send());
    }
}
