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

$label = Text::_("COM_KUNENA_BUTTON_{$this->scope}_{$this->name}");
$title = Text::_("COM_KUNENA_BUTTON_{$this->scope}_{$this->name}_LONG");

if ($title == "COM_KUNENA_BUTTON_{$this->scope}_{$this->name}_LONG") {
    $title = '';
}

$id      = isset($this->id) ? ' id="' . $this->id . '"' : '';
$primary = !empty($this->primary) ? ' btn-outline-primary' : '';
// An announcement has no trash: one click deleted it for good (actions.js asks the question).
$confirm = $this->name === 'delete' ? ' data-kunena-confirm="' . $this->escape(Text::_('COM_KUNENA_ANNOUNCEMENT_DELETE_CONFIRM')) . '"' : '';
?>
<a<?php echo $id; ?> class="btn btn-outline-primary <?php echo $primary; ?> border" href="<?php echo $this->url; ?>"
                     data-bs-toggle="tooltip" title="<?php echo $title; ?>"<?php echo $confirm; ?>>
    <span class="<?php echo $this->name; ?>"></span>
    <?php echo $label; ?>
</a>
