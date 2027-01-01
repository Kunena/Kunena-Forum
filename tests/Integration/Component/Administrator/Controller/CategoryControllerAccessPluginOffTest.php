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

use Kunena\Forum\Administrator\Controller\CategoryController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A category is saved while the plugin of its access type is switched off: the fields of the plugin are not in the form, its settings stay.
 */
final class CategoryControllerAccessPluginOffTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    protected function controller(): string
    {
        return CategoryController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::ADMIN);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [self::ADMIN];
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET accesstype = 'kunena.rank', params = '{\"post_rank\":5,\"teaser\":\"old\"}' WHERE id = " . self::CATEGORY)->execute();
    }

    private function params(array $more = []): array
    {
        $this->runTask('save', self::ADMIN, $more + [
            'catid' => self::CATEGORY, 'name' => 'New name', 'parentid' => (string) self::SECTION, 'task' => 'category.save',
            'accesstype' => 'kunena.rank', 'params' => ['teaser' => 'new'],
        ], 'post', 'administrator');

        $row = $this->fetchAll('SELECT name, params FROM #__kunena_categories WHERE id = ' . self::CATEGORY)[0];
        $this->assertSame('New name', $row['name']);

        return (array) json_decode($row['params'], true);
    }

    public function testTheSettingsOfThePluginStay(): void
    {
        $params = $this->params();

        $this->assertSame([5, 'new'], [$params['post_rank'] ?? null, $params['teaser'] ?? null]);
    }

    public function testTheSettingsOfTheFormCount(): void
    {
        $this->assertSame(3, (int) ($this->params(['params-kunena-rank' => ['post_rank' => '3']])['post_rank'] ?? 0));
    }
    /**
     * The form has the hidden list of the access levels of Joomla too, with the first level chosen.
     */
    public function testTheRankWhichMayReadStays(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET access = 5 WHERE id = ' . self::CATEGORY)->execute();
        $this->params(['access' => '1']);

        $this->assertSame(5, (int) $this->fetchAll('SELECT access FROM #__kunena_categories WHERE id = ' . self::CATEGORY)[0]['access']);
    }
    public function testACopyHasTheRankToo(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET access = 5 WHERE id = ' . self::CATEGORY)->execute();
        $this->runTask('save2copycategory', self::ADMIN, [
            'catid' => self::CATEGORY, 'name' => 'Copy', 'alias' => 'copy', 'parentid' => (string) self::SECTION, 'task' => 'category.save2copycategory',
            'accesstype' => 'kunena.rank', 'access' => '1', 'params' => ['teaser' => 'new'], 'icon' => '', 'description' => '', 'headerdesc' => '',
            'class_sfx' => '', 'topictemplate' => '', 'channels' => 'THIS',
        ], 'post', 'administrator');

        $copy = $this->fetchAll('SELECT id, accesstype, access, params FROM #__kunena_categories ORDER BY id DESC')[0];
        $this->assertGreaterThan(self::CLOSED_CATEGORY, (int) $copy['id']);
        $this->assertSame(['kunena.rank', 5, 5], [$copy['accesstype'], (int) $copy['access'], json_decode((string) $copy['params'], true)['post_rank'] ?? null]);
    }
}
