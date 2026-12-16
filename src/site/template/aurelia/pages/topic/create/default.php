<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Pages.Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

$content = $this->execute('Topic/Form/Create');

// Display breadcrumb path to the current category / topic / message / moderate. Without a category in the address (a menu item,
// the tab bar of Agora) the category is an empty one, without a name: no step for it ("Forum › › New").
if ($content->category->exists()) {
    $parents   = KunenaCategoryHelper::getParents($content->category->id);
    $parents[] = $content->category;

    foreach ($parents as $parent) {
        $this->addBreadcrumb(
            // The name as text: the breadcrumb escapes it ("Q&A" was "Q&amp;A").
            (string) $parent->name,
            $parent->getUri()
        );
    }
}

$this->addBreadcrumb(
    Text::_('COM_KUNENA_NEW'),
    ''
);

echo $content;
