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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Tools\KunenaTopicEditor;
use Kunena\Forum\Libraries\Tools\KunenaTopicManager;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * A topic which is unlocked and later locked again in the backend: the reason of the first lock was shown at the second one too.
 */
final class KunenaTopicLockReasonTest extends LibraryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->insertRow('#__kunena_categories', ['id' => 1, 'parentid' => 0, 'name' => 'Section', 'alias' => 'section', 'published' => 1, 'accesstype' => 'joomla.group', 'params' => '{}']);
        $this->insertRow('#__kunena_categories', ['id' => 2, 'parentid' => 1, 'name' => 'Category', 'alias' => 'category', 'published' => 1, 'accesstype' => 'joomla.group', 'params' => '{}']);
        $this->replace(KunenaCategoryHelper::class, '_instances', []);
        KunenaCategoryHelper::initialize();
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'T', 'locked' => 1, 'lock_reason' => 'Solved', 'posts' => 1, 'first_post_id' => 1, 'last_post_id' => 1]);
    }

    public function testTheListOfTheTopicsForgetsTheReasonWithTheLock(): void
    {
        // Locked already: the reason stays.
        KunenaTopicManager::apply([1], 'lock');
        $this->assertSame('Solved', $this->reason());

        KunenaTopicManager::apply([1], 'unlock');
        KunenaTopicManager::apply([1], 'lock');
        $this->assertSame('', $this->reason());
    }

    public function testTheEditorOfATopicForgetsTheReasonWithTheLock(): void
    {
        KunenaTopicEditor::saveOnSite(1, ['locked' => 1], [], '');
        $this->assertSame('Solved', $this->reason());

        KunenaTopicEditor::saveOnSite(1, [], [], '');
        $this->assertSame('', $this->reason());
    }

    private function reason(): string
    {
        return (string) $this->fetchAll('SELECT lock_reason FROM #__kunena_topics WHERE id = 1')[0]['lock_reason'];
    }
}
