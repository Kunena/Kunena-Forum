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

namespace Kunena\Tests\Unit\Plugin\Kunena\Easyblog;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The links "Edit profile" with the profiles of EasyBlog open the edit of the profile of the forum (as the edit of the avatar of
 * EasyBlog does): getProfileURL() ignored the task "edit", and they opened the public list of the posts of the blogger, so the
 * signature and the settings of the forum could not be reached. (The address needs the router of a site: the code is read.)
 */
class KunenaProfileEasyblogEditUrlTest extends UnitTestCase
{
    public function testTheEditOfTheProfileIsTheOneOfTheForum(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/plugins/plg_kunena_easyblog/src/Helper/KunenaProfileEasyblog.php'));

        $this->assertMatchesRegularExpression(
            '/if \(\$task === \'edit\'\) \{\s*return KunenaRoute::_\(\'index\.php\?option=com_kunena&view=user&layout=edit&userid=\' \. \$userid, \$xhtml\);/',
            $source
        );
    }
}
