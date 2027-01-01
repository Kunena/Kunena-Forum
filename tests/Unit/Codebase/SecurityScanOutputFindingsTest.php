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

namespace Kunena\Tests\Unit\Codebase;

use Kunena\Forum\Administrator\Controller\TemplateController;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The findings of the security scan of 1 December 2026 about values of settings which were put in a page as they are, and about
 * the names of files (see SecurityScanFindingsTest for the others).
 */
final class SecurityScanOutputFindingsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    /** F5: the icon set of a category is the name of one folder; an administrator of one category saved a text with a quote. */
    public function testTheIconSetOfACategoryIsTheNameOfOneFolder(): void
    {
        $category = Files::read('src/libraries/kunena/src/Forum/Category/KunenaCategory.php');
        $this->assertStringContainsString("if (empty(\$this->iconset) || preg_match('/^[\\w\\-]+\$/D', (string) \$this->iconset) !== 1) {", $category);

        foreach (['default', 'my-set_2'] as $name) {
            $this->assertMatchesRegularExpression('/^[\w\-]+$/D', $name, $name);
        }

        foreach (['x" onerror="alert(1)', '../../x', "default\n", 'a/b', ''] as $name) {
            $this->assertDoesNotMatchRegularExpression('/^[\w\-]+$/D', $name, $name);
        }

        $template = Files::read('src/libraries/kunena/src/Template/KunenaTemplate.php');
        $this->assertStringContainsString("htmlspecialchars(Uri::root() . 'media/kunena/topic_icons/' . \$categoryIconset . '/' . \$icon->src, ENT_QUOTES, 'UTF-8')", $template);
        $this->assertStringContainsString("htmlspecialchars(\$iconurl, ENT_QUOTES, 'UTF-8') . '\" alt=\"Topic-icon\" />'", $template);
    }

    /** F7: the credits of the template in the footer of every page are text and an http address. */
    public function testTheCreditsOfTheTemplateAreTextAndAnHttpAddress(): void
    {
        $source = Files::read('src/libraries/kunena/src/Controller/Application/Display.php');

        $this->assertStringContainsString("\$safeLink = preg_match('#^https?://#i', trim(\$templateLink)) === 1 ? trim(\$templateLink) : '#';", $source);
        $this->assertStringContainsString("htmlspecialchars(\$templateText . ' ' . \$templateName, ENT_QUOTES, 'UTF-8')", $source);
        $this->assertStringNotContainsString("<a href =\"' . \$templateLink . '\"", $source);
        $this->assertDoesNotMatchRegularExpression('#^https?://#i', 'javascript:alert(1)');
    }

    /** F9: the icon colours stand in a style block of every page; only a colour is put there. */
    public function testTheIconColoursAreColours(): void
    {
        $source = Files::read('src/site/template/aurelia/template.php');

        $this->assertStringContainsString("\$iconcolor = self::cssColor(\$this->params->get('IconColor'));", $source);
        $this->assertStringContainsString("\$iconcolornew = self::cssColor(\$this->params->get('IconColorNew'));", $source);
        $this->assertSame(1, preg_match("/return preg_match\\('(.+?)', \\\$value\\) === 1 \\? \\\$value : '';/", $source, $m));

        // The pattern of the source, as PHP reads it between single quotes.
        $pattern = str_replace('\\\\', '\\', $m[1]);

        foreach (['red', '#fff', '#12ab34', 'rgb(1, 2, 3)', 'rgba(1,2,3,0.5)', 'hsl(120 50% 50%)', 'var(--bs-primary)'] as $colour) {
            $this->assertMatchesRegularExpression($pattern, $colour, $colour);
        }

        foreach (['red}</style><script>alert(1)</script>', 'red;} body{display:none', 'url(javascript:alert(1))', "red\n", 'expression(alert(1))', '#ggg'] as $value) {
            $this->assertDoesNotMatchRegularExpression($pattern, $value, $value);
        }
    }

    /** F12, F50: two settings of the template in the attributes of the reply forms are numbers. */
    public function testTheSettingsInTheReplyFormsAreNumbers(): void
    {
        foreach (['quickreply', 'full'] as $layout) {
            $source = Files::read("src/site/template/aurelia/layouts/message/edit/{$layout}.php");

            $this->assertStringNotContainsString("<?php echo \$template->params->get('SubjectLengthMessage'); ?>", $source, $layout);
            $this->assertStringNotContainsString("<?php echo \$template->params->get('disableEmoticons', '0'); ?>", $source, $layout);
            $this->assertStringContainsString("<?php echo (int) \$template->params->get('SubjectLengthMessage') ?: ''; ?>", $source, $layout);
            $this->assertStringContainsString("<?php echo (int) \$template->params->get('disableEmoticons', '0'); ?>", $source, $layout);
        }
    }

    /** F15: the address of a SoundCloud tag and an address which is not linked are encoded where they are put in the page. */
    public function testTheAddressOfSoundCloudIsEncoded(): void
    {
        $source = Files::read('src/libraries/kunena/src/BBCode/KunenaBBCode.php');

        $this->assertStringContainsString("player/?url=' . rawurlencode(html_entity_decode(\$url, ENT_QUOTES, 'UTF-8')) . '&amp;auto_play=false", $source);
        $this->assertStringNotContainsString("player/?url=' . \$content . '", $source);
        $this->assertStringContainsString("return htmlspecialchars((string) \$text, ENT_QUOTES, 'UTF-8', false);", $source);
        $this->assertStringNotContainsString('"', rawurlencode('https://soundcloud.com/a" onload="x'));
    }

    /** F17: the name of a style file of the editor of the backend has one extension (x.php.scss was written). */
    public function testTheNameOfAStyleFileHasOneExtension(): void
    {
        $controller = self::bare(TemplateController::class);

        $this->assertTrue(self::invoke($controller, 'isSafeFilename', 'custom.scss', 'scss'));
        $this->assertTrue(self::invoke($controller, 'isSafeFilename', '_my-vars_2.SCSS', 'scss'));
        $this->assertTrue(self::invoke($controller, 'isSafeFilename', 'rating-min.css', 'css'));

        foreach (['k.php.scss', 'x.phtml.scss', '../x.scss', 'a/b.scss', 'x.css', '.scss', "x.scss\n", ''] as $name) {
            $this->assertFalse(self::invoke($controller, 'isSafeFilename', $name, 'scss'), $name);
        }

        $this->assertFalse(self::invoke($controller, 'isSafeFilename', ['x.scss'], 'scss'));
    }

    /** F23: the address of the image of a rank is encoded, and its file name is the name of a file. */
    public function testTheImageOfARankIsEncoded(): void
    {
        $user = Files::read('src/libraries/kunena/src/User/KunenaUser.php');

        $this->assertSame(2, substr_count($user, "'<img loading=lazy src=\"' . htmlspecialchars((string) \$url, ENT_QUOTES, 'UTF-8') . '\"' . \$size"));
        $this->assertStringNotContainsString("src=\"' . \$url . '\"' . \$size", $user);

        $this->assertStringContainsString("preg_replace('/[^\\w\\-. ()]/u', '', basename(", Files::read('src/admin/src/Controller/RankController.php'));
        $this->assertSame('x.png onerroreval(atob()) a', preg_replace('/[^\w\-. ()]/u', '', 'x.png" onerror="eval(atob(\'\'))" a="'));
        $this->assertSame('rank (2).png', preg_replace('/[^\w\-. ()]/u', '', 'rank (2).png'));
    }

    /** F25: the selector of the active menu item is a JavaScript text; a single quote in it ended the text. */
    public function testTheActiveMenuItemIsAJavaScriptText(): void
    {
        $source = Files::read('src/libraries/kunena/src/Template/KunenaTemplate.php');

        $this->assertStringContainsString('$id = json_encode((string) $this->config->activeMenuItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);', $source);
        $this->assertStringNotContainsString('htmlspecialchars($this->config->activeMenuItem, ENT_COMPAT', $source);

        // The setting is a class name ("Active menu class name"): a selector only found nothing.
        $this->assertStringContainsString('document.querySelector(" . $id . ") || document.getElementsByClassName(" . $id . ")[0]', $source);

        $encoded = json_encode(".x');alert(document.domain);//</script>", JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString("'", $encoded);
        $this->assertStringNotContainsString('<', $encoded);
        $this->assertSame('"', $encoded[0]);
    }
}
