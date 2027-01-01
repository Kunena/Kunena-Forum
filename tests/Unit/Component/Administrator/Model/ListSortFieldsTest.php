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

namespace Kunena\Tests\Unit\Component\Administrator\Model;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The choices of "Sort by" above the lists of the backend are columns which the model of the list knows: Joomla ignores another one. The
 * e-mail queue had "a.id", so "ID ascending" changed nothing.
 */
final class ListSortFieldsTest extends UnitTestCase
{
    #[TestWith(['attachments', 'Attachments'])]
    #[TestWith(['categories', 'Categories'])]
    #[TestWith(['logs', 'Logs'])]
    #[TestWith(['mailsqueues', 'Mailsqueues'])]
    #[TestWith(['ranks', 'Ranks'])]
    #[TestWith(['smilies', 'Smilies'])]
    #[TestWith(['trashs_messages', 'Trashs'])]
    #[TestWith(['trashs_topics', 'Trashs'])]
    #[TestWith(['users', 'Users'])]
    public function testTheModelKnowsTheColumns(string $form, string $model): void
    {
        $choices = [];

        foreach (simplexml_load_string(Files::read("src/admin/forms/filter_$form.xml"))->xpath('//field[@name="fullordering"]/option') as $option) {
            $choices[] = (string) preg_replace('/ (ASC|DESC)$/', '', (string) $option['value']);
        }

        $this->assertNotEmpty($choices);
        $this->assertSame(1, preg_match_all("/\\\$config\['filter_fields'\]\s*=\s*\[(.*?)\];/s", Files::read("src/admin/src/Model/{$model}Model.php"), $m));
        preg_match_all("/'([^']+)'/", $m[1][0], $fields);

        $this->assertSame([], array_values(array_diff(array_filter($choices), $fields[1])));
    }

    /**
     * And the other way: every heading which sorts a list is a choice of "Sort by". A page further, a search or another limit sends that choice: a
     * heading without one left it empty, and the list was back in its normal order (page 2 of another list).
     */
    #[TestWith(['attachments', 'attachments'])]
    #[TestWith(['categories', 'categories'])]
    #[TestWith(['logs', 'logs'])]
    #[TestWith(['mailsqueues', 'mailsqueues'])]
    #[TestWith(['ranks', 'ranks'])]
    #[TestWith(['smilies', 'smilies'])]
    #[TestWith(['users', 'users'])]
    public function testEveryHeadingIsAChoice(string $form, string $layout): void
    {
        $choices = [];

        foreach (simplexml_load_string(Files::read("src/admin/forms/filter_$form.xml"))->xpath('//field[@name="fullordering"]/option') as $option) {
            $choices[] = (string) $option['value'];
        }

        preg_match_all("/'searchtools\\.sort',\\s*'[^']*',\\s*'([^']+)'/", Files::read("src/admin/tmpl/$layout/default.php"), $headings);
        $this->assertNotEmpty($headings[1]);

        foreach (array_unique($headings[1]) as $column) {
            $this->assertContains("$column ASC", $choices);
            $this->assertContains("$column DESC", $choices);
        }
    }
}
