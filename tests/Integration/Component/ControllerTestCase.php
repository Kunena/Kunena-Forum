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

namespace Kunena\Tests\Integration\Component;

use Closure;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\KunenaPrivate\Message\KunenaPrivateMessageFinder;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use Kunena\Tests\Integration\SchemaGenerator;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * A test which runs a task of a controller against the database of the tests: the request, its token and the user of the test are
 * given to run(), the rights of the user come from the tables of Kunena (as on a site), and the messages which the task shows are
 * kept. Every test gets its own section and categories (see setUp()).
 */
abstract class ControllerTestCase extends LibraryTestCase
{
    protected const SECTION = 1;

    protected const CATEGORY = 2;

    protected const OTHER_CATEGORY = 3;

    /**
     * A category which only its moderators may read.
     */
    protected const CLOSED_CATEGORY = 4;

    /**
     * The messages which the last task showed: [text, type].
     */
    protected array $messages = [];

    /**
     * The address to which the last task redirected.
     */
    protected ?string $redirect = null;

    /**
     * The rights of Joomla of the user who runs the task: "action" for the whole site, "action:asset" for a component.
     *
     * @var string[]
     */
    protected array $rights = [];

    /**
     * The roles of the access plugin: rows with user_id, category_id and role.
     *
     * @var object[]
     */
    protected array $pluginRoles = [];

    /**
     * The ids of the Super Users.
     *
     * @var int[]
     */
    protected array $superUsers = [];

    /**
     * The accounts which Joomla was asked to delete, to save or to log out.
     */
    protected array $deleted = [];

    protected array $blockSaved = [];

    /**
     * Joomla refuses to save the accounts (its save() returns false, as when the check of its table or a user plugin refuses one).
     */
    protected bool $accountSaveRefused = false;

    protected array $loggedOut = [];

    /**
     * The state which the last tasks kept in the session.
     */
    protected array $userState = [];

    private ?Input $request = null;

    /**
     * The class of the controller.
     */
    abstract protected function controller(): string;

    /**
     * The configuration of Joomla. Without "mailonline" the site sends no mail.
     */
    protected array $siteConfig = [];

    protected function setUp(): void
    {
        // The defaults of the options, as a new install has them; a test changes one in $settings before this.
        $this->settings += self::defaults();

        parent::setUp();

        // These classes read the application when they are loaded: the one of the command line of the parent.
        class_exists(KunenaRoute::class);
        class_exists(KunenaCategoryHelper::class);
        // Kept for the process, a site with one language and one forum: asked first in a task, the test application had no answer (a test
        // run on its own).
        KunenaMultilanguage::isEnabled();
        KunenaCategoryHelper::getForumScope();

        // The aliases go through the transliteration of the language.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('transliterate')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        Factory::$language = $language;

        $container = Factory::getContainer();
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $users = $this->createStub(UserFactoryInterface::class);
        $users->method('loadUserById')->willReturnCallback(fn (int $id): User => $this->account($id));
        $container->share(UserFactoryInterface::class, static fn (): Stub => $users);

        $router = $this->createStub(Router::class);
        $router->method('build')->willReturnCallback(static fn ($url): Uri => new Uri($url));
        $this->replace(Route::class, '_router', ['administrator' => $router, 'site' => $router]);
        $this->replace(KunenaRoute::class, 'adminApp', true);

        foreach (['base', 'root'] as $address) {
            $this->replace(Uri::class, $address, ['prefix' => 'http://localhost', 'path' => '']);
        }

        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri('http://localhost/index.php')]);

        $this->insertRows('#__kunena_categories', [
            ['id' => self::SECTION, 'parentid' => 0, 'name' => 'Section', 'alias' => '1-section', 'ordering' => 1] + self::category(),
            ['id' => self::CATEGORY, 'parentid' => 1, 'name' => 'Category', 'alias' => '2-category', 'ordering' => 1] + self::category(),
            ['id' => self::OTHER_CATEGORY, 'parentid' => 1, 'name' => 'Other', 'alias' => '3-other', 'ordering' => 2] + self::category(),
            ['id' => self::CLOSED_CATEGORY, 'parentid' => 1, 'name' => 'Closed', 'alias' => '4-closed', 'ordering' => 3, 'access' => 3] + self::category(),
        ]);

        foreach ([self::SECTION => '1-section', self::CATEGORY => '2-category', self::OTHER_CATEGORY => '3-other', self::CLOSED_CATEGORY => '4-closed'] as $id => $alias) {
            $this->insertRow('#__kunena_aliases', ['alias' => $alias, 'type' => 'catid', 'item' => $id]);
        }

        $this->forget();
    }

    protected function tearDown(): void
    {
        // The tasks put rows in the tables themselves: the next test finds them empty.
        foreach (array_keys(SchemaGenerator::tables()) as $name) {
            if ($this->fetchAll("SELECT 1 FROM `#__$name` LIMIT 1")) {
                DBTestHelper::markDirty("#__$name");
            }
        }

        parent::tearDown();
    }

    /**
     * The columns of a category which everybody may read.
     */
    protected static function category(): array
    {
        return ['published' => 1, 'accesstype' => 'joomla.level', 'access' => 1, 'params' => '{}', 'language' => '*'];
    }

    /**
     * The defaults of the options of Kunena.
     */
    private static function defaults(): array
    {
        $values = [];

        foreach (simplexml_load_file(\dirname(__DIR__, 3) . '/src/admin/config.xml')->xpath('//field[@name]') as $field) {
            $values[(string) $field['name']] = (string) $field['default'];
        }

        return $values;
    }

    /**
     * Change options of Kunena for the next tasks.
     */
    protected function setting(array $settings): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), $settings + $this->settings);
    }

    /**
     * The helpers forget the rows which they have read, as at the start of a request.
     */
    private function forget(): void
    {
        $helpers = [
            KunenaAttachmentHelper::class     => ['_instances', '_messages', '_messagesLoaded'],
            KunenaBan::class                  => ['_instances', '_instancesByUserid', '_instancesByIP', '_useridcache', '_now', '_my'],
            KunenaCategoryHelper::class       => ['_instances', '_tree', 'allowed'],
            KunenaCategoryUserHelper::class   => ['_instances', '_allLoaded'],
            KunenaMessageHelper::class        => ['_instances', '_location'],
            KunenaPollHelper::class           => ['_instances'],
            KunenaPrivateMessageFinder::class => ['instances'],
            KunenaTopicUserHelper::class      => ['_instances', '_topics'],
            KunenaTopicHelper::class          => ['_instances', '_also'],
            KunenaUserHelper::class           => ['_instances', '_instances_name'],
        ];

        foreach ($helpers as $class => $names) {
            foreach ($names as $name) {
                $this->replace($class, $name, (new ReflectionProperty($class, $name))->getDefaultValue());
            }
        }

        $this->replace(KunenaAccess::class, 'instance', null);
    }

    /**
     * The access plugin of the test: everybody may read the categories of the access level 1.
     */
    private function access(): KunenaAccess
    {
        $access = new KunenaAccess();
        $plugin = new readonly class ($this->pluginRoles) {
            public function __construct(private array $roles)
            {
            }

            /**
             * The roles which the access plugin gives: the members of the moderator groups of a category.
             */
            public function loadCategoryRoles(): array
            {
                return $this->roles;
            }

            /**
             * @param   KunenaCategory[]  $categories
             */
            public function authoriseCategories(int $userid, array &$categories): array
            {
                return array_filter(array_map(static fn (KunenaCategory $category): int => (int) $category->access === 1 ? (int) $category->id : 0, $categories));
            }

            public function authoriseUsers($topic, array &$userids): array
            {
                return [$userids, []];
            }
        };
        (new ReflectionProperty(KunenaAccess::class, 'accesstypes'))->setValue($access, ['all' => [$plugin], 'joomla.level' => [$plugin]]);

        return $access;
    }

    /**
     * An account of Joomla: its rights are those of the test, and its delete and save are kept.
     */
    private function account(int $id): User
    {
        $user = new class () extends User {
            public ?Closure $may = null;

            public ?Closure $on = null;

            public function authorise($action, $assetname = null)
            {
                return ($this->may)((int) $this->id, $action, $assetname);
            }

            public function delete()
            {
                return ($this->on)('delete', $this);
            }

            public function save($updateOnly = false)
            {
                return ($this->on)('save', $this);
            }
        };
        $row = $this->fetchAll('SELECT id, name, username, email, block FROM #__users WHERE id = ' . $id)[0] ?? [];

        foreach ($row as $name => $value) {
            $user->{$name} = \in_array($name, ['id', 'block'], true) ? (int) $value : $value;
        }

        $user->may = function (int $id, string $action, ?string $asset): bool {
            if (\in_array($id, $this->superUsers, true)) {
                return true;
            }

            return $id === (int) KunenaUserHelper::getMyself()->userid && \in_array($action . ($asset ? ":$asset" : ''), $this->rights, true);
        };
        $user->on = function (string $what, User $user): bool {
            if ($what === 'delete') {
                $this->deleted[] = (int) $user->id;
            } elseif ($this->accountSaveRefused) {
                return false;
            } else {
                $this->blockSaved[(int) $user->id] = (int) $user->block;
            }

            return true;
        };

        return $user;
    }

    /**
     * Run a task as a user (0: a guest), in a request of its own.
     *
     * @param   string  $task     The task.
     * @param   int     $userid   The user who runs it.
     * @param   array   $request  The values of the request.
     * @param   string  $token    The token: "post", "get", "wrong" (another one in both) or "" (none).
     * @param   string  $client   The application: site or administrator.
     */
    protected function runTask(string $task, int $userid, array $request, string $token, string $client): void
    {
        $this->forget();
        $this->messages = [];
        $this->redirect = null;
        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get($userid));

        $session = $this->createStub(Session::class);
        $session->method('getToken')->willReturn('token');
        $session->method('isNew')->willReturn(false);

        $app = $this->createStub(CMSApplication::class);
        $app->method('getDispatcher')->willReturn(Factory::getContainer()->get(DispatcherInterface::class));
        $app->method('getConfig')->willReturn(new Registry($this->siteConfig));
        $app->method('isClient')->willReturnCallback(static fn ($name): bool => $name === $client);
        $app->method('getName')->willReturn($client);
        $app->method('getIdentity')->willReturn($this->account($userid));
        $app->method('getSession')->willReturn($session);
        $app->method('getLogger')->willReturn(new NullLogger());
        $app->method('getLanguage')->willReturn(Factory::$language);
        $app->method('get')->willReturnCallback(fn ($name, $default = null) => $this->siteConfig[$name] ?? ['secret' => 'secret', 'session_metadata' => false][$name] ?? $default);
        $app->method('getInput')->willReturnCallback(fn (): ?Input => $this->request);
        $app->method('close')->willThrowException(new TaskEnded());
        $app->method('enqueueMessage')->willReturnCallback(function ($message, $type = 'message'): void {
            $this->messages[] = [(string) $message, $type];
        });
        $app->method('logout')->willReturnCallback(function ($id = null, $options = []): bool {
            $this->loggedOut[] = (int) $id;

            return true;
        });
        $app->method('setUserState')->willReturnCallback(function ($key, $value): void {
            $this->userState[$key] = $value;
        });
        $app->method('getUserState')->willReturnCallback(fn ($key, $default = null) => $this->userState[$key] ?? $default);
        Factory::$application = $app;

        // The user was loaded with the application of the setup, which has no state of the user (the chosen layout of the topics).
        (new ReflectionProperty(KunenaUser::class, '_app'))->setValue(KunenaUserHelper::getMyself(), $app);

        // The token needs the session of the application, and the request needs the token.
        $this->request = new Input([]);
        $form          = Session::getFormToken();
        $fields        = match ($token) {
            'post', 'get' => [$form => '1'],
            'wrong'       => [str_repeat('0', 32) => '1'],
            default       => [],
        };
        $this->request = new class ($request + $fields) extends Input {
            public array $sources = [];

            public function __get($name)
            {
                return $this->sources[$name] ?? parent::__get($name);
            }
        };
        $this->request->sources = [
            'post'    => new Input($token === 'get' ? [] : $request + $fields),
            'get'     => new Input($token === 'post' ? [] : $request + $fields),
            'request' => new Input($request + $fields),
            'server'  => new Input(['REQUEST_METHOD' => $token === 'get' ? 'GET' : 'POST']),
        ];

        $this->replace(KunenaAccess::class, 'instance', $this->access());
        KunenaCategoryHelper::initialize();

        $controller = new ($this->controller())(['base_path' => JPATH_ROOT . ($client === 'site' ? '' : '/administrator') . '/components/com_kunena']);

        try {
            $controller->{$task}();
        } finally {
            $redirect = (new ReflectionProperty($controller, 'redirect'))->getValue($controller);
            // Some tasks redirect to false, which is no address.
            $this->redirect = $redirect === null ? null : (string) $redirect;
        }
    }

    /**
     * The only message of the last task: its text (a language key) and its type.
     */
    protected function assertOnlyMessage(string $key, string $type): void
    {
        $this->assertSame([[$key, $type]], $this->messages);
    }

    /**
     * The values of one column, by id.
     *
     * @return  int[]
     */
    protected function column(string $table, string $column, string $where = '1', string $key = 'id'): array
    {
        $rows = $this->fetchAll("SELECT $key AS k, $column AS v FROM $table WHERE $where ORDER BY $key");

        return array_combine(array_map(intval(...), array_column($rows, 'k')), array_map(intval(...), array_column($rows, 'v')));
    }
}
