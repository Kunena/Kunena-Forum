<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;

$attachment = $this->attachment;
$location   = $attachment->getUrl();

if (!$attachment->isAudio()) {
    return;
}
?>
<div class="clearfix"></div>

<audio src="<?php echo $location; ?>" controls>
    Your browser does not support the <code>audio</code> element.
</audio>
<p><?php echo $attachment->getShortName(); ?> <a href="<?php echo $location; ?>" data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_LIGHTBOX_DOWNLOAD'); ?>" download> <i
                class="icon icon-download"></i></a></p>
<div class="clearfix"></div>
