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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The text of a draft is BBCode, no HTML: strip_tags() cut it at a "<", so a draft with only "<3" was refused as empty, and the list
 * named the draft "I <3 this forum" of a reply "I". (Agora uses this layout; the list escapes the text.)
 */
final class DraftsTextTest extends UnitTestCase
{
    public function testTheTextOfADraftIsNotCut(): void
    {
        $this->assertStringNotContainsString('strip_tags', Files::read('src/site/src/Controllers/Topic/TopicDraftsTrait.php'));

        $layout = Files::read('src/site/template/aurelia/layouts/topic/drafts/default.php');

        $this->assertStringNotContainsString('strip_tags', $layout);
        $this->assertStringContainsString("\$titleHtml = htmlspecialchars(\$title !== '' ? \$title", $layout);
    }

    /**
     * A draft which may not be posted any more cannot be opened: the list shows its text, escaped.
     */
    public function testTheListShowsTheTextOfADraft(): void
    {
        $this->assertStringContainsString(
            '<?php echo nl2br($this->escape((string) $draft->message), false); ?>',
            Files::read('src/site/template/aurelia/layouts/topic/drafts/default.php'),
        );
    }
    public function testTheListShowsThePrivateTextOfADraft(): void
    {
        $this->assertStringContainsString(
            '<?php echo nl2br($this->escape((string) $draft->private), false); ?>',
            Files::read('src/site/template/aurelia/layouts/topic/drafts/default.php'),
        );
    }
}
