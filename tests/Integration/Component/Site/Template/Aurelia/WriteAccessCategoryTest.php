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

namespace Kunena\Tests\Integration\Component\Site\Template\Aurelia;

use Closure;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Integration\LibraryTestCase;
use Kunena\Tests\Unit\Support\Files;
use ReflectionClass;

/**
 * The box "Forum Access" (the template option "Write Access") of the page of a category: the layout took the id of the category as
 * the id of a topic, so the box told the rights in the category of an unrelated topic, or "Not allowed" when there was none.
 */
class WriteAccessCategoryTest extends LibraryTestCase
{
    private const LAYOUTS = 'src/site/template/aurelia/layouts/';

    protected array $settings = ['template' => 'agora', 'imageUpload' => 'registered', 'fileUpload' => '', 'userEdit' => 1, 'readOnly' => 0];

    public function testTheBoxTellsTheRightsInTheCategoryOfThePage(): void
    {
        // The topic with the number of the category is in another category, where the visitor may do nothing.
        $this->insertRow('#__kunena_topics', ['id' => 7, 'category_id' => 8, 'subject' => 'Elsewhere']);
        $this->replace(KunenaCategoryHelper::class, '_instances', [8 => $this->category(8, [])]);

        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getInput')->willReturn(new Input());
        $application->method('getDispatcher')->willReturn(Factory::$application->getDispatcher());
        Factory::$application = $application;

        $template         = (new ReflectionClass(KunenaTemplate::class))->newInstanceWithoutConstructor();
        $template->params = new Registry(['topicicontype' => 'fa']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $output = $this->render($this->category(7, ['topic.create', 'topic.reply', 'topic.post.attachment.createimage']));

        $this->assertSame(
            [
                'COM_KUNENA_ACCESS_ALLOWED COM_KUNENA_ACCESS_ALLOWED_CREATETOPIC',
                'COM_KUNENA_ACCESS_ALLOWED COM_KUNENA_ACCESS_ALLOWED_REPLY',
                'COM_KUNENA_ACCESS_ALLOWED COM_KUNENA_ACCESS_ALLOWED_IMAGE_ADDATTACH',
                'COM_KUNENA_ACCESS_NOTALLOWED COM_KUNENA_ACCESS_ALLOWED_ADDATTACH',
            ],
            $output
        );
    }

    public function testThePageOfACategoryGivesItsCategory(): void
    {
        $this->assertStringContainsString("subLayout('Widget/Writeaccess')->set('category', \$this->category)", Files::read(self::LAYOUTS . 'category/item/default.php'));
    }

    private function category(int $id, array $allowed): KunenaCategory
    {
        $category = $this->createStub(KunenaCategory::class);
        $category->method('isAuthorised')->willReturnCallback(static fn ($action) => \in_array($action, $allowed, true));
        $category->method('tryAuthorise')->willReturnCallback(static fn ($action) => \in_array($action, $allowed, true) ? null : new \Exception('no'));
        $category->method('exists')->willReturn(true);

        return $category;
    }

    /**
     * The lines of the box.
     */
    private function render(KunenaCategory $category): array
    {
        $layout = new class ($category) {
            public int $id = 7;

            public function __construct(public KunenaCategory $category)
            {
            }

            public function escape($text): string
            {
                return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
            }
        };

        $file = Files::path(self::LAYOUTS . 'widget/writeaccess/default.php');

        ob_start();

        try {
            Closure::bind(function () use ($file): void {
                include $file;
            }, $layout)();
        } finally {
            $output = ob_get_clean();
        }

        preg_match_all('/<li>(.*?)<\/li>/s', $output, $lines);

        return array_map(static fn ($line) => trim(preg_replace('/\s+/', ' ', strip_tags($line))), $lines[1]);
    }
}
