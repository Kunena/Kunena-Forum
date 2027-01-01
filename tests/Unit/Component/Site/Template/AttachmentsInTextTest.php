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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A file which was put into the text and whose tag was taken out again is in the list under the post. The history under the form of a reply
 * looked only at the mark of the editor, so the file was in neither. (The layouts need a whole site: their code is read, and
 * message-attachments-card.cy.js opens the page of the topic.)
 */
final class AttachmentsInTextTest extends UnitTestCase
{
    public static function layouts(): array
    {
        return ['the post' => ['message/item/attachments'], 'the history' => ['topic/edit/history']];
    }

    #[DataProvider('layouts')]
    public function testTheTextDecidesNotTheMarkOfTheEditor(string $layout): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/' . $layout . '/default.php');

        $this->assertSame(2, substr_count($code, '!$attachment->isInText()'));
        $this->assertStringNotContainsString('$attachment->inline', $code);
    }
}
