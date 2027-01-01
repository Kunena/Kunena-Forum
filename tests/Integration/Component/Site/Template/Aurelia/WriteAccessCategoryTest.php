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

namespace Kunena\Tests\Integration\Component\Site\Template\Aurelia;

use Closure;
use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUser;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;

/**
 * The box "Forum Access" (the template option "Write Access") of the page of a category: the layout took the id of the category as
 * the id of a topic, so the box told the rights in the category of an unrelated topic, or "Not allowed" when there was none.
 */
final class WriteAccessCategoryTest extends LibraryTestCase
{
    private const string LAYOUTS = 'src/site/template/aurelia/layouts/';

    protected array $settings = ['template' => 'agora', 'imageUpload' => 'registered', 'fileUpload' => '', 'userEdit' => 1, 'readOnly' => 0];

    public function testTheBoxTellsTheRightsInTheCategoryOfThePage(): void
    {
        // The topic with the number of the category is in another category, where the visitor may do nothing.
        $this->insertRow('#__kunena_topics', ['id' => 7, 'category_id' => 8, 'subject' => 'Elsewhere']);
        $this->replace(KunenaCategoryHelper::class, '_instances', [8 => $this->category([])]);

        $this->siteWithTemplate();
        $output = $this->render($this->category(['topic.create', 'topic.reply', 'topic.post.attachment.createimage']));

        $this->assertSame(
            [
                'COM_KUNENA_ACCESS_ALLOWED COM_KUNENA_ACCESS_ALLOWED_CREATETOPIC',
                'COM_KUNENA_ACCESS_ALLOWED COM_KUNENA_ACCESS_ALLOWED_REPLY',
                'COM_KUNENA_ACCESS_ALLOWED COM_KUNENA_ACCESS_ALLOWED_IMAGE_ADDATTACH',
                'COM_KUNENA_ACCESS_NOTALLOWED COM_KUNENA_ACCESS_ALLOWED_ADDATTACH',
            ],
            $output,
        );
    }

    /**
     * [allowed, the option "Edit posts", moderator, locked, the author of the last post, replies].
     */
    public static function edits(): array
    {
        return [
            'moderator, last post of someone else'  => [true, 3, true, false, 43, 2],
            'moderator, first post of someone else' => [true, 4, true, false, 43, 2],
            'member, locked topic'                  => [false, 1, false, true, 42, 2],
            'member, only without replies'          => [false, 2, false, false, 42, 2],
            'member, without replies'               => [true, 2, false, false, 42, 0],
            'member, his last post'                 => [true, 3, false, false, 42, 2],
            'member, always'                        => [true, 1, false, false, 43, 2],
        ];
    }

    /**
     * The line of the edit on the page of a topic is the rule of the edit of a post.
     */
    #[DataProvider('edits')]
    public function testTheEditOfAPostInATopic(bool $allowed, int $option, bool $moderator, bool $locked, int $last, int $replies): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['userEdit' => $option] + $this->settings);
        $this->siteWithTemplate();

        $user = static function (int $id): KunenaUser {
            $user = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
            (new ReflectionProperty(KunenaUser::class, 'userid'))->setValue($user, $id);

            return $user;
        };
        $me         = $this->createStub(KunenaUser::class);
        $me->userid = 42;
        $me->method('isModerator')->willReturn($moderator);
        $this->replace(KunenaUserHelper::class, '_me', $me);

        $posts        = $this->createStub(KunenaTopicUser::class);
        $posts->posts = 1;
        $topic        = $this->createStub(KunenaTopic::class);
        $topic->method('getCategory')->willReturn($this->category([]));
        $topic->method('isAuthorised')->willReturnCallback(static fn ($action): bool => $action === 'post.edit' && !$locked);
        $topic->method('getUserTopic')->willReturn($posts);
        $topic->method('getReplies')->willReturn($replies);
        $topic->method('getLastPostAuthor')->willReturn($user($last));
        $topic->method('getFirstPostAuthor')->willReturn($user($moderator ? 43 : 42));
        $this->replace(KunenaTopicHelper::class, '_instances', [7 => $topic]);

        $lines = $this->render(null);

        $this->assertSame(($allowed ? 'COM_KUNENA_ACCESS_ALLOWED' : 'COM_KUNENA_ACCESS_NOTALLOWED') . ' COM_KUNENA_ACCESS_ALLOWED_EDITPOST', end($lines));
    }

    public function testThePageOfACategoryGivesItsCategory(): void
    {
        $this->assertStringContainsString("subLayout('Widget/Writeaccess')->set('category', \$this->category)", Files::read(self::LAYOUTS . 'category/item/default.php'));
    }

    /**
     * @param   string[]  $allowed
     */
    private function category(array $allowed): KunenaCategory
    {
        $category = $this->createStub(KunenaCategory::class);
        $category->method('isAuthorised')->willReturnCallback(static fn ($action): bool => \in_array($action, $allowed, true));
        $category->method('tryAuthorise')->willReturnCallback(static fn ($action): ?Exception => \in_array($action, $allowed, true) ? null : new Exception('no'));
        $category->method('exists')->willReturn(true);

        return $category;
    }

    private function siteWithTemplate(): void
    {
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getInput')->willReturn(new Input());
        $application->method('getDispatcher')->willReturn(Factory::$application->getDispatcher());
        Factory::$application = $application;

        $template         = (new ReflectionClass(KunenaTemplate::class))->newInstanceWithoutConstructor();
        $template->params = new Registry(['topicicontype' => 'fa']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
    }

    /**
     * The lines of the box.
     */
    private function render(?KunenaCategory $category): array
    {
        $layout = new class ($category) {
            public int $id = 7;

            public function __construct(public ?KunenaCategory $category)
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

        return array_map(static fn (string $line): string => trim(preg_replace('/\s+/', ' ', strip_tags($line))), $lines[1]);
    }
}
