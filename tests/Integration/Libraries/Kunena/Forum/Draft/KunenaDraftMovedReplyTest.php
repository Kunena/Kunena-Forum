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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Draft;

use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The draft of a reply whose topic was merged with another one: the post replied to is in that topic now. The form of the reply takes only
 * the fields of its own topic and was empty, and the diagnostics deleted the draft, as its topic is gone.
 */
final class KunenaDraftMovedReplyTest extends LibraryTestCase
{
    private const int USER = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->replace(KunenaMessageHelper::class, '_instances', []);
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_drafts')->execute();
        $this->user(self::USER);
        // Post 5 was in topic 3, which was merged with topic 4.
        $this->insertRow('#__kunena_topics', ['id' => 4, 'category_id' => 2, 'subject' => 'Topic', 'first_post_id' => 4]);
        $this->insertRow('#__kunena_messages', ['id' => 5, 'thread' => 4, 'catid' => 2, 'parent' => 4, 'subject' => 'Topic']);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 5, 'message' => 'Text']);
    }

    private function draft(int $parent, int $message = 0): int
    {
        return KunenaDraftHelper::save(self::USER, ['subject' => 'Topic', 'message' => 'My reply'], $parent, 3, 0, $message);
    }

    public function testTheFieldsNameTheTopicWhereThePostIsNow(): void
    {
        $fields = KunenaDraftHelper::getFormFields($this->draft(5), self::USER);

        $this->assertSame('My reply', $fields['message']);
        $this->assertSame(4, $fields['_topic']);
    }

    public function testTheDiagnosticsKeepTheDraft(): void
    {
        $reply = $this->draft(5);
        $edit  = $this->draft(0, 5);
        $this->draft(99999);

        KunenaDiagnostics::delete('draftOrphaned');

        $this->assertSame([$reply, $edit], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_drafts ORDER BY id'), 'id')));
        $this->assertSame(0, KunenaDiagnostics::count('draftOrphaned'));
    }
}
