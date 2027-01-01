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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An [article] gives nothing in the e-mails and in the activity streams, as the other tags of restricted content: the access to the
 * article was checked for who renders the post (the moderator who approves it, the queue of the mails), so an article of a restricted
 * access level went into the mail of every subscriber. (Without a site the old code fails on the application: it read the article.)
 */
final class KunenaBBCodeArticleMailTest extends UnitTestCase
{
    protected function setUp(): void
    {
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }
    }

    public static function renderings(): array
    {
        return [
            'a mail of a subscription' => [(object) ['context' => 'subscription', 'parent' => (object) []]],
            'an activity stream'       => [(object) ['context' => '', 'parent' => (object) ['forceSecure' => true]]],
        ];
    }

    #[DataProvider('renderings')]
    public function testAnArticleGivesNothing(object $bbcode): void
    {
        $library = self::bare(KunenaBBCodeLibrary::class);

        $this->assertSame('', $library->DoArticle($bbcode, BBCode::BBCODE_OUTPUT, 'article', 'full', [], '42'));
    }

    /**
     * A message shows 10 articles: a few thousand tags kept the server busy at every view of the topic. The next tag is its text, without
     * a query. (Without a site an article which is read fails on the application.)
     */
    public function testTheTagAfterTheLastArticleIsText(): void
    {
        $library = self::bare(KunenaBBCodeLibrary::class);
        $bbcode  = (object) ['context' => '', 'parent' => (object) [], 'articles' => KunenaBBCode::MAX_ARTICLES];
        $params  = ['_tag' => '[article=full]', '_endtag' => '[/article]'];

        $this->assertSame('[article=full]42[/article]', $library->DoArticle($bbcode, BBCode::BBCODE_OUTPUT, 'article', 'full', $params, '42'));
    }

    public function testEveryMessageHasItsOwnArticles(): void
    {
        $source = Files::read('src/libraries/kunena/src/BBCode/KunenaBBCode.php');

        $this->assertMatchesRegularExpression('/public function parse\(\$string\)\s*\{[^}]*\$this->articles\s*= 0;/', $source);
    }

    /**
     * On a site with several languages the link to an article of another language was one of the language of the page: Joomla answers 404.
     */
    public function testTheLinkHasTheLanguageOfTheArticle(): void
    {
        $this->assertStringContainsString(
            'RouteHelper::getArticleRoute($article->slug, $article->catslug, (string) $article->language)',
            Files::read('src/libraries/kunena/src/BBCode/Library/BBCodeLinksTrait.php'),
        );
    }
}
