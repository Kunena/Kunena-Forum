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

use Kunena\Forum\Administrator\Controller\ToolsController;
use Kunena\Forum\Libraries\Tools\KunenaCategoryTransfer;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The export and the import of the categories keep their translations: the category came with its original name only, and the tool told
 * that all was imported.
 */
final class KunenaCategoryTransferTranslationsTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return ToolsController::class;
    }

    public function testTheTranslationsComeWithTheCategory(): void
    {
        $this->insertRow('#__kunena_categories_translations', ['category_id' => self::CATEGORY, 'language' => 'nl-NL', 'name' => 'Nieuws', 'description' => 'Tekst', 'headerdesc' => '']);

        $file = json_decode((string) json_encode(KunenaCategoryTransfer::export(KunenaCategoryTransfer::rowsOnSite(true), self::CATEGORY)), true);
        $this->assertNull(KunenaCategoryTransfer::validate($file));
        $this->assertSame(['nl-NL' => ['name' => 'Nieuws', 'description' => 'Tekst', 'headerdesc' => '']], $file['categories'][0]['translations'] ?? null);

        // A language which is none, and a text which is a list, are left out.
        $file['categories'][0]['translations'] += ['x' => ['name' => 'Bad'], 'de-DE' => ['name' => ['Bad']]];
        $this->assertSame(1, KunenaCategoryTransfer::importOnSite($file, 0, true, false)['categories']);

        $this->assertSame(
            [['language' => 'nl-NL', 'name' => 'Nieuws', 'description' => 'Tekst']],
            $this->fetchAll('SELECT language, name, description FROM #__kunena_categories_translations WHERE category_id <> ' . self::CATEGORY),
        );
    }
}
