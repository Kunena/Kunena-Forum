<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;

// A list without topics on a multilingual site: it has only those of the language of the page, and nothing said so.
$allLanguages = KunenaMultilanguage::isEnabled() ? KunenaMultilanguage::getAllLanguagesUrl(Uri::getInstance()->toString()) : '';
?>
<?php if ($allLanguages !== '') : ?>
    <div class="fw-normal mt-2">
        <?php echo Text::_('COM_KUNENA_FILTER_OTHER_LANGUAGES_HIDDEN'); ?>
        <a href="<?php echo $this->escape($allLanguages); ?>" rel="nofollow"><?php echo Text::_('COM_KUNENA_FILTER_SHOW_ALL_LANGUAGES'); ?></a>
    </div>
<?php endif; ?>
