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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Administrator\Controller\CategoriesController;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\FailingQueryDriver;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * A category whose delete is refused keeps its subcategories: the child of a hidden category is not shown.
 */
final class RefusedCategoryDeleteTest extends ControllerTestCase
{
    protected array $superUsers = [10];

    protected array $rights = ['core.manage:com_kunena'];

    private ?FailingQueryDriver $driver = null;

    protected function controller(): string
    {
        return CategoriesController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        \defined('KPATH_SITE') || \define('KPATH_SITE', JPATH_ROOT . '/components/com_kunena');
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        array_map($this->user(...), [10, 20]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();
        $this->driver = FailingQueryDriver::install($this->getDBDriver());
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        parent::tearDown();
    }

    public static function refusals(): array
    {
        return ['a plugin' => [true], 'the database' => [false]];
    }

    #[DataProvider('refusals')]
    public function testTheSubcategoriesStay(bool $plugin): void
    {
        $this->insertRow('#__kunena_categories', ['id' => 5, 'parentid' => self::OTHER_CATEGORY, 'name' => 'Child', 'alias' => '5-child', 'ordering' => 1] + self::category());
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET published = 0 WHERE id = ' . self::OTHER_CATEGORY)->execute();
        $sql    = 'SELECT id, parentid, published, ordering FROM #__kunena_categories ORDER BY id';
        $before = $this->fetchAll($sql);

        if ($plugin) {
            Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaBeforeDelete', static function (): never {
                throw new RuntimeException('No');
            });
        } else {
            $this->driver->pattern = '/^\s*DELETE\s+FROM `#__kunena_categories`/i';
        }

        $this->runTask('delete', 10, ['cid' => [self::OTHER_CATEGORY]], 'post', 'administrator');

        $this->assertSame($before, $this->fetchAll($sql));
    }
}
