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

namespace Kunena\Tests\Unit\Component\Site\Controllers;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * Two tasks of the topic controller which asked too little (they need a session and a request: their code is read):
 * - report: a banned user may read, not write, but his report still made a topic or an e-mail for every moderator;
 * - removeattachments: the file of a message was removed with the rule of the attachment alone (its uploader), so the author took
 *   the files out of a post which he may edit no more (after the edit time, in a locked topic, in read only mode).
 */
final class TopicControllerReportAndFilesTest extends UnitTestCase
{
    private function task(string $name): string
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicController.php'));

        $this->assertSame(1, preg_match('/\n    public function ' . $name . '\(\)\s*\{(.*?)\n    \}\n/s', $source, $m), $name);

        return $m[1];
    }

    public function testABannedUserCannotReport(): void
    {
        $body   = $this->task('report');
        $banned = strpos($body, 'if (!$this->me->exists() || $this->me->isBanned() || $this->config->reportMsg == 0) {');

        $this->assertIsInt($banned);
        $this->assertLessThan(strpos($body, "\$target->tryAuthorise('read');"), $banned, 'Before anything of the report is made.');
    }

    public function testTheFileOfAMessageIsRemovedByWhoMayEditTheMessage(): void
    {
        $body = $this->task('removeattachments');

        $this->assertStringContainsString('$message  = (int) $instance->mesid ? $instance->getMessage() : null;', $body);
        $this->assertStringContainsString("\$editable = !\$message instanceof KunenaMessage || !\$message->exists() || \$message->isAuthorised('edit');", $body);
        $this->assertStringContainsString("if (\$editable && \$instance->isAuthorised('delete')) {", $body);
        $this->assertSame(1, substr_count($body, '$instance->delete()'), 'One place deletes the file.');
    }
    /**
     * The mail template of a report: one mailer went to every moderator, and Joomla adds the logo and the attachments of the template to it at each send. Its
     * links had the host of the request, not the address of the site.
     */
    public function testEveryModeratorGetsAMailOfHisOwnWithTheAddressOfTheSite(): void
    {
        $code = Files::read('src/site/src/Controllers/Topic/TopicReaderTrait.php');

        $this->assertStringContainsString("KunenaMailTemplate::send('com_kunena.reportmessage', \$language, clone \$mail, ", $code);
        $this->assertStringContainsString('KunenaRoute::siteHost() . $target->getPermaUrl(null, false)', $code);
        $this->assertStringNotContainsString("Uri::getInstance()->toString(['scheme', 'host', 'port'])", $code . Files::read('src/plugins/plg_kunena_reports/src/Extension/Reports.php'));
    }
}
