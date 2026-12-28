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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The fields of the smaller pages of the backend have a name for a screen reader: their text stood beside them, or their label was empty.
 */
class BackendFieldNamesTest extends UnitTestCase
{
    public function testTheTextsBesideTheFieldsAreTheirLabels(): void
    {
        $fields = [
            'rank/edit'                  => ['rankImage' => null, 'krank-special' => 'rankSpecial'],
            'smiley/edit'                => ['smiley_url' => null, 'ksmiley-bar' => 'smileyEmoticonBar'],
            'tools/purgerestatements'    => ['reString' => 'reString'],
            'users/default_moderators'         => ['catidmodslist' => null],
            'users/default_subscribecatsusers' => ['catidsubscribelist' => null],
        ];

        foreach ($fields as $layout => $names) {
            $source = Files::read('src/admin/tmpl/' . $layout . '.php');

            foreach ($names as $id => $name) {
                $this->assertStringContainsString('<label for="' . $id . '"><?php echo Text::_(', $source, $layout);

                // The lists get their id from the model.
                if ($name !== null) {
                    $this->assertMatchesRegularExpression('/<input[^>]* id="' . $id . '"[^@]*?name="' . $name . '"/', $source, $layout);
                }
            }
        }
    }

    public function testTheFileOfAnEmoticonAndTheTemplatesHaveAName(): void
    {
        $this->assertMatchesRegularExpression('/<input type="file" id="file-upload"[^\n]* aria-label="/', Files::read('src/admin/tmpl/smilies/default.php'));
        $this->assertStringContainsString('<input type="radio" aria-label="<?php echo $this->escape($row->name); ?>"', Files::read('src/admin/tmpl/templates/default.php'));
    }

    public function testEveryFilterOfTheLogsAndTheRanksHasALabel(): void
    {
        foreach (['logs', 'ranks'] as $list) {
            $form = simplexml_load_string(Files::read('src/admin/forms/filter_' . $list . '.xml'));

            foreach ($form->xpath('//field') as $field) {
                $this->assertNotSame('', (string) $field['label'], $list . ': ' . $field['name']);
            }
        }
    }

    public function testTheTwoDialogsOfTheUsersShareNoId(): void
    {
        $dialogs = Files::read('src/admin/tmpl/users/default_moderators.php') . Files::read('src/admin/tmpl/users/default_subscribecatsusers.php');

        preg_match_all('/ id=["\']([^"\']+)["\']/', $dialogs, $ids);
        $this->assertSame(array_unique($ids[1]), $ids[1]);
    }
    /**
     * The button "Columns" of Joomla remembers the hidden columns by the name of the table, or by the title of the page: two tables under one
     * title shared them, and a column hidden in one of them hid another column of the other.
     */
    public function testTheTablesOfOnePageRememberTheirOwnColumns(): void
    {
        $names = [];

        foreach (['templates/default' => 2, 'trashs/messages' => 1, 'trashs/topics' => 1] as $file => $tables) {
            preg_match_all('/<table [^>]*data-name="([\w-]+)"/', Files::read("src/admin/tmpl/{$file}.php"), $found);
            $this->assertCount($tables, $found[1], $file);
            array_push($names, ...$found[1]);
        }

        $this->assertSame($names, array_unique($names));
    }
}
