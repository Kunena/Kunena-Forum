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

namespace Kunena\Tests\Unit\Component\Administrator\Model;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The choices of "Sort by" above the lists of the backend are columns which the model of the list knows: Joomla ignores another one. The
 * e-mail queue had "a.id", so "ID ascending" changed nothing.
 */
class ListSortFieldsTest extends UnitTestCase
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
}
