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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A list of a tool which stops at its limit says so: the rest was left out without a word, "500 polls" were all the polls, and deleted
 * records came back with the next page.
 */
final class ToolsCutListsTest extends UnitTestCase
{
    public function testAListWhichIsCutSaysSo(): void
    {
        $lines = [
            'polls'         => ["if (\count(\$polls) >= KunenaPollsOverview::LIST_LIMIT)", "'COM_KUNENA_TOOLS_TRANSLATIONS_FIRST_N', KunenaPollsOverview::LIST_LIMIT"],
            'profilespam'   => ["if (\count(\$items) >= KunenaProfileSpam::LIST_LIMIT)", "'COM_KUNENA_TOOLS_TRANSLATIONS_FIRST_N', KunenaProfileSpam::LIST_LIMIT"],
            'duplicates'    => ["if (\count(\$groups) >= KunenaDuplicatePosts::LIST_LIMIT)", "'COM_KUNENA_TOOLS_TRANSLATIONS_FIRST_N', KunenaDuplicatePosts::LIST_LIMIT"],
            'spam'          => ["if (\count(\$suspects) >= KunenaSpamFinder::LIST_LIMIT)", "'COM_KUNENA_TOOLS_TRANSLATIONS_FIRST_N', KunenaSpamFinder::LIST_LIMIT"],
            'translations'  => ["if (\count(\$detail['problems']) > KunenaTranslationCheck::LIST_LIMIT)"],
            'orphanfiles'   => ["'COM_KUNENA_TOOLS_N_MORE', \count(\$this->tool['missing']) - \$limit"],
            'contentlimits' => [
                "'COM_KUNENA_TOOLS_N_MORE', \$report['attachmentsTotal'] - \count(\$report['attachments'])",
                "'COM_KUNENA_TOOLS_N_MORE', \$report['signaturesTotal'] - \count(\$report['signatures'])",
            ],
        ];

        foreach ($lines as $page => $expected) {
            foreach ($expected as $line) {
                $this->assertStringContainsString($line, Files::read('src/admin/tmpl/tools/' . $page . '.php'), $page);
            }
        }
    }
}
