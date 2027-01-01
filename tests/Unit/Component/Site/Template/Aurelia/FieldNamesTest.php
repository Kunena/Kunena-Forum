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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The fields which had no name for a screen reader: the status and the target of the actions below a list, the message of the quick
 * reply, and the fields of the form of the moderators (their labels named a box or nothing, so a click on them did nothing).
 */
final class FieldNamesTest extends UnitTestCase
{
    #[DataProvider('lists')]
    public function testTheListsBelowTheTopicsHaveAName(string $file, bool $status): void
    {
        $source = Files::read('src/site/template/' . $file . '/default.php');

        $this->assertStringContainsString('disabled="disabled" aria-label="\' . Text::_(\'COM_KUNENA_BULK_CHOOSE_DESTINATION\')', $source);

        if ($status) {
            $this->assertStringContainsString('disabled="disabled" aria-label="\' . Text::_(\'COM_KUNENA_BULK_SET_STATUS\')', $source);
        }
    }

    public static function lists(): array
    {
        return [
            'topics of Agora'      => ['agora/layouts/topic/list', true],
            'topics of Aurelia'    => ['aurelia/layouts/topic/list', true],
            'topics of a category' => ['aurelia/layouts/category/item', true],
            'posts'                => ['aurelia/layouts/message/list', false],
        ];
    }

    public function testTheMessageOfTheQuickReplyHasAName(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/message/edit/quickreply.php');

        $this->assertSame(substr_count($source, '<textarea'), substr_count($source, 'aria-label="\' . Text::_(\'COM_KUNENA_MESSAGE\')'));
    }

    public function testTheLabelsOfTheModerationFormNameTheirFields(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/moderate/default.php');

        foreach (['targetid' => 'kmod_targetid_field', 'subject' => 'ktitle_moderate_subject'] as $name => $id) {
            $this->assertMatchesRegularExpression('/<input type="text"(?=[^>]* id="' . $id . '")(?=[^>]* name="' . $name . '")/', $source);
            $this->assertMatchesRegularExpression('/for="' . $id . '">\s*<\?php echo Text::_/', $source);
        }

        foreach (['kmod_categories', 'kmod_topics'] as $id) {
            $this->assertMatchesRegularExpression('/for="' . $id . '">\s*<\?php echo Text::_/', $source);
            $this->assertStringContainsString("'" . $id . "'", $source . Files::read('src/site/src/Layout/Topic/TopicModerate.php'));
        }
    }
}
