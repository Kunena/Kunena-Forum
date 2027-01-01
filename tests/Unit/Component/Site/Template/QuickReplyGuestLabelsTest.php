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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The quick reply of a guest: the text "Name" belonged to no field and the label of the e-mail address was empty, so a screen reader had
 * no name for them.
 */
final class QuickReplyGuestLabelsTest extends UnitTestCase
{
    public function testTheFieldsOfAGuestHaveTheirLabels(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/message/edit/quickreply.php');

        foreach (['authorname', 'email'] as $name) {
            $id = $name . '<?php echo (int) $message->id; ?>"';

            $this->assertSame(2, substr_count($code, '<label for="' . $id), $name);
            $this->assertSame(2, substr_count($code, '<input type="text" id="' . $id . ' name="' . $name . '"'), $name);
        }

        $this->assertDoesNotMatchRegularExpression('~[^?]></label>|<label>~', $code);
    }
}
