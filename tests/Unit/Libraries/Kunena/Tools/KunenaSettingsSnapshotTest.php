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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaCategoryTransfer;
use Kunena\Forum\Libraries\Tools\KunenaSettingsSnapshot as S;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Settings snapshot" shows the settings which differ from the defaults and moves them to another site; the keys,
 * passwords and the e-mail address of the forum never leave their site.
 */
final class KunenaSettingsSnapshotTest extends UnitTestCase
{
    public function testTheSettingsWhichDifferFromTheDefaults(): void
    {
        $defaults = ['boardTitle' => 'Kunena', 'pubWrite' => '0', 'maxLinks' => '6', 'ebayApiKey' => ''];
        $current  = ['boardTitle' => 'My forum', 'pubWrite' => false, 'maxLinks' => 6, 'ebayApiKey' => 'SECRET'];

        $this->assertSame(['boardTitle' => ['value' => 'My forum', 'default' => 'Kunena']], S::changed($current, $defaults));
    }

    public function testTheSettingsWhichStayOnTheirSite(): void
    {
        foreach (['googleMapApiKey', 'ebayApiKey', 'blueskyappPasswordOfApp', 'XConsumerKey', 'XConsumerSecret', 'stopForumSpamKey', 'email'] as $name) {
            $this->assertTrue(S::isPrivate($name), $name);
        }

        $this->assertFalse(S::isPrivate('boardTitle'));
    }

    public function testTheFileHasNoSecret(): void
    {
        $json = S::export(['boardTitle' => 'My forum', 'stopForumSpamKey' => 'SECRET', 'email' => 'me@example.org'], '8.0.0', '2026-11-25 10:00:00');

        $this->assertStringNotContainsString('SECRET', $json);
        $this->assertStringNotContainsString('me@example.org', $json);
        $this->assertSame(['boardTitle' => 'My forum'], S::read($json));
    }

    public function testAFileWhichIsNoSnapshot(): void
    {
        $this->assertNull(S::read('{"settings": {"a": 1}}'));
        $this->assertNull(S::read('not json'));
        $this->assertNull(S::read(str_repeat(' ', S::MAX_FILE + 1)));
        // An object or a list of lists is no value of a setting.
        $this->assertSame(['a' => 1], S::read('{"kunena": "8.0", "settings": {"a": 1, "c": {"x": 1}, "d": [[1]]}}'));
    }

    /**
     * The settings with several choices (latestCategory, rssIncludedCategories, rssExcludedCategories) are lists: the import
     * dropped them without a word, and the export had them as changed while they had their default (["0"] and "0").
     */
    public function testTheSettingsWithSeveralChoices(): void
    {
        $this->assertSame(['latestCategory' => ['3', '5']], S::read('{"kunena": "8.0", "settings": {"latestCategory": ["3", "5"]}}'));
        $this->assertSame([], S::changed(['latestCategory' => ['0']], ['latestCategory' => '0']));
        $this->assertSame(
            ['latestCategory' => ['from' => ['0'], 'to' => ['3', '5']]],
            S::preview(['latestCategory' => ['3', '5']], ['latestCategory' => ['0']])['changes'],
        );
    }

    /**
     * A snapshot is not checked by the form of the configuration: a number setting with a text, a list or a value out of the
     * range of its field is ignored. "thankYouMax": "abc" was saved, and every page of a topic was an error (array_slice with a
     * text); [5] for the messages per page went into a LIMIT.
     */
    public function testANumberWhichDoesNotFitItsFieldIsIgnored(): void
    {
        $ranges = S::rangesOf(\dirname(__DIR__, 5) . '/src/admin/config.xml');

        $this->assertArrayHasKey('messagesPerPage', $ranges);

        $current = ['thankYouMax' => '10', 'messagesPerPage' => '6', 'userEditTimeGrace' => '600', 'boardTitle' => 'Forum'];
        $preview = S::preview(
            ['thankYouMax' => 'abc', 'messagesPerPage' => [5], 'userEditTimeGrace' => '-5', 'boardTitle' => 'New'],
            $current,
            $ranges,
        );

        $this->assertSame(['boardTitle' => ['from' => 'Forum', 'to' => 'New']], $preview['changes']);
        $this->assertSame(['messagesPerPage', 'thankYouMax', 'userEditTimeGrace'], $preview['ignored']);

        // A number in the range is taken.
        $this->assertSame(['messagesPerPage' => ['from' => '6', 'to' => '20']], S::preview(['messagesPerPage' => '20'], $current, $ranges)['changes']);
    }

    public function testThePreviewOfAnImport(): void
    {
        $current = ['boardTitle' => 'Old', 'pubWrite' => '0', 'stopForumSpamKey' => 'MINE'];
        $preview = S::preview(['boardTitle' => 'New', 'pubWrite' => 0, 'stopForumSpamKey' => 'THEIRS', 'unknownOption' => 1], $current);

        $this->assertSame(['boardTitle' => ['from' => 'Old', 'to' => 'New']], $preview['changes']);
        $this->assertSame(['stopForumSpamKey', 'unknownOption'], $preview['ignored']);
    }

    /**
     * The template of another site, which this one does not have, became the default: the forum fell back to Agora.
     */
    public function testATemplateWhichIsNotInstalledIsIgnored(): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');

        foreach (['no-such-template', '../agora', ['agora']] as $template) {
            $this->assertSame(['changes' => [], 'ignored' => ['template']], S::preview(['template' => $template], ['template' => 'agora']));
        }

        $this->assertSame([], KunenaCategoryTransfer::configChanges(['template' => 'agora'], ['template' => 'no-such-template']));
        $this->assertSame(['template' => 'aurelia'], KunenaCategoryTransfer::configChanges(['template' => 'agora'], ['template' => 'aurelia']));
        $this->assertArrayHasKey('template', S::preview(['template' => 'aurelia'], ['template' => 'agora'])['changes']);
    }
}
