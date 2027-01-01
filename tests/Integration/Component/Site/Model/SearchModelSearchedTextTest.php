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

namespace Kunena\Tests\Integration\Component\Site\Model;

use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Site\Model\SearchModel;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use stdClass;

/**
 * The text in which the search looks for the words, on the real database: without the parts which the searcher may not see. A hit in
 * such a part tells him what is in it.
 */
final class SearchModelSearchedTextTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private function searched(string $message, bool $member, int $images = 1, int $files = 1, bool $moderator = false): string
    {
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => 2, 'userid' => 42]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => $message]);

        $me = $this->createStub(KunenaUser::class);
        $me->method('exists')->willReturn($member);
        $me->method('isModerator')->willReturn($moderator);
        (new ReflectionProperty(KunenaUser::class, 'userid'))->setValue($me, $member ? 7 : 0);

        $config                   = new stdClass();
        $config->showImgForGuest  = $images;
        $config->showFileForGuest = $files;

        $model = (new ReflectionClass(SearchModel::class))->newInstanceWithoutConstructor();

        foreach (['me' => $me, 'config' => $config] as $name => $value) {
            (new ReflectionProperty(SearchModel::class, $name))->setValue($model, $value);
        }

        $sql = (new ReflectionMethod(SearchModel::class, 'searchedText'))->invoke($model, $this->getDBDriver());

        return (string) $this->getDBDriver()
            ->setQuery("SELECT {$sql} FROM #__kunena_messages AS m INNER JOIN #__kunena_messages_text AS t ON t.mesid = m.id")
            ->loadResult();
    }

    public static function hidden(): array
    {
        return [
            'a block'                            => ['open [hide]secret[/hide] end'],
            'a block in a block'                 => ['open [hide]a[hide]b[/hide]secret[/hide] end'],
            'a closing tag in a block of code'   => ['open [hide]Use [code][/hide][/code] and secret[/hide] end'],
            'the same, over several lines'       => ["open [confidential]Use\n[code]\n[/confidential]\n[/code]\nsecret[/confidential] end"],
            'two blocks with such a closing tag' => ['open [hide]a [code][/hide][/code] [hide]b[/hide] secret[/hide] end'],
            // A text gets as many passes as it has opening tags: the blocks in blocks still go completely.
            'three blocks in each other'         => ['open [hide]a[hide]b[hide]c[/hide]d[/hide]secret[/hide] end'],
            'eight blocks in each other'         => ['open ' . str_repeat('[hide]x', 7) . '[hide]y' . str_repeat('[/hide]secret', 7) . '[/hide] end'],
            'the tags in capitals'               => ['open [HIDE]a[Hide]b[/hide]secret[/HIDE] end'],
            '[hidetext] in [hide]'               => ['open [hide]a[hidetext]b[/hidetext]secret[/hide] end'],
            '[confidential] with a value in one' => ['open [confidential=1]a[confidential]b[/confidential]secret[/confidential] end'],
            'two blocks, the second in a block'  => ['open [hide]a[/hide] [private]b[hide]c[/hide]secret[/private] end'],
        ];
    }

    /**
     * Nine blocks in each other: after the 8 passes, the block which is left is hidden up to the end of the text, as before.
     */
    public function testNineBlocksInEachOtherHideTheirText(): void
    {
        $text = $this->searched('open ' . str_repeat('[hide]x', 8) . '[hide]y' . str_repeat('[/hide]secret', 8) . '[/hide] end', false);

        $this->assertStringNotContainsString('secret', $text);
        $this->assertStringContainsString('open', $text);
    }

    /**
     * A moderator sees every part but [private]: the [hide] and [confidential] tags count for no pass, the [private] blocks in
     * each other still go completely.
     */
    public function testAModeratorFindsAllButThePrivateParts(): void
    {
        $text = $this->searched('open [hide]seen[/hide] [private]a[private]b[/private]secret[/private] [confidential]also[/confidential] end', true, 1, 1, true);

        $this->assertStringNotContainsString('secret', $text);
        $this->assertStringContainsString('seen', $text);
        $this->assertStringContainsString('also', $text);
        $this->assertStringContainsString('end', $text);
    }

    #[DataProvider('hidden')]
    public function testAGuestFindsNothingOfAHiddenPart(string $message): void
    {
        $text = $this->searched($message, false);

        $this->assertStringNotContainsString('secret', $text);
        $this->assertStringContainsString('open', $text);
        $this->assertStringContainsString('end', $text);
    }

    public static function open(): array
    {
        return [
            'never closed'                      => ['open [hide]secret'],
            'never closed, with a value'        => ['open [confidential=1]secret'],
            'closed, then one never closed'     => ['open [hide]a[/hide] [hide]secret'],
            'crossed with another block'        => ['open [hide][confidential]secret[/hide][/confidential]'],
            'over several lines'                => ["open [private]
a
secret"],
            'closed by the tag of another kind' => ['open [hide]secret[/confidential]'],
        ];
    }

    /**
     * The page hides a block which is still open up to the end of the text: so does the search.
     */
    #[DataProvider('open')]
    public function testAGuestFindsNothingOfABlockWhichIsStillOpen(string $message): void
    {
        $text = $this->searched($message, false);

        $this->assertStringNotContainsString('secret', $text);
        $this->assertStringContainsString('open', $text);
    }

    public function testAMemberFindsNothingOfAConfidentialPartWhichIsStillOpen(): void
    {
        $this->assertStringNotContainsString('secret', $this->searched('open [confidential]secret', true));
    }

    public function testTheTextBetweenTwoBlocksIsFound(): void
    {
        $this->assertStringContainsString('public', $this->searched('[hide]a[/hide] public [hide]b[/hide]', false));
    }

    public function testAGuestFindsNoNameOfAHiddenFile(): void
    {
        $message = 'open [attachment=12]secret.pdf[/attachment] [img]https://a.example/secret.png[/img] [file]secret.zip[/file] end';

        $this->assertStringNotContainsString('secret', $this->searched($message, false, 0, 0));
    }

    public function testTheNamesAreFoundWhenTheyAreShown(): void
    {
        $this->assertStringContainsString('name.pdf', $this->searched('open [attachment=12]name.pdf[/attachment] end', false));
    }

    public function testAMemberFindsThem(): void
    {
        $this->assertStringContainsString('name.pdf', $this->searched('open [attachment=12]name.pdf[/attachment] end', true, 0, 0));
    }

    public static function heavyTexts(): array
    {
        return [
            'images which are never closed'        => [str_repeat('[img]', 13000) . '[/img]'],
            'images without a bracket'             => [str_repeat('[img ', 13000) . '[/img'],
            'an image, then many never closed'     => ['[img]a[/img]' . str_repeat('[img]', 13000)],
            'many images'                          => [str_repeat('[img]a[/img]', 5400)],
            'hidden parts which are never closed'  => [str_repeat('[hide]', 10900)],
            'hidden parts without a bracket'       => [str_repeat('[hide ', 10900)],
            'a few of them in a long text'         => [str_repeat('[hide ' . str_repeat('a', 640), 100)],
            'many hidden parts'                    => [str_repeat('[hide]a[/hide]', 4600)],
            'a hundred, and a closing tag'         => [str_repeat('[hide]a[/hide]', 100) . '[/hide]' . str_repeat('a', 60000)],
            'closing tags'                         => ['[hide]a' . str_repeat('[/hide]', 9000)],
            'a long hidden part'                   => ['[hide]' . str_repeat('a', 65000) . '[/hide]'],
            'brackets in a hidden part'            => ['[hide]' . str_repeat('[', 65000) . '[/hide]'],
            'brackets in an image'                 => ['[img]' . str_repeat('[', 65000) . '[/img]'],
            'the marks of the expressions'         => ['[hide]a[/hide]' . str_repeat("\x01", 60000)],
            'words of four bytes in a hidden part' => ['[hide]' . str_repeat('😀', 16000) . '[/hide]'],
        ];
    }

    /**
     * The database gives up on an expression which takes too many steps (an error for the whole search): one message with a few thousand
     * open tags was enough, and the guests found nothing any more.
     */
    #[DataProvider('heavyTexts')]
    public function testNoMessageBreaksTheSearch(string $message): void
    {
        $start = microtime(true);
        $this->searched($message, false, 0, 0);

        $this->assertLessThan(3, microtime(true) - $start);
    }

    /**
     * A message of the maximum length with some hidden parts is still searched.
     */
    public function testALongMessageWithHiddenPartsIsSearched(): void
    {
        $text = $this->searched(str_repeat('open [hide]secret[/hide] ' . str_repeat('lorem ', 200), 50) . 'end', false);

        $this->assertStringNotContainsString('secret', $text);
        $this->assertStringContainsString('open', $text);
        $this->assertStringContainsString('end', $text);
    }

    public function testTheTextBetweenTwoImagesIsFound(): void
    {
        $text = $this->searched('[img]https://a.example/secret.png[/img] public [img=1]https://a.example/secret.png[/IMG ] end', false, 0, 0);

        $this->assertStringNotContainsString('secret', $text);
        $this->assertStringContainsString('public', $text);
        $this->assertStringContainsString('end', $text);
    }

    /**
     * Posts of the same second had no order of their own: one could be on two pages of the results, and another on none.
     */
    public function testPostsOfTheSameMomentHaveAnOrder(): void
    {
        foreach ([3, 1, 2] as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => 1, 'catid' => 2, 'userid' => 42, 'subject' => 'S', 'time' => 1000]);
        }

        $model = (new ReflectionClass(SearchModel::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(SearchModel::class, '__state_set'))->setValue($model, true);

        foreach (['title', 'views', 'forum', 'lastpost'] as $sort) {
            foreach (['dec' => [3, 2, 1], 'inc' => [1, 2, 3]] as $order => $expected) {
                $model->setState('query.order', $order);
                $model->setState('query.sortby', $sort);
                $by  = (new ReflectionMethod(SearchModel::class, 'buildOrderBy'))->invoke($model);
                $ids = array_column($this->fetchAll('SELECT m.id FROM #__kunena_messages AS m ORDER BY ' . $by), 'id');

                $this->assertSame($expected, array_map(intval(...), $ids), $sort . ' ' . $order);
            }
        }
    }
}
