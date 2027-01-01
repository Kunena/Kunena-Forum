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
use Kunena\Forum\Administrator\Controller\RankController;
use Kunena\Forum\Administrator\Controller\SmiliesController;
use Kunena\Forum\Administrator\Model\CategoryModel;
use Kunena\Forum\Administrator\Model\RankModel;
use Kunena\Forum\Administrator\Model\SmileyModel;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A rank, an emoticon or a category whose save was refused: the form went to the list, and everything had to be typed again.
 */
final class RefusedFormKeepsValuesTest extends ControllerTestCase
{
    protected array $rights = ['core.manage:com_kunena'];

    private string $class = RankController::class;

    protected function controller(): string
    {
        return $this->class;
    }

    /**
     * What the form of an item shows, by its model.
     */
    private function form(string $model, int $id): ?object
    {
        $item = new $model(['ignore_request' => true]);
        $item->setDatabase($this->getDBDriver());
        $item->setState($item->getName() . '.id', $id);
        $first = $item instanceof RankModel ? $item->getRank() : $item->getSmiley();
        // Twice: the list of the images asks it too.
        $this->assertEquals($first, $item instanceof RankModel ? $item->getRank() : $item->getSmiley());

        return $first;
    }

    #[TestWith([0, 'layout=add'])]
    #[TestWith([5, 'layout=edit&id=5'])]
    public function testARankKeepsWhatWasTyped(int $id, string $address): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_ranks', ['rankId' => 5, 'rankTitle' => 'Fresh', 'rankMin' => 3, 'rankSpecial' => 0, 'rankImage' => 'rank1.gif']);
        $this->runTask('save', 10, ['rankid' => $id, 'rankTitle' => 'Expert', 'rankImage' => 'rank2.gif', 'rankMin' => '1.000', 'rankSpecial' => 1, 'rankGroup' => 8], 'post', 'administrator');

        $this->assertStringContainsString('view=rank&' . $address, (string) $this->redirect);
        $rank = $this->form(RankModel::class, $id);
        $this->assertSame(['Expert', '1.000', 'rank2.gif', 1, 8], [$rank->rankTitle, $rank->rankMin, $rank->rankImage, $rank->rankSpecial, $rank->rankGroup]);
        // Once: the form which is opened later has the stored values.
        $this->assertSame($id ? 'Fresh' : null, $this->form(RankModel::class, $id)?->rankTitle);
    }

    public function testTheValuesOfARankAreNotInTheFormOfAnother(): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_ranks', ['rankId' => 5, 'rankTitle' => 'Fresh', 'rankMin' => 3, 'rankSpecial' => 0, 'rankImage' => 'rank1.gif']);
        $this->runTask('save', 10, ['rankid' => 0, 'rankTitle' => 'Expert', 'rankImage' => 'rank2.gif', 'rankMin' => 'x'], 'post', 'administrator');

        $this->assertSame('Fresh', $this->form(RankModel::class, 5)->rankTitle);
        $this->assertNull($this->form(RankModel::class, 0));
    }

    public function testAnEmoticonKeepsWhatWasTyped(): void
    {
        $this->class = SmiliesController::class;
        $this->user(10);
        $this->runTask('save', 10, ['smileyCode' => ':a-code-too-long:', 'smiley_url' => 'media/kunena/emoticons/smile.png', 'smileyEmoticonBar' => 1], 'post', 'administrator');

        $this->assertStringContainsString('view=smiley&layout=add', (string) $this->redirect);
        $smiley = $this->form(SmileyModel::class, 0);
        $this->assertSame([':a-code-too-long:', 'smile.png', 1], [$smiley->code, $smiley->location, $smiley->emoticonbar]);
        $this->assertSame([], $this->fetchAll("SELECT id FROM #__kunena_smileys WHERE location = 'smile.png' AND code LIKE ':a-code%'"));
    }
    /**
     * What the form of a category shows.
     */
    private function categoryForm(int $id): CategoryModel
    {
        // A request of its own, which reads the categories again.
        $this->replace(KunenaCategoryHelper::class, '_instances', []);
        KunenaCategoryHelper::initialize();

        $model = new CategoryModel(['ignore_request' => true]);
        $model->setDatabase($this->getDBDriver());
        $model->me = KunenaUserHelper::getMyself();
        $model->setState($model->getName() . '.id', $id);
        $model->setState('item.parent_id', 0);

        return $model;
    }

    /**
     * The alias of another category, and a title of spaces.
     */
    #[TestWith(['save', self::CATEGORY, 'Typed', '3-other', 'layout=edit&catid=2'])]
    #[TestWith(['apply', self::CATEGORY, 'Typed', '3-other', 'layout=edit&catid=2'])]
    #[TestWith(['save', 0, 'Typed', '3-other', 'layout=create'])]
    #[TestWith(['save2newcategory', 0, 'Typed', '3-other', 'layout=create'])]
    #[TestWith(['save', self::CATEGORY, '', 'typed', 'layout=edit&catid=2'])]
    public function testACategoryKeepsWhatWasTyped(string $task, int $id, string $name, string $alias, string $address): void
    {
        $this->class      = CategoryController::class;
        $this->superUsers = [10];
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->runTask($task, 10, ['task' => "category.$task", 'catid' => $id, 'parentid' => self::SECTION, 'name' => $name, 'alias' => $alias, 'description' => 'A long text',
            'accesstype' => 'joomla.level', 'params' => ['teaser' => '1'], 'params-joomla-level' => ['access_post' => ['10'], 'access_reply' => ['10']], 'translations' => ['nl-NL' => ['name' => 'Getypt']]], 'post', 'administrator');

        $this->assertSame('error', $this->messages[0][1]);
        $this->assertStringContainsString("view=category&$address", (string) $this->redirect);

        $form     = $this->categoryForm($id);
        $category = $form->getAdminCategory();
        $this->assertSame(
            [$id, $name, $alias, 'A long text', '1', 'Getypt'],
            [(int) $category->id, $category->name, $category->alias, $category->description, $category->params->get('teaser'), $form->getAdminTranslations()['nl-NL']->name ?? null],
        );

        // Not all the members, as for a category without a choice.
        $this->assertSame([['10'], ['10']], [(array) $category->params->get('access_post'), (array) $category->params->get('access_reply')]);

        // Once, and nothing of it is stored.
        $this->assertSame($id ? 'Category' : '', (string) $this->categoryForm($id)->getAdminCategory()->name);
        $this->assertSame([], $this->fetchAll("SELECT id FROM #__kunena_categories WHERE description = 'A long text'"));
    }
    /**
     * The category was deleted in another tab: it came back empty, with its old id, and "saved".
     */
    #[TestWith(['save'])]
    #[TestWith(['apply'])]
    #[TestWith(['apply', '', 'COM_KUNENA_CATEGORY_MANAGER_PLEASE_SET_A_TITLE'])]
    public function testADeletedCategoryDoesNotComeBack(string $task, string $name = 'Typed', string $message = 'COM_KUNENA_A_CATEGORY_SAVE_FAILED'): void
    {
        $this->class      = CategoryController::class;
        $this->superUsers = [10];
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        // All the texts of the form: the table has no default for them.
        $this->runTask($task, 10, ['task' => "category.$task", 'catid' => 77, 'parentid' => self::SECTION, 'name' => $name, 'alias' => 'typed', 'description' => 'A long text', 'accesstype' => 'joomla.level',
            'icon' => '', 'headerdesc' => '', 'class_sfx' => '', 'topictemplate' => ''], 'post', 'administrator');

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_categories WHERE id = 77'));
        $this->assertSame([[$message, 'error']], $this->messages);
        $this->assertStringContainsString('view=category&layout=create', (string) $this->redirect);
        $category = $this->categoryForm(0)->getAdminCategory();
        $this->assertSame([0, $name, 'A long text'], [(int) $category->id, $category->name, $category->description]);
    }
    /**
     * Another administrator has the category open: the form says nothing about it, and the save lost the text.
     */
    public function testACategoryWhichAnotherAdministratorHasOpenKeepsWhatWasTyped(): void
    {
        $this->class      = CategoryController::class;
        $this->superUsers = [10];
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET checked_out = 20, checked_out_time = ' . $this->getDBDriver()->quote(gmdate('Y-m-d H:i:s')) . ' WHERE id = ' . self::CATEGORY)->execute();
        $this->runTask('save', 10, ['task' => 'category.save', 'catid' => self::CATEGORY, 'parentid' => self::SECTION, 'name' => 'Typed', 'alias' => 'typed', 'description' => 'A long text', 'accesstype' => 'joomla.level'], 'post', 'administrator');

        $this->assertSame([['COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice']], $this->messages);
        $this->assertStringContainsString('view=category&layout=edit&catid=2', (string) $this->redirect);
        $category = $this->categoryForm(self::CATEGORY)->getAdminCategory();
        $this->assertSame(['Typed', 'A long text'], [$category->name, $category->description]);
        // The category of the other administrator is as it was.
        $this->assertSame([['name' => 'Category', 'checked_out' => 20]], $this->fetchAll('SELECT name, checked_out FROM #__kunena_categories WHERE id = ' . self::CATEGORY));
    }
}
