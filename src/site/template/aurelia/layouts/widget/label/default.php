<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;

$this->ktemplate = KunenaFactory::getTemplate();

// "Custom id": a topic without a label has none (label 0 of the list is "Question", which every topic had).
if ((int) $this->ktemplate->params->get('labels') === 2 && !(int) $this->topic->label_id && !(int) $this->topic->ordering) {
    return;
}

$icon            = $this->ktemplate->getTopicLabel($this->topic);
$topicicontype   = $this->ktemplate->params->get('topicicontype');
$class           = ' class="badge me-1 bg-' . $icon->labeltype . '"';

if ($topicicontype == 'fa') {
    $icons = '<i class="fa fa-' . $icon->fa . '" aria-hidden="true"></i>';
} elseif ($topicicontype == 'svg') {
    $icons = KunenaSvgIcons::loadsvg($icon->svg);
} else {
    $icons = '';
}
?>
<span <?php echo $class; ?> >
    <?php
    if ($topicicontype !== 0) :
        ?>
        <?php echo $icons ?>
    <?php endif; ?>
    <span class="visually-hidden"></span><?php echo Text::_($icon->name); ?>
</span>
